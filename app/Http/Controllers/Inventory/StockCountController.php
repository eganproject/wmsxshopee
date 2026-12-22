<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StockCountLinesRequest;
use App\Http\Requests\Inventory\StockCountRequest;
use App\Models\StockCount;
use App\Models\Warehouse;
use App\Services\StockCountService;
use App\Support\Frontend;
use App\Support\Inventory\Counts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StockCountController extends Controller
{
    public function index(Request $request): View|BinaryFileResponse
    {
        $query = Counts::query($request);

        if ($request->input('export') === 'xlsx') {
            return Counts::export($query);
        }

        return view('inventory.counts.index', [
            'counts' => $query->paginate(Counts::PER_PAGE)->withQueryString(),
            'warehouses' => Warehouse::orderBy('code')->get(),
        ]);
    }

    public function create(): View
    {
        return view('inventory.counts.create', Counts::formData());
    }

    public function store(StockCountRequest $request, StockCountService $service): RedirectResponse
    {
        $count = $service->create([...$request->payload(), 'created_by' => $request->user()->id]);

        return redirect()->to(Frontend::url('inventory.counts.show', $count))
            ->with('success', "Lembar opname {$count->number} dibuat dengan {$count->items()->count()} baris. Isi hasil hitung lalu posting.");
    }

    public function show(StockCount $count, StockCountService $service): View
    {
        $count->load(['warehouse', 'zone', 'creator', 'poster', 'movement', 'items.variant.product.unit', 'items.location', 'items.target']);

        if (! $count->isDraft()) {
            return view('inventory.counts.show', ['count' => $count]);
        }

        return view('inventory.counts.edit', ['count' => $count, ...Counts::sheet($count, $service)]);
    }

    /** Simpan hasil hitung; action=post sekalian posting selisih ke stok. */
    public function update(StockCountLinesRequest $request, StockCount $count, StockCountService $service): RedirectResponse
    {
        $post = $request->wantsPost();
        abort_if($post && ! $request->user()->can('opname.post'), 403);

        try {
            $service->save($count, $request->lines());
            if ($post) {
                $service->post($count, $request->user()->id);
            }
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('inventory.counts.show', $count));
        }

        return redirect()->route('inventory.counts.show', $count)->with('success', $post
            ? "Opname {$count->number} diposting; selisih sudah masuk ke stok."
            : "Hasil hitung {$count->number} disimpan.");
    }

    public function destroy(StockCount $count): RedirectResponse
    {
        abort_unless($count->isDraft(), 403, 'Opname yang sudah diposting tidak bisa dihapus.');

        $count->delete();

        return redirect()->to(Frontend::url('inventory.counts.index'))->with('success', "Lembar opname {$count->number} dihapus.");
    }

    /** Lembar hitung cetak; saldo sistem disembunyikan kecuali ?system=1 (hitung buta). */
    public function sheet(Request $request, StockCount $count): View
    {
        $count->load(['warehouse', 'zone', 'items.variant.product.unit', 'items.location']);

        return view('inventory.counts.sheet', ['count' => $count, 'showSystem' => $request->boolean('system')]);
    }
}
