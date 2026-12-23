<?php

namespace App\Http\Controllers\Shopee;

use App\Http\Controllers\Controller;
use App\Models\ShopeeSetting;
use App\Models\ShopeeShop;
use App\Models\Warehouse;
use App\Rules\AccessibleRecord;
use App\Services\Shopee\ShopeeAuth;
use App\Services\Shopee\ShopeeClient;
use App\Services\Shopee\ShopeeException;
use App\Support\Frontend;
use App\Support\Marketplace\ShopActions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ShopeeShopController extends Controller
{
    /** Arahkan ke halaman otorisasi Shopee; pemilik toko login Shopee Seller lalu menyetujui. */
    public function connect(Request $request, ShopeeAuth $auth): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('is_active', true), new AccessibleRecord(Warehouse::class)],
        ], [], ['warehouse_id' => 'gudang pengirim']);

        $client = ShopeeClient::make();

        if (! $client->isConfigured()) {
            return redirect(Frontend::url('marketplace.settings', ['tab' => 'shopee']))->with('error', 'Isi Partner ID & Partner Key Shopee dulu sebelum menghubungkan toko.');
        }

        $state = Str::random(32);
        $request->session()->put('shopee_auth', [
            'state' => $state,
            'environment' => $client->environment,
            'warehouse_id' => (int) $data['warehouse_id'],
            'expires_at' => now()->addMinutes(30)->getTimestamp(),
        ]);

        $redirect = ShopeeSetting::current()->callbackUrl().'?'.http_build_query(['state' => $state]);

        return redirect()->away($client->authorizationUrl($redirect));
    }

    /** Shopee mengarahkan kembali ke sini dengan ?code=...&shop_id=... (atau main_account_id). */
    public function callback(Request $request, ShopeeAuth $auth): RedirectResponse
    {
        $pending = $request->session()->pull('shopee_auth');

        if (! $pending || $pending['expires_at'] < now()->getTimestamp()
            || ! hash_equals($pending['state'], (string) $request->query('state'))) {
            return redirect()->route('marketplace.shops', ['platform' => 'shopee'])->with('error', 'Sesi otorisasi Shopee tidak valid atau sudah kedaluwarsa. Ulangi dari tombol Hubungkan Toko.');
        }

        $code = (string) $request->query('code');
        $shopId = $request->integer('shop_id') ?: null;
        $mainAccountId = $request->integer('main_account_id') ?: null;

        if ($code === '' || (! $shopId && ! $mainAccountId)) {
            return redirect()->route('marketplace.shops', ['platform' => 'shopee'])->with('error', 'Otorisasi dibatalkan atau Shopee tidak mengirim kode otorisasi.');
        }

        try {
            $shops = $auth->connect(ShopeeClient::make($pending['environment']), $code, $shopId, $mainAccountId, $pending['warehouse_id']);
        } catch (ShopeeException $e) {
            return redirect()->route('marketplace.shops', ['platform' => 'shopee'])->with('error', 'Gagal menghubungkan toko. '.$e->getMessage());
        }

        // User bertoko terbatas otomatis mendapat akses ke toko yang baru dihubungkannya.
        foreach ($shops as $shop) {
            $request->user()->grantShopAccess('shopee', $shop->id);
        }

        $names = collect($shops)->map->displayName()->implode(', ');

        return redirect()->route('marketplace.shops', ['platform' => 'shopee'])->with('success', "Toko {$names} berhasil terhubung.");
    }

    public function update(Request $request, ShopeeShop $shop): RedirectResponse
    {
        [$type, $message] = ShopActions::update($request, $shop);

        return back()->with($type, $message);
    }

    public function refresh(ShopeeShop $shop): RedirectResponse
    {
        [$type, $message] = ShopActions::refresh($shop);

        return back()->with($type, $message);
    }

    /** Tarik pesanan, resi & retur lalu kirim stok sekarang (biasanya berjalan terjadwal). */
    public function sync(Request $request, ShopeeShop $shop): RedirectResponse
    {
        [$type, $message] = ShopActions::sync($request, $shop);

        return back()->with($type, $message);
    }

    /** Hapus koneksi di Optima (token & pemetaan SKU ikut terhapus). */
    public function destroy(ShopeeShop $shop): RedirectResponse
    {
        [$type, $message] = ShopActions::destroy($shop);

        return redirect()->route('marketplace.shops', ['platform' => 'shopee'])->with($type, $message);
    }
}
