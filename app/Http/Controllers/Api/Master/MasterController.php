<?php

namespace App\Http\Controllers\Api\Master;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use Illuminate\Http\Request;

/** Bentuk respons yang sama untuk semua halaman Master Data di Next.js. */
abstract class MasterController extends Controller
{
    use RespondsForNext;

    /** Hak pengguna untuk modul ini (tombol tambah / ubah / hapus). */
    protected function can(Request $request, string $module): array
    {
        $user = $request->user();

        return ['create' => $user->can("{$module}.create"), 'edit' => $user->can("{$module}.edit"), 'delete' => $user->can("{$module}.delete")];
    }

    /** @return array<int, array{id: int, code: string, name: string}> */
    protected function warehouseOptions(): array
    {
        return Warehouse::orderBy('code')->get(['id', 'code', 'name', 'is_active'])->map(fn ($w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name, 'is_active' => $w->is_active])->all();
    }

    /** @return array{value: string, label: string}[] */
    protected function statusOptions(): array
    {
        return [['value' => 'active', 'label' => 'Aktif'], ['value' => 'inactive', 'label' => 'Nonaktif']];
    }
}
