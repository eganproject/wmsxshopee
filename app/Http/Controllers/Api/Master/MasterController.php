<?php

namespace App\Http\Controllers\Api\Master;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Bentuk respons yang sama untuk semua halaman Master Data di Next.js. */
abstract class MasterController extends Controller
{
    /** Hasil aksi simpan / hapus: toast di frontend, lalu pindah ke redirect bila ada. */
    protected function result(string $message, string $type = 'success', ?string $redirect = null): JsonResponse
    {
        return response()->json(['type' => $type, 'message' => $message, 'redirect' => $redirect]);
    }

    /** @return array<string, mixed> */
    protected function paginated(LengthAwarePaginator $rows): array
    {
        return [
            'total' => $rows->total(),
            'per_page' => $rows->perPage(),
            'current_page' => $rows->currentPage(),
            'last_page' => $rows->lastPage(),
            'from' => $rows->firstItem(),
            'to' => $rows->lastItem(),
        ];
    }

    /** Filter yang sedang dipakai, untuk dipantulkan ke URL halaman. */
    protected function query(Request $request): array
    {
        return collect($request->query())->except('page')->filter(fn ($v) => is_string($v) && $v !== '')->all();
    }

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
