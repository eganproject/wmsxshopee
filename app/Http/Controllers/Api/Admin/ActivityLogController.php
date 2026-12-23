<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Support\Admin\ActivityLogs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Log Aktivitas untuk frontend Next.js. */
class ActivityLogController extends Controller
{
    use RespondsForNext;

    public function __invoke(Request $request): JsonResponse
    {
        $data = (new ActivityLogs($request))->api();

        return response()->json([...$data, 'pagination' => $this->paginated($data['pagination']), 'query' => $this->query($request)]);
    }
}
