<?php

namespace App\Services\Shopee;

use App\Models\ShopeeProductCopy;
use App\Models\ShopeeProductCopyItem;
use App\Models\ShopeeShop;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Salin produk dari satu toko Shopee ke toko Shopee lain lewat Open Platform v2.
 *
 * Per produk:
 *   1. /product/get_item_base_info  -> nama, deskripsi, kategori, atribut, merek,
 *                                      berat/dimensi, gambar, jasa kirim, status
 *   2. /product/get_model_list      -> variasi (tier) & model: SKU, harga, stok
 *   3. /media_space/upload_image    -> gambar diunduh dari CDN lalu diunggah ulang,
 *                                      karena image_id toko lain tidak bisa dipakai langsung
 *   4. /product/add_item            -> produk baru di toko tujuan
 *   5. /product/init_tier_variation -> variasi & model produk baru (bila bervariasi)
 *
 * Batasan Shopee yang ditangani di sini:
 *   - Jasa kirim berbeda per toko: dipakai kurir sumber yang juga aktif di toko tujuan,
 *     kalau tidak ada yang sama, semua kurir aktif di toko tujuan (/logistics/get_channel_list).
 *   - Kategori, atribut & merek berlaku per region: kedua toko harus satu region.
 *   - Video tidak ikut disalin (butuh alur unggah video terpisah).
 *
 * Hasil tiap produk dicatat di ShopeeProductCopyItem; produk baru langsung masuk tabel
 * pemetaan toko tujuan dan dicocokkan otomatis ke SKU Optima.
 */
class ShopeeProductCopier
{
    /** Shopee menerima maksimal 9 gambar produk. */
    private const MAX_IMAGES = 9;

    /** @var array<string, string> image_url sumber -> image_id di partner (hemat unggah ulang dalam satu batch) */
    private array $uploadedImages = [];

    /** @var list<int>|null kurir aktif toko tujuan, dimuat sekali per batch */
    private ?array $targetChannels = null;

    public function __construct(private readonly ShopeeAuth $auth, private readonly ShopeeCatalog $catalog) {}

    /**
     * Jalankan seluruh batch: tiap produk yang masih menunggu disalin satu per satu.
     * Gagal di satu produk tidak menghentikan produk lain.
     */
    public function run(ShopeeProductCopy $copy): ShopeeProductCopy
    {
        $this->uploadedImages = [];
        $this->targetChannels = null;

        $copy->update(['status' => 'running', 'started_at' => $copy->started_at ?? now()]);

        $source = $copy->sourceShop;
        $target = $copy->targetShop;
        $client = ShopeeClient::make($target->environment);

        $copy->items()->where('status', 'pending')->orderBy('id')->each(function (ShopeeProductCopyItem $item) use ($copy, $source, $target, $client) {
            $item->update(['status' => 'running']);

            try {
                [$targetItemId, $models, $note] = $this->copyItem($copy, $item, $source, $target, $client);
                $item->update(['status' => 'success', 'target_item_id' => $targetItemId, 'models_count' => $models, 'message' => $note]);
            } catch (ShopeeException $e) {
                $item->update(['status' => 'failed', 'message' => $e->getMessage()]);
            } catch (Throwable $e) {
                Log::error('Salin produk Shopee gagal', ['copy' => $copy->id, 'item' => $item->item_id, 'error' => $e]);
                $item->update(['status' => 'failed', 'message' => 'Gagal tak terduga: '.$e->getMessage()]);
            }
        });

        // SKU produk baru yang sama dengan SKU Optima langsung terhubung.
        $this->catalog->autoMatch($target);

        $copy->update([
            'status' => 'done',
            'finished_at' => now(),
            'succeeded' => $copy->items()->where('status', 'success')->count(),
            'failed' => $copy->items()->where('status', 'failed')->count(),
        ]);

        return $copy->refresh();
    }

