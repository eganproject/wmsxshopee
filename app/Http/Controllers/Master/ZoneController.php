<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use App\Models\WarehouseZone;
use App\Rules\AccessibleRecord;
use App\Support\Activity;
use App\Support\ZoneDeletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ZoneController extends Controller
{
    public function index(Request $request): View
    {
        $zones = WarehouseZone::query()
            ->with('warehouse')
            ->withCount('racks')
            ->when($request->filled('warehouse'), fn ($query) => $query->where('warehouse_id', $request->integer('warehouse')))
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->input('type')))
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search');
                $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
            })
            ->orderBy('warehouse_id')
            ->orderBy('code')
            ->paginate(15)
            ->withQueryString();

        return view('master.zones.index', [
            'zones' => $zones,
            'warehouses' => Warehouse::orderBy('code')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('master.zones.create', $this->formData(new WarehouseZone([
            'warehouse_id' => $request->integer('warehouse') ?: null,
            'type' => 'storage',
            'is_active' => true,
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $zone = WarehouseZone::create($this->validated($request));

        return redirect()->route('master.zones.index', ['warehouse' => $zone->warehouse_id])
            ->with('success', "Zona {$zone->name} berhasil ditambahkan.");
    }

    public function edit(WarehouseZone $zone): View
    {
        return view('master.zones.edit', $this->formData($zone));
    }

    public function update(Request $request, WarehouseZone $zone): RedirectResponse
    {
        $data = $this->validated($request, $zone);

        if ($data['warehouse_id'] !== $zone->warehouse_id && $zone->racks()->exists()) {
            return back()->withInput()->with('error', 'Gudang tidak bisa dipindah karena zona ini sudah memiliki rak.');
        }

        $zone->update($data);

        return redirect()->route('master.zones.index', ['warehouse' => $zone->warehouse_id])
            ->with('success', "Zona {$zone->name} berhasil diperbarui.");
    }

    public function destroy(WarehouseZone $zone): RedirectResponse
    {
        if ($reason = ZoneDeletion::blocker($zone)) {
            return back()->with('error', "Zona {$zone->name} tidak bisa dihapus: {$reason}. Nonaktifkan zona sebagai gantinya.");
        }

        $deleted = ZoneDeletion::delete($zone);

        return back()->with('success', "Zona {$zone->name} berhasil dihapus".ZoneDeletion::describe($deleted).'.');
    }

    /**
     * Hapus beberapa zona sekaligus. Zona yang masih berisi stok, dipakai sebagai
     * lokasi tetap, atau dirujuk dokumen dilewati dengan alasannya; sisanya dihapus.
     */
    public function destroyMany(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'zones' => ['required', 'array', 'max:200'],
            'zones.*' => ['integer', 'distinct'],
        ], ['zones.required' => 'Pilih zona yang akan dihapus.', 'zones.max' => 'Maksimal :max zona sekali hapus.']);

        // Scope gudang: zona di gudang yang tidak bisa diakses user tidak ikut terambil.
        $zones = WarehouseZone::whereKey($data['zones'])->with('warehouse')->orderBy('warehouse_id')->orderBy('code')->get();
        $deleted = [];
        $skipped = [];
        $racks = 0;
        $bins = 0;

        foreach ($zones as $zone) {
            if ($reason = ZoneDeletion::blocker($zone)) {
                $skipped[] = "{$zone->warehouse->code} · {$zone->code}: {$reason}";

                continue;
            }

            // Satu ringkasan di log aktivitas, bukan satu baris per zona.
            $counts = Activity::withoutLogging(fn () => ZoneDeletion::delete($zone));
            $racks += $counts['racks'];
            $bins += $counts['bins'];
            $deleted[] = "{$zone->warehouse->code} · {$zone->code}";
        }

        if ($deleted) {
            Activity::record('deleted', 'warehouses', count($deleted).' zona dihapus massal'.ZoneDeletion::describe(['racks' => $racks, 'bins' => $bins]),
                null, [], ['Zona' => $deleted]);
        }

        $response = redirect()->route('master.zones.index', $request->only(['warehouse', 'type', 'search']));

        if ($deleted) {
            $response->with('success', count($deleted).' zona dihapus'.ZoneDeletion::describe(['racks' => $racks, 'bins' => $bins]).': '.implode(', ', $deleted).'.');
        }

        if ($skipped) {
            $response->with($deleted ? 'warning' : 'error', count($skipped)." zona dilewati karena tidak bisa dihapus:\n- ".implode("\n- ", $skipped));
        }

        if ($missing = count($data['zones']) - $zones->count()) {
            $response->with('info', "{$missing} zona tidak ditemukan atau di luar akses gudang Anda.");
        }

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?WarehouseZone $zone = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id'), new AccessibleRecord(Warehouse::class)],
            'code' => ['required', 'string', 'alpha_dash', 'max:20',
                Rule::unique('warehouse_zones')->where('warehouse_id', $request->integer('warehouse_id'))->ignore($zone)],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(array_keys(WarehouseZone::TYPES))],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'moving_area' => ['nullable', Rule::in(array_keys(WarehouseZone::MOVING_AREAS))],
            'is_active' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
        ], [
            'code.unique' => 'Kode zona sudah dipakai di gudang ini.',
        ], [
            'warehouse_id' => 'gudang',
            'code' => 'kode zona',
            'name' => 'nama zona',
            'type' => 'jenis zona',
            'sort_order' => 'urutan jalur',
            'moving_area' => 'area pergerakan',
            'description' => 'keterangan',
        ]);

        return [...$data, 'warehouse_id' => (int) $data['warehouse_id'], 'is_active' => $data['is_active'] ?? false, 'moving_area' => $data['moving_area'] ?? null, 'sort_order' => $data['sort_order'] ?? null];
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(WarehouseZone $zone): array
    {
        return [
            'zone' => $zone,
            'warehouses' => Warehouse::orderBy('code')->get(),
            'types' => WarehouseZone::TYPES,
            'movingAreas' => WarehouseZone::MOVING_AREAS,
        ];
    }
}
