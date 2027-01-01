<?php

namespace App\Console\Commands;

use App\Models\IntegrationClient;
use Illuminate\Console\Command;

/** Kunci API antarsistem (/api/integration/v1), lihat docs/INTEGRASI-API.md. */
class IntegrationKey extends Command
{
    protected $signature = 'integration:key
        {action : create, list, shops (ganti daftar toko), products (izin membuat SKU) atau revoke}
        {name? : Nama sistem, cth. "Sistem Otomasi"}
        {--shop=* : Toko yang diizinkan, cth. --shop=shopee:123456 (ID toko di marketplace)}
        {--off : Cabut izin membuat SKU (untuk products)}';

    protected $description = 'Buat, lihat, atur toko atau cabut kunci API untuk sistem lain';

    public function handle(): int
    {
        $action = $this->argument('action');

        if ($action === 'list') {
            $this->table(['Nama', 'Kunci', 'Toko', 'Buat SKU', 'Terakhir dipakai', 'Status'], IntegrationClient::orderBy('id')->get()->map(fn (IntegrationClient $c) => [
                $c->name, $c->key_prefix.'…', implode(', ', $c->shops) ?: '-', $c->can_create_products ? 'Ya' : 'Tidak', $c->last_used_at ? "{$c->last_used_at} ({$c->last_used_ip})" : '-', $c->revoked_at ? 'Dicabut' : 'Aktif',
            ])->all());

            return self::SUCCESS;
        }

        if (! in_array($action, ['create', 'shops', 'products', 'revoke'], true)) {
            return $this->fails('Aksi harus create, list, shops, products atau revoke.');
        }

        $name = trim((string) $this->argument('name'));
        $shops = array_values(array_unique($this->option('shop')));

        if ($name === '') {
            return $this->fails('Nama sistem wajib diisi.');
        }
        foreach ($shops as $ref) {
            if (! preg_match('/^(shopee|tiktok):\d+$/', $ref)) {
                return $this->fails("Toko \"{$ref}\" tidak dikenali. Contoh: shopee:123456");
            }
        }
        if (in_array($action, ['create', 'shops'], true) && $shops === []) {
            return $this->fails('Sebutkan minimal satu toko dengan --shop.');
        }

        $client = IntegrationClient::where('name', $name)->first();

        if ($action === 'create') {
            if ($client) {
                return $this->fails("Nama \"{$name}\" sudah dipakai. Pakai nama lain.");
            }

            [, $key] = IntegrationClient::issue($name, $shops);
            $this->info("Kunci untuk {$name} (hanya ditampilkan sekali, simpan sekarang):");
            $this->line($key);
            $this->warnUnknown($shops);

            return self::SUCCESS;
        }

        if (! $client || $client->revoked_at) {
            return $this->fails("Kunci aktif bernama \"{$name}\" tidak ditemukan.");
        }

        if ($action === 'shops') {
            $client->update(['shops' => $shops]);
            $this->info("Toko untuk {$name}: ".implode(', ', $shops));
            $this->warnUnknown($shops);
        } elseif ($action === 'products') {
            $client->update(['can_create_products' => ! $this->option('off')]);
            $this->info($client->can_create_products ? "{$name} sekarang boleh membuat SKU baru." : "{$name} tidak boleh lagi membuat SKU.");
        } else {
            $client->forceFill(['revoked_at' => now()])->save();
            $this->info("Kunci {$name} dicabut dan langsung tidak berlaku.");
        }

        return self::SUCCESS;
    }

    /** @param  list<string>  $shops */
    private function warnUnknown(array $shops): void
    {
        foreach ($shops as $ref) {
            [$platform, $id] = explode(':', $ref);

            if (! IntegrationClient::PLATFORMS[$platform]::withoutGlobalScope('warehouse_access')->where('shop_id', $id)->exists()) {
                $this->warn("{$ref} belum terhubung di Optima; otomatis bisa dipakai setelah dihubungkan.");
            }
        }
    }

    private function fails(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