    /**
     * Salin satu produk. Mengembalikan [item_id baru, jumlah variasi, catatan].
     *
     * @return array{0: int, 1: int, 2: ?string}
     */
    private function copyItem(ShopeeProductCopy $copy, ShopeeProductCopyItem $row, ShopeeShop $source, ShopeeShop $target, ShopeeClient $client): array
    {
        $sourceCall = fn (string $method, string $path, array $params = []) => $this->call($client, $source, $method, $path, $params);
        $targetCall = fn (string $method, string $path, array $params = []) => $this->call($client, $target, $method, $path, $params);

        $item = $sourceCall('GET', '/api/v2/product/get_item_base_info', ['item_id_list' => (string) $row->item_id])['response']['item_list'][0] ?? null;

        if (! $item) {
            throw new ShopeeException("Produk #{$row->item_id} tidak ditemukan lagi di toko {$source->displayName()}.");
        }

        $row->fill(['item_name' => $item['item_name'] ?? $row->item_name, 'item_sku' => $item['item_sku'] ?? $row->item_sku])->save();

        $models = ! empty($item['has_model']) ? ($sourceCall('GET', '/api/v2/product/get_model_list', ['item_id' => $row->item_id])['response'] ?? []) : null;
        $notes = [];

        $imageIds = $this->uploadImages($client, array_slice($item['image']['image_url_list'] ?? [], 0, self::MAX_IMAGES));

        if ($imageIds === []) {
            throw new ShopeeException('Produk tidak punya gambar yang bisa diunggah ulang; Shopee mewajibkan minimal satu gambar.');
        }

        $payload = [
            'item_name' => $item['item_name'] ?? 'Produk',
            'description' => (string) ($item['description'] ?? ''),
            'original_price' => $this->basePrice($item, $models),
            'seller_stock' => [['stock' => $this->baseStock($copy, $item, $models)]],
            'category_id' => (int) ($item['category_id'] ?? 0),
            'image' => ['image_id_list' => $imageIds],
            'logistic_info' => $this->logistics($item, $targetCall),
            'item_status' => $this->itemStatus($copy, $item),
            'condition' => $item['condition'] ?? 'NEW',
            'brand' => $this->brand($item),
        ];

        if (filled($item['item_sku'] ?? null)) {
            $payload['item_sku'] = $item['item_sku'];
        }

        if ((float) ($item['weight'] ?? 0) > 0) {
            $payload['weight'] = (float) $item['weight'];
        }

        $dimension = $item['dimension'] ?? [];
        if (collect(['package_length', 'package_width', 'package_height'])->every(fn ($k) => (int) ($dimension[$k] ?? 0) > 0)) {
            $payload['dimension'] = collect($dimension)->only(['package_length', 'package_width', 'package_height'])->map(fn ($v) => (int) $v)->all();
        }

        if ($attributes = $this->attributes($item)) {
            $payload['attribute_list'] = $attributes;
        }

        if (isset($item['pre_order']['is_pre_order'])) {
            $payload['pre_order'] = array_filter([
                'is_pre_order' => (bool) $item['pre_order']['is_pre_order'],
                'days_to_ship' => isset($item['pre_order']['days_to_ship']) ? (int) $item['pre_order']['days_to_ship'] : null,
            ], fn ($v) => $v !== null);
        }

        if (isset($item['item_dangerous'])) {
            $payload['item_dangerous'] = (int) $item['item_dangerous'];
        }

        if (($item['description_type'] ?? 'normal') === 'extended' && $fields = $this->extendedDescription($client, $item)) {
            $payload['description_type'] = 'extended';
            $payload['description_info'] = ['extended_description' => ['field_list' => $fields]];
        }

        if (! empty($item['video_info'])) {
            $notes[] = 'video tidak ikut disalin';
        }

        $created = $targetCall('POST', '/api/v2/product/add_item', $payload);
        $targetItemId = (int) ($created['response']['item_id'] ?? 0);

        if ($targetItemId <= 0) {
            throw new ShopeeException('Shopee tidak mengembalikan item_id produk baru.');
        }

        if (filled($created['warning'] ?? null)) {
            $notes[] = 'peringatan Shopee: '.$created['warning'];
        }

        $modelRows = [];
        $modelCount = 0;

        if ($models && ! empty($models['model'])) {
            [$modelRows, $modelCount] = $this->copyModels($copy, $client, $models, $targetItemId, $targetCall);
        }

        $this->storeMappings($target, $item, $payload, $targetItemId, $modelRows);

        return [$targetItemId, $modelCount, $notes ? ucfirst(implode('; ', $notes)).'.' : null];
    }

