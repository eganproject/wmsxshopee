<?php

namespace App\Http\Controllers\Api\Marketplace;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Support\Marketplace\SyncLogs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Riwayat Sinkron Marketplace untuk frontend Next.js: tiga tab + aksi kirim ulang / proses ulang. */
class SyncLogController extends Controller
{
    use RespondsForNext;

    public function index(Request $request): JsonResponse
    {
        $data = (new SyncLogs($request))->api();
        $rows = $data['rows'];

        return response()->json([...$data, 'rows' => $rows->items(), 'pagination' => $this->paginated($rows), 'query' => $this->query($request)]);
    }

    public function retryStock(Request $request): JsonResponse
    {
        [$type, $message] = SyncLogs::retryStock($request);

        return $this->result($message, $type);
    }

    public function retryPush(Request $request): JsonResponse
    {
        [$type, $message] = SyncLogs::retryPush($request);

        return $this->result($message, $type);
    }

    public function retryJob(Request $request, ?string $job = null): JsonResponse
    {
        [$type, $message] = SyncLogs::retryJob($request, $job);

        return $this->result($message, $type);
    }

    public function forgetJob(Request $request, ?string $job = null): JsonResponse
    {
        [$type, $message] = SyncLogs::forgetJob($request, $job);

        return $this->result($message, $type);
    }
}
