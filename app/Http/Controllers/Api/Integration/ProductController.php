<?php

namespace App\Http\Controllers\Api\Integration;

use App\Http\Controllers\Controller;
use App\Models\Bundle;
use App\Models\IntegrationClient;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Support\Activity;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Memastikan SKU satu produk ada di Optima: yang belum ada dibuat, yang sudah ada
 * dibiarkan apa adanya. Stok tidak pernah ikut, jadi SKU baru mulai dari 0 sampai
 * barangnya diterima. Aman dipanggil ulang dengan isi yang sama.
 */
class ProductController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var IntegrationClient $client */
        $client = $request->attributes->get('integration');

        if (! $client->can_create_products) {
            return $this->error(403, 'products_not_allowed', 'Kunci ini belum diizinkan membuat SKU.');
        }

        // Sama dengan form produk: SKU selalu huruf besar tanpa spasi di ujung.
        if (is_array($rows = $request->input('variants'))) {
            $request->merge(['variants' => array_map(fn ($row) => is_array($row) && is_string($row['sku'] ?? null)
                ? [...$row, 'sku' => mb_strtoupper(trim($row['sku']))] : $row, array_values($rows))]);
        }
        $many = is_array($rows) && count($rows) > 1;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'variants' => ['required', 'array', 'min:1', 'max:100'],
            'variants.*.sku' => ['required', 'string', 'alpha_dash', 'max:50', 'distinct:strict'],
            'variants.*.name' => [$many ? 'required' : 'nullable', 'string', 'max:100', 'distinct:ignore_case'],
            'variants.*.weight_gram' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ]);

        try {
            // Satu per satu, supaya permintaan kembar tidak membaca produk yang baru setengah tersimpan.
            return Cache::lock('integration:products', 30)->block(15, fn () => $this->ensureOrReread($client, $data));
        } catch (LockTimeoutException) {
            return $this->error(503, 'busy', 'Optima sedang membuat SKU lain. Coba lagi sebentar.');
        }
    }

    private function ensureOrReread(IntegrationClient $client, array $data): JsonResponse
    {
        try {
            return $this->ensure($client, $data);
        } catch (UniqueConstraintViolationException) {
            // Form produk membuat SKU yang sama di saat bersamaan; sekarang sudah terbaca.
        }
        try {
            return $this->ensure($client, $data);
        } catch (UniqueConstraintViolationException) {
            // Tetap bentrok: database menganggap sama SKU yang hanya beda tanda aksen.
            return $this->error(409, 'product_mismatch', 'Ada SKU yang dianggap sama oleh Optima, misalnya hanya beda tanda aksen: '.implode(', ', array_column($data['variants'], 'sku')).'.');
        }
    }

    /** @param  array{name: string, brand?: ?string, description?: ?string, variants: list<array{sku: string, name?: ?string, weight_gram?: ?int}>}  $data */
    private function ensure(IntegrationClient $client, array $data): JsonResponse
    {
        $skus = array_column($data['variants'], 'sku');
        $variants = $this->matching(ProductVariant::with('product'), 'sku', $skus)->get()->keyBy(fn ($v) => $this->key($v->sku));
        $bundles = $this->matching(Bundle::query(), 'sku', $skus)->get()->keyBy(fn ($b) => $this->key($b->sku));
        $missing = array_values(array_filter($data['variants'], fn ($row) => ! isset($variants[$row['sku']]) && ! isset($bundles[$row['sku']])));

        if ($missing !== []) {
            if ($taken = $this->taken(array_column($missing, 'sku'))) {
                return $this->error(409, 'sku_taken', 'Sudah dipakai sebagai barcode barang lain di Optima: '.implode(', ', $taken).'.');
            }

            $owner = $variants->isEmpty() ? null : $variants->first()->product;
            if ($bundles->isNotEmpty() || ($owner && (! $owner->has_variants || $variants->pluck('product_id')->unique()->count() > 1))) {
                return $this->error(409, 'product_mismatch', 'Sebagian SKU sudah ada di Optima sebagai barang lain. Tambahkan sisanya di Optima: '.implode(', ', array_column($missing, 'sku')).'.');
            }

            if ($owner) {
                $names = $owner->variants()->pluck('name')->map(fn ($name) => $this->key((string) $name));
                $same = array_filter($missing, fn ($row) => $names->containsStrict($this->key((string) $row['name'])));
                if ($same) {
                    return $this->error(409, 'product_mismatch', "Produk {$owner->sku} di Optima sudah punya varian bernama ".implode(', ', array_column($same, 'name')).' dengan SKU lain.');
                }
                DB::transaction(fn () => Activity::track($owner, fn () => $this->addVariants($owner, $missing)));
            } else {
                $unit = Unit::where('code', 'PCS')->where('is_active', true)->value('id');
                if (! $unit) {
                    return $this->error(409, 'unit_missing', 'Satuan PCS tidak ada atau nonaktif di Optima.');
                }
                if ($this->matching(Product::query(), 'sku', [$missing[0]['sku']])->exists()) {
                    return $this->error(409, 'product_mismatch', "SKU induk {$missing[0]['sku']} sudah dipakai produk lain di Optima.");
                }
                DB::transaction(function () use ($client, $data, $missing, $unit) {
                    $product = Product::create([
                        'sku' => $missing[0]['sku'], 'name' => $data['name'], 'brand' => $data['brand'] ?? null, 'description' => $data['description'] ?? null,
                        'unit_id' => $unit, 'has_variants' => count($missing) > 1, 'is_active' => true, 'notes' => "Dibuat otomatis lewat kunci {$client->name}.",
                    ]);
                    $this->addVariants($product, $missing);
                });
            }
        }

        $created = array_column($missing, 'sku');

        return response()->json(['items' => array_map(fn (string $sku) => [
            'sku' => $variants[$sku]->sku ?? $bundles[$sku]->sku ?? $sku,
            'created' => in_array($sku, $created, true),
        ], $skus)], $created ? 201 : 200);
    }

    /** @param  list<array{sku: string, name?: ?string, weight_gram?: ?int}>  $rows */
    private function addVariants(Product $product, array $rows): void
    {
        $order = (int) $product->variants()->max('sort_order') + ($product->wasRecentlyCreated ? 0 : 1);

        foreach ($rows as $row) {
            $product->variants()->create([
                'sku' => $row['sku'], 'name' => $product->has_variants ? $row['name'] : null, 'weight_gram' => $row['weight_gram'] ?? null, 'sort_order' => $order++, 'is_active' => true,
            ]);
        }
    }

    /**
     * @param  list<string>  $skus
     * @return list<string> SKU yang sudah menjadi barcode varian, paket atau alias
     */
    private function taken(array $skus): array
    {
        return collect([ProductVariant::query(), Bundle::query(), ProductBarcode::query()])
            ->flatMap(fn ($query) => $this->matching($query, 'barcode', $skus)->pluck('barcode'))->unique()->values()->all();
    }

    /** Dicocokkan tanpa membedakan huruf besar-kecil & spasi di ujung, di database mana pun. */
    private function matching($query, string $column, array $codes)
    {
        return $query->whereIn(DB::raw("UPPER(TRIM({$column}))"), $codes);
    }

    private function key(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    private function error(int $status, string $code, string $message): JsonResponse
    {
        return response()->json(['code' => $code, 'message' => $message], $status);
    }
}