    /**
     * Buat variasi & model di produk baru lewat init_tier_variation.
     *
     * @param  array<string, mixed>  $models  jawaban get_model_list toko sumber
     * @return array{0: list<array<string, mixed>>, 1: int} baris model untuk pemetaan, jumlah model
     */
    private function copyModels(ShopeeProductCopy $copy, ShopeeClient $client, array $models, int $targetItemId, callable $targetCall): array
    {
        $tiers = [];

        foreach ($models['tier_variation'] ?? [] as $tier) {
            $options = [];

            foreach ($tier['option_list'] ?? [] as $option) {
                $entry = ['option' => (string) ($option['option'] ?? '')];

                if (filled($url = $option['image']['image_url'] ?? null) && ($id = $this->uploadImages($client, [$url])) !== []) {
                    $entry['image'] = ['image_id' => $id[0]];
                }

                $options[] = $entry;
            }

            $tiers[] = ['name' => (string) ($tier['name'] ?? 'Variasi'), 'option_list' => $options];
        }

        $rows = [];

        foreach ($models['model'] as $model) {
            $row = [
                'tier_index' => array_map('intval', $model['tier_index'] ?? []),
                'original_price' => $this->price($model),
                'seller_stock' => [['stock' => $this->stockFor($copy, $model)]],
            ];

            if (filled($model['model_sku'] ?? null)) {
                $row['model_sku'] = $model['model_sku'];
            }

            $rows[] = $row;
        }

        $result = $targetCall('POST', '/api/v2/product/init_tier_variation', ['item_id' => $targetItemId, 'tier_variation' => $tiers, 'model' => $rows]);

        // model_id baru dipasangkan ke baris sumber lewat tier_index yang sama.
        $created = collect($result['response']['model'] ?? [])->keyBy(fn (array $m) => implode('-', $m['tier_index'] ?? []));
        $mappingRows = [];

        foreach ($models['model'] as $i => $model) {
            $key = implode('-', $model['tier_index'] ?? []);
            $mappingRows[] = [
                'model_id' => (int) ($created[$key]['model_id'] ?? 0),
                'model_sku' => $model['model_sku'] ?? null,
                'model_name' => $this->modelName($model, $models['tier_variation'] ?? []),
                'price' => $rows[$i]['original_price'],
                'stock' => $rows[$i]['seller_stock'][0]['stock'],
                'image_url' => $this->modelImage($model, $models['tier_variation'] ?? []),
            ];
        }

        return [$mappingRows, count($rows)];
    }

    /**
     * Simpan produk baru ke tabel pemetaan toko tujuan supaya langsung tampil di
     * Produk Channel dan bisa dipetakan / dikirim stoknya tanpa menunggu tarik produk.
     *
     * @param  array<string, mixed>  $item  produk sumber
     * @param  array<string, mixed>  $payload  body add_item
     * @param  list<array<string, mixed>>  $modelRows
     */
    private function storeMappings(ShopeeShop $target, array $item, array $payload, int $targetItemId, array $modelRows): void
    {
        $base = [
            'item_name' => mb_substr($payload['item_name'], 0, 255),
            'channel_status' => $payload['item_status'],
            'image_url' => mb_substr((string) ($item['image']['image_url_list'][0] ?? ''), 0, 500) ?: null,
            'removed_at' => null,
        ];

        if ($modelRows === []) {
            $target->mappings()->updateOrCreate(['item_id' => $targetItemId, 'model_id' => 0], [
                ...$base,
                'shopee_sku' => filled($payload['item_sku'] ?? null) ? trim($payload['item_sku']) : null,
                'channel_price' => $payload['original_price'],
                'channel_stock' => $payload['seller_stock'][0]['stock'],
            ]);

            return;
        }

        foreach ($modelRows as $row) {
            if ($row['model_id'] <= 0) {
                continue;
            }

            $target->mappings()->updateOrCreate(['item_id' => $targetItemId, 'model_id' => $row['model_id']], [
                ...$base,
                'shopee_sku' => filled($row['model_sku']) ? trim($row['model_sku']) : null,
                'model_name' => $row['model_name'],
                'channel_price' => $row['price'],
                'channel_stock' => $row['stock'],
                'image_url' => $row['image_url'] ? mb_substr($row['image_url'], 0, 500) : $base['image_url'],
            ]);
        }
    }

