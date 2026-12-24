<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Models\Carton;
use App\Models\WarehouseLocation;
use App\Services\StockService;
use App\Support\Frontend;
use App\Support\Inventory\Cartons;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Koli berlabel untuk frontend Next.js (/app/inventori/koli): daftar, detail QR, ambil sebagian, pindah rak. */
class CartonController extends Controller
{
    use RespondsForNext;

    public function index(Request $request): JsonResponse
    {
        $rows = Cartons::query($request)->paginate(Cartons::PER_PAGE)->withQueryString();
        $user = $request->user();

        return response()->json([
            'query' => $this->query($request),
            'filtered' => Cartons::filtered($request),
            'options' => Cartons::filterOptions(),
            'summary' => Cartons::summary($request->filled('warehouse') ? $request->integer('warehouse') : null),
            'rows' => $rows->getCollection()->map(fn (Carton $c) => Cartons::row($c, $user))->values(),
            'pagination' => $this->paginated($rows),
            'urls' => [
                'import' => $user->can('cartons.manage') ? route('inventory.cartons.import') : null,
                'labels' => $user->can('cartons.manage') && $rows->total() > 0 && $rows->total() <= 200 ? route('labels.cartons', ['cartons' => $rows->getCollection()->pluck('id')->all()]) : null,
                'receipts' => $user->can('receipts.view') ? Frontend::url('inventory.receipts.index') : null,
            ],
            'can' => ['manage' => $user->can('cartons.manage')],
        ]);
    }

    /** Detail koli dari kode QR. */
    public function show(Request $request, string $code): JsonResponse
    {
        $carton = Carton::findByCode($code);
        abort_unless($carton && Carton::whereKey($carton->id)->exists(), 404);

        return response()->json(Cartons::detail($carton, $request->user()));
    }

    public function take(Request $request, Carton $carton): JsonResponse
    {
        $data = $request->validate([
            'qty' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [], ['qty' => 'jumlah diambil', 'notes' => 'catatan']);

        Cartons::take($carton, (int) $data['qty'], $data['notes'] ?? null, $request->user()->id);

        return $this->result("{$data['qty']} pcs diambil dari koli {$carton->code}. Isi sekarang {$carton->fresh()->qty_current} pcs.");
    }

    public function move(Request $request, Carton $carton, StockService $stock): JsonResponse
    {
        $data = $request->validate([
            'to_location_id' => ['required', 'integer', Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $carton->warehouse_id)],
            'notes' => ['nullable', 'string', 'max:255'],
        ], ['to_location_id.exists' => 'Rak tujuan harus rak di gudang koli ini.'], ['to_location_id' => 'rak tujuan', 'notes' => 'catatan']);

        $to = WarehouseLocation::withoutGlobalScope('warehouse_access')->findOrFail($data['to_location_id']);
        $movement = Cartons::move($carton, $to, $request->user()->id, $stock, $data['notes'] ?? null);

        return $this->result("Koli {$carton->code} dipindah ke {$to->code} (Transfer Lokasi {$movement->number}).");
    }
}
