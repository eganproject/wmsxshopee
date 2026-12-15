<?php

namespace App\Console\Commands;

use App\Services\ShippingLabelCache;
use Illuminate\Console\Command;

class PrefetchShippingLabels extends Command
{
    protected $signature = 'labels:prefetch {--prune : Hapus file label pesanan yang sudah lama dikirim / dibatalkan}';

    protected $description = 'Siapkan label resi marketplace di latar belakang untuk pesanan yang pengirimannya sudah diatur';

    public function handle(ShippingLabelCache $cache): int
    {
        if ($this->option('prune')) {
            $pruned = $cache->prune((int) config('marketplace.label_prefetch_keep_days', 30));
            $this->line("{$pruned} file label lama dihapus.");

            return self::SUCCESS;
        }

        if (! ShippingLabelCache::enabled()) {
            $this->line('Penyiapan label di latar belakang dimatikan (MARKETPLACE_LABEL_PREFETCH=false).');

            return self::SUCCESS;
        }

        $queued = ShippingLabelCache::queue(ShippingLabelCache::pending());
        $this->line("{$queued} pesanan diantrekan untuk disiapkan labelnya.");

        return self::SUCCESS;
    }
}