    /**
     * Unduh gambar dari CDN Shopee lalu unggah ke media space partner. URL yang
     * sudah pernah diunggah dalam batch ini dipakai ulang. Gambar yang gagal dilewati.
     *
     * @param  list<string>  $urls
     * @return list<string> image_id
     */
    private function uploadImages(ShopeeClient $client, array $urls): array
    {
        $ids = [];

        foreach ($urls as $url) {
            if (! is_string($url) || $url === '') {
                continue;
            }

            if (isset($this->uploadedImages[$url])) {
                $ids[] = $this->uploadedImages[$url];

                continue;
            }

            try {
                $response = Http::connectTimeout(10)->timeout(60)->get($url);
            } catch (ConnectionException) {
                continue;
            }

            if ($response->failed() || $response->body() === '') {
                continue;
            }

            $extension = match (true) {
                str_contains((string) $response->header('Content-Type'), 'png') => 'png',
                default => 'jpg',
            };

            $uploaded = $client->publicUpload('/api/v2/media_space/upload_image', 'image', $response->body(), 'image.'.$extension, ['scene' => 'normal']);
            $imageId = $uploaded['response']['image_info']['image_id']
                ?? $uploaded['response']['image_info_list'][0]['image_info']['image_id']
                ?? null;

            if (filled($imageId)) {
                $this->uploadedImages[$url] = $ids[] = (string) $imageId;
            }
        }

        return $ids;
    }

    /**
     * Deskripsi panjang (teks + gambar) dengan gambarnya diunggah ulang.
     *
     * @param  array<string, mixed>  $item
     * @return list<array<string, mixed>>
     */
    private function extendedDescription(ShopeeClient $client, array $item): array
    {
        $fields = [];

        foreach ($item['description_info']['extended_description']['field_list'] ?? [] as $field) {
            if (($field['field_type'] ?? '') === 'text' && filled($field['text'] ?? null)) {
                $fields[] = ['field_type' => 'text', 'text' => $field['text']];
            } elseif (($field['field_type'] ?? '') === 'image' && filled($url = $field['image_info']['image_url'] ?? null)) {
                if (($ids = $this->uploadImages($client, [$url])) !== []) {
                    $fields[] = ['field_type' => 'image', 'image_info' => ['image_id' => $ids[0]]];
                }
            }
        }

        return $fields;
    }

