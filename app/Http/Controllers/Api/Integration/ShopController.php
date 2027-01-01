<?php

namespace App\Http\Controllers\Api\Integration;

use App\Http\Controllers\Controller;
use App\Models\IntegrationClient;
use App\Models\ShopeeShop;
use App\Models\TiktokShop;
use App\Services\Shopee\ShopeeAuth;
use App\Services\Shopee\ShopeeClient;
use App\Services\Shopee\ShopeeException;
use App\Services\Tiktok\TiktokAuth;
use App\Services\Tiktok\TiktokClient;
use App\Services\Tiktok\TiktokException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Toko & access token untuk sistem lain. Refresh token tidak pernah dikirim:
 * hanya Optima yang memperbarui token, karena refresh token sekali pakai.
 */
class ShopController extends Controller
{
    /** Token yang ditolak tapi baru saja diperbarui tidak diperbarui lagi dalam jeda ini (detik). */
    private const REJECTED_COOLDOWN = 60;

    public function index(Request $request): JsonResponse
    {
        $client = $this->client($request);

        return response()->json(['shops' => collect(array_keys(IntegrationClient::PLATFORMS))
            ->flatMap(fn (string $platform) => $client->allowedShops($platform)->map(fn (ShopeeShop|TiktokShop $shop) => [
                ...$this->identity($platform, $shop),
                'name' => $shop->displayName(),
                'region' => $shop->region,
                'status' => $shop->status,
                'is_active' => (bool) $shop->is_active,
                'stock_push' => (bool) $shop->stock_push,
                'warehouse' => $shop->warehouse ? $shop->warehouse->only(['id', 'code', 'name']) : null,
            ]))->values()->all()]);
    }

    public function token(Request $request, string $platform, int $shop): JsonResponse
    {
        $data = $request->validate([
            'min_valid_seconds' => ['sometimes', 'integer', 'min:60', 'max:3600'],
            'rejected_token_sha256' => ['sometimes', 'string', 'regex:/^[0-9a-f]{64}$/'],
        ]);

        $model = $this->client($request)->allowedShops($platform)->firstWhere('id', $shop);

        if (! $model) {
            return $this->error(404, 'shop_not_found', 'Toko tidak ada atau tidak diizinkan untuk kunci ini.');
        }
        if (! $model->is_active || ! $model->isConnected()) {
            return $this->notConnected();
        }

        $auth = $platform === 'shopee' ? app(ShopeeAuth::class) : app(TiktokAuth::class);
        $rejected = $data['rejected_token_sha256'] ?? null;
        $minutes = (int) ceil(($data['min_valid_seconds'] ?? 1800) / 60);

        try {
            $appId = (string) ($platform === 'shopee' ? ShopeeClient::make($model->environment)->partnerId() : TiktokClient::make()->appKey());

            if ($rejected !== null && ! $model->last_refreshed_at?->gt(now()->subSeconds(self::REJECTED_COOLDOWN))) {
                $auth->refresh($model, onlyIfTokenHash: $rejected);
            }
            $auth->refresh($model, onlyIfExpiringWithin: $minutes);
        } catch (LockTimeoutException) {
            return $this->unavailable();
        } catch (ShopeeException|TiktokException $e) {
            $model->refresh();

            if (! $model->isConnected()) {
                return $this->notConnected();
            }
            // Gangguan sementara: token yang dipegang masih boleh dipakai selama belum habis dan tidak ditolak.
            $refused = $rejected !== null && hash_equals(hash('sha256', (string) $model->access_token), $rejected);
            if (! isset($appId) || $refused || $model->accessTokenExpiresSoon(1)) {
                report($e);

                return $this->unavailable();
            }
        }

        return response()->json([
            ...$this->identity($platform, $model),
            'app_id' => $appId,
            'access_token' => $model->access_token,
            'expires_at' => $model->access_token_expires_at->toIso8601String(),
            'shop_cipher' => $platform === 'tiktok' ? $model->shop_cipher : null,
        ]);
    }

    /** @return array{id: int, platform: string, shop_id: string, environment: ?string} */
    private function identity(string $platform, ShopeeShop|TiktokShop $shop): array
    {
        return [
            'id' => $shop->id,
            'platform' => $platform,
            'shop_id' => (string) $shop->shop_id,
            // TikTok tidak punya sandbox terpisah.
            'environment' => $platform === 'shopee' ? $shop->environment : null,
        ];
    }

    private function client(Request $request): IntegrationClient
    {
        return $request->attributes->get('integration');
    }

    private function notConnected(): JsonResponse
    {
        return $this->error(409, 'shop_not_connected', 'Toko tidak aktif atau perlu dihubungkan ulang di Optima.');
    }

    private function unavailable(): JsonResponse
    {
        return $this->error(503, 'token_unavailable', 'Token belum bisa diperbarui. Coba lagi sebentar.')->header('Retry-After', '30');
    }

    private function error(int $status, string $code, string $message): JsonResponse
    {
        return response()->json(['code' => $code, 'message' => $message], $status);
    }
}
