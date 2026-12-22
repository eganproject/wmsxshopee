<?php

namespace App\Http\Controllers\Api\Concerns;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Bentuk respons yang sama untuk halaman daftar / form di frontend Next.js. */
trait RespondsForNext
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
}