    /**
     * Jasa kirim produk baru: kurir sumber yang juga aktif di toko tujuan; bila
     * tidak ada yang sama, semua kurir aktif toko tujuan.
     *
     * @param  array<string, mixed>  $item
     * @return list<array<string, mixed>>
     */
    private function logistics(array $item, callable $targetCall): array
    {
        $this->targetChannels ??= collect($targetCall('GET', '/api/v2/logistics/get_channel_list')['response']['logistics_channel_list'] ?? [])
            ->filter(fn ($c) => ! empty($c['enabled']))
            ->map(fn ($c) => (int) $c['logistics_channel_id'])
            ->values()->all();

        if ($this->targetChannels === []) {
            throw new ShopeeException('Toko tujuan belum punya jasa kirim yang aktif. Aktifkan dulu di Seller Centre › Pengaturan Jasa Kirim.');
        }

        $source = collect($item['logistic_info'] ?? [])->filter(fn ($l) => ! empty($l['enabled']))->keyBy(fn ($l) => (int) $l['logistic_id']);
        $ids = array_values(array_intersect($this->targetChannels, $source->keys()->all())) ?: $this->targetChannels;

        return array_map(function (int $id) use ($source) {
            $entry = ['logistic_id' => $id, 'enabled' => true];

            foreach (['shipping_fee', 'size_id', 'is_free'] as $key) {
                if (isset($source[$id][$key])) {
                    $entry[$key] = $source[$id][$key];
                }
            }

            return $entry;
        }, $ids);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<array<string, mixed>>
     */
    private function attributes(array $item): array
    {
        $list = [];

        foreach ($item['attribute_list'] ?? [] as $attribute) {
            $values = collect($attribute['attribute_value_list'] ?? [])
                // value_id 0 berarti nilai bebas (tulis sendiri): cukup kirim namanya.
                ->map(fn (array $v) => array_filter([
                    'value_id' => (int) ($v['value_id'] ?? 0) ?: null,
                    'original_value_name' => $v['original_value_name'] ?? null,
                    'value_unit' => $v['value_unit'] ?? null,
                ], fn ($x) => $x !== null && $x !== ''))
                ->filter(fn (array $v) => ($v['value_id'] ?? 0) > 0 || filled($v['original_value_name'] ?? null))
                ->values()->all();

            if ($values !== [] && (int) ($attribute['attribute_id'] ?? 0) > 0) {
                $list[] = ['attribute_id' => (int) $attribute['attribute_id'], 'attribute_value_list' => $values];
            }
        }

        return $list;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function brand(array $item): array
    {
        $id = (int) ($item['brand']['brand_id'] ?? 0);

        return ['brand_id' => $id, 'original_brand_name' => $id > 0 ? (string) ($item['brand']['original_brand_name'] ?? '') : 'NoBrand'];
    }

    private function itemStatus(ShopeeProductCopy $copy, array $item): string
    {
        if ($copy->item_status !== 'source') {
            return $copy->item_status;
        }

        return ($item['item_status'] ?? 'NORMAL') === 'NORMAL' ? 'NORMAL' : 'UNLIST';
    }

    /** @param  array<string, mixed>  $priced  item atau model dengan stock_info_v2 */
    private function stockFor(ShopeeProductCopy $copy, array $priced): int
    {
        if ($copy->stock_mode === 'zero') {
            return 0;
        }

        $stock = $priced['stock_info_v2']['summary_info']['total_available_stock']
            ?? (isset($priced['stock_info_v2']['seller_stock']) ? array_sum(array_column($priced['stock_info_v2']['seller_stock'], 'stock')) : 0);

        return max(0, (int) $stock);
    }

    /** Stok item: stok item sendiri, atau jumlah stok semua model untuk produk bervariasi. */
    private function baseStock(ShopeeProductCopy $copy, array $item, ?array $models): int
    {
        if ($models && ! empty($models['model'])) {
            return array_sum(array_map(fn (array $m) => $this->stockFor($copy, $m), $models['model']));
        }

        return $this->stockFor($copy, $item);
    }

    /** Harga item: harga item sendiri, atau harga model pertama untuk produk bervariasi. */
    private function basePrice(array $item, ?array $models): float
    {
        if ($models && ! empty($models['model'])) {
            return $this->price($models['model'][0]);
        }

        return $this->price($item);
    }

    /** @param  array<string, mixed>  $priced */
    private function price(array $priced): float
    {
        $price = $priced['price_info'][0]['original_price'] ?? $priced['price_info'][0]['current_price'] ?? 0;

        return round((float) $price, 2);
    }

    /** @param  list<array<string, mixed>>  $tiers */
    private function modelName(array $model, array $tiers): ?string
    {
        if (filled($model['model_name'] ?? null)) {
            return mb_substr($model['model_name'], 0, 255);
        }

        $parts = [];

        foreach ($model['tier_index'] ?? [] as $tier => $index) {
            $parts[] = $tiers[$tier]['option_list'][$index]['option'] ?? null;
        }

        return implode(', ', array_filter($parts)) ?: null;
    }

    /** @param  list<array<string, mixed>>  $tiers */
    private function modelImage(array $model, array $tiers): ?string
    {
        foreach ($model['tier_index'] ?? [] as $tier => $index) {
            if (filled($url = $tiers[$tier]['option_list'][$index]['image']['image_url'] ?? null)) {
                return $url;
            }
        }

        return null;
    }

    /**
     * Panggil API toko dengan token segar. GET memakai params sebagai query, POST sebagai body.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function call(ShopeeClient $client, ShopeeShop $shop, string $method, string $path, array $params): array
    {
        $token = $this->auth->freshAccessToken($shop, $client);

        return $method === 'GET'
            ? $client->shopRequest('GET', $path, $shop->shop_id, $token, $params)
            : $client->shopRequest('POST', $path, $shop->shop_id, $token, body: $params);
    }
}
