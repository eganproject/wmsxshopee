<?php

namespace App\Http\Middleware;

use App\Models\IntegrationClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Kunci API antarsistem (Authorization: Bearer optk_...). Jawabannya tidak boleh disimpan di cache mana pun. */
class AuthenticateIntegration
{
    public function handle(Request $request, Closure $next): Response
    {
        $client = IntegrationClient::findByKey((string) $request->bearerToken());

        if (! $client) {
            return response()->json(['code' => 'invalid_key', 'message' => 'Kunci integrasi tidak berlaku.'], 401);
        }

        // Cukup sekali per menit supaya tiap panggilan tidak selalu menulis ke database.
        if (! $client->last_used_at || $client->last_used_at->lte(now()->subMinute()) || $client->last_used_ip !== $request->ip()) {
            $client->forceFill(['last_used_at' => now(), 'last_used_ip' => $request->ip()])->save();
        }

        $request->attributes->set('integration', $client);
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
