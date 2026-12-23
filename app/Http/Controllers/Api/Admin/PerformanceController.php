<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Support\Admin\Performance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Performa Halaman untuk frontend Next.js. */
class PerformanceController extends Controller
{
    use RespondsForNext;

    public function __invoke(Request $request): JsonResponse
    {
        $data = (new Performance($request))->api();

        return response()->json([...$data, 'slow_pagination' => $this->paginated($data['slow_pagination']), 'query' => $this->query($request)]);
    }
}
