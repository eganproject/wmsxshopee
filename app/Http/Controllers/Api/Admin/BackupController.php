<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Support\Admin\Backups;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Backup Database untuk frontend Next.js; unduhan tetap lewat route web admin.backups.download. */
class BackupController extends Controller
{
    use RespondsForNext;

    public function __construct(private Backups $backups) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->backups->api($request->user()));
    }

    public function store(): JsonResponse
    {
        [$type, $message] = $this->backups->store();

        return $this->result($message, $type);
    }

    public function destroy(string $name): JsonResponse
    {
        [$type, $message] = $this->backups->destroy($name);

        return $this->result($message, $type);
    }
}
