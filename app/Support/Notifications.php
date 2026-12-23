<?php

namespace App\Support;

use App\Models\SalesOrder;
use App\Models\User;
use App\Services\AlertService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Halaman Notifikasi & lonceng untuk frontend Next.js: setiap grup peringatan
 * AlertService diubah ke bentuk baris yang seragam, sehingga satu komponen
 * React bisa menampilkan semua jenis peringatan.
 */
class Notifications
{
    public function __construct(private AlertService $alerts) {}

    /**
     * Ringkasan lonceng (cache 60 dtk di AlertService).
     *
     * @return array{total: int, unread: int, groups: list<array<string, mixed>>, urls: array{index: string}}
     */
    public function summary(User $user): array
    {
        $summary = $this->alerts->summary($user);

        return [
            'total' => $summary['total'],
            'unread' => $summary['unread'],
            'groups' => collect($summary['groups'])->filter(fn ($g) => $g['count'] > 0)
                ->sortByDesc(fn ($g) => $g['unread'] > 0)->values()->all(),
            'urls' => ['index' => Frontend::url('notifications.index')],
        ];
    }

    /** @return array<string, mixed> */
    public function page(User $user, int $limit = 10): array
    {
        // Halaman ini selalu menghitung ulang, jadi lonceng ikut disegarkan.
        AlertService::forget($user);
        $groups = collect($this->alerts->groups($user, $limit));

        return [
            'unread' => $groups->sum('unread'),
            'total' => $groups->sum('count'),
            'groups' => $groups->map(fn (array $group) => [
                'key' => $group['key'],
                'label' => $group['label'],
                'hint' => $group['hint'],
                'count' => $group['count'],
                'unread' => $group['unread'],
                'icon' => $group['icon'],
                'tone' => $group['tone'],
                'actions' => $this->groupActions($user, $group['key']),
                'items' => $group['items']->map(fn ($item) => $this->item($user, $group['key'], $item))->values()->all(),
                'more' => max(0, $group['count'] - $group['items']->count()),
            ])->values()->all(),
            'urls' => [
                'reorder' => $user->can('reports.view') ? Frontend::url('reports.reorder') : null,
            ],
        ];
    }

    /** @return array{0: string, 1: string} */
    public function read(Request $request, User $user): array
    {
        $data = $request->validate([
            'group' => ['nullable', 'string', 'max:40', 'regex:/^[a-z_]+$/'],
            'item' => ['nullable', 'string', 'max:191'],
        ]);

        $group = $data['group'] ?? null;

        if ($group !== null && ! empty($data['item'])) {
            $this->alerts->markItemRead($user, $group, $data['item']);
        } else {
            $this->alerts->markRead($user, $group);
        }

        return ['success', $group === null ? 'Semua notifikasi ditandai sudah dibaca.' : 'Notifikasi ditandai sudah dibaca.'];
    }

    /** @return list<array{label: string, url: string, primary: bool}> */
    private function groupActions(User $user, string $key): array
    {
        $link = fn (string $label, string $url, bool $primary = false) => ['label' => $label, 'url' => $url, 'primary' => $primary];
        $orders = fn (array $params) => Frontend::url('sales.orders.index', $params);

        return match ($key) {
            'low_stock' => $user->can('reports.view') ? [$link('Lihat semua', Frontend::url('reports.min-stock')), $link('Saran pembelian', Frontend::url('reports.reorder'), true)] : [],
            'refill' => [$link('Buat transfer', Frontend::url('inventory.transfers.index'), true)],
            'bundles' => $user->can('products.view') ? [$link('Lihat paket', Frontend::url('master.bundles.index'))] : [],
            'held_orders' => [$link('Lihat pesanan', $orders(['status' => 'draft', 'dates' => 'all']))],
            'unmapped_orders' => [$link('Lihat pesanan', $orders(['shopee' => 'unmapped']))],
            'cancel_requests' => [$link('Lihat pesanan', $orders(['mp' => 'cancel_requested', 'dates' => 'all']))],
            'courier_pending' => [$link('Lihat pesanan', $orders(['shopee' => 'courier_overdue']))],
            'shopee_ahead' => [$link('Lihat pesanan', $orders(['shopee' => 'shopee_ahead']))],
            'qc_skipped' => [$link('Lihat pesanan', $orders(['qc' => 'unchecked']))],
            'pending_orders' => [$link('Lihat pesanan', $orders(['dates' => 'all']))],
            'draft_orders' => [$link('Lihat pesanan', $orders(['status' => 'draft', 'dates' => 'all']))],
            'draft_receipts' => [$link('Lihat penerimaan', Frontend::url('inventory.receipts.index', ['status' => 'draft']))],
            'marketplace' => [$link('Riwayat sinkron', Frontend::url('marketplace.sync-logs'))],
            'backup' => [$link('Backup database', Frontend::url('admin.backups.index'))],
            'pending_adjustments' => [$link('Lihat penyesuaian', Frontend::url('inventory.adjustments.index', ['status' => 'pending']))],
            default => [],
        };
    }

    /**
     * Satu baris peringatan dalam bentuk seragam.
     *
     * @return array{key: string, unread: bool, title: string, title_url: ?string, subtitle: ?string, lines: list<array{text: string, tone?: string, mono?: bool}>, right: ?array{primary: string, primary_tone?: string, secondary?: ?string, secondary_title?: ?string}, action: ?array{label: string, url: string, icon?: string}}
     */
    private function item(User $user, string $group, mixed $item): array
    {
        $fmt = fn ($value) => number_format((int) $value, 0, ',', '.');
        $human = fn (?Carbon $at) => $at?->diffForHumans();
        $title = fn (?Carbon $at) => $at?->translatedFormat('d M Y H:i');
        $orderUrl = fn (SalesOrder $order) => Frontend::url('sales.orders.show', $order);
        $channel = fn (SalesOrder $o) => $o->isTiktok() ? 'TikTok' : 'Shopee';

        $row = match ($group) {
            'low_stock' => [
                'title' => $item->sku,
                'title_url' => Frontend::url('inventory.stocks.index', ['view' => 'location', 'search' => $item->sku, 'warehouse' => $item->warehouse_id]),
                'mono' => true,
                'subtitle' => "{$item->warehouse_code} · {$item->product_name}".($item->variant_name ? " · {$item->variant_name}" : ''),
                'right' => [
                    'primary' => (int) $item->available <= 0 ? 'Habis' : $fmt($item->available).' '.$item->unit_code,
                    'primary_tone' => (int) $item->available <= 0 ? 'rose' : 'amber',
                    'secondary' => 'min. '.$fmt($item->min_stock),
                ],
            ],
            'refill' => [
                'title' => $item->variant->sku,
                'mono' => true,
                'subtitle' => "{$item->warehouse->code} ← {$item->supply->code}".($item->urgent ? ' · ada pesanan menunggu' : ''),
                'right' => [
                    'primary' => 'tersedia '.$fmt($item->available),
                    'primary_tone' => $item->urgent ? 'rose' : 'amber',
                    'secondary' => 'saran kirim '.$fmt($item->qty),
                ],
            ],
            'bundles' => [
                'title' => $item->sku,
                'mono' => true,
                'subtitle' => $item->name,
                'right' => ['primary' => $item->items->map(fn ($c) => $c->qty.'× '.$c->variant?->sku)->join(', '), 'primary_tone' => 'muted', 'secondary_title' => 'Komponen'],
            ],
            'unmapped_orders' => [
                'title' => $item->number,
                'title_url' => $orderUrl($item),
                'subtitle' => "{$item->channel_name} · {$item->warehouse?->code}".($item->external_number ? " · {$item->external_number}" : ''),
                'lines' => [['text' => 'Belum dipetakan: '.collect($item->unmapped_skus)->map(fn ($sku) => $sku ?: 'Tanpa SKU')->join(', '), 'tone' => 'amber', 'mono' => true]],
                'action' => ['label' => 'Petakan SKU', 'url' => $orderUrl($item), 'icon' => 'link'],
                'right' => ['primary' => '', 'secondary' => $human($item->ordered_at ?? $item->created_at), 'secondary_title' => $title($item->ordered_at)],
            ],
            'held_orders' => [
                'title' => $item->number,
                'title_url' => $orderUrl($item),
                'subtitle' => "{$item->channel_name} · {$item->warehouse?->code}".($item->external_number ? " · {$item->external_number}" : ''),
                'lines' => $item->shortages->isEmpty()
                    ? [['text' => 'Stok sudah cukup, segera dikonfirmasi otomatis.', 'tone' => 'emerald']]
                    : $item->shortages->map(fn ($short) => ['text' => "{$short->variant->sku} kurang ".$fmt($short->short).' (dipesan '.$fmt($short->needed).', tersedia '.$fmt($short->sellable).') · '
                        .($short->sources->isNotEmpty() ? 'stok ada di '.$short->sources->map(fn ($s) => $s->warehouse->code.' '.$fmt($s->available))->join(', ') : 'habis di semua gudang'), 'tone' => 'rose'])->values()->all(),
                'action' => $item->transferFrom && $user->can('inventory.create')
                    ? ['label' => "Transfer dari {$item->transferFrom->code}", 'url' => Frontend::url('inventory.transfers.create', ['held' => $item->id]), 'icon' => 'truck']
                    : ($item->shortages->isNotEmpty() && $user->can('receipts.create') ? ['label' => 'Catat penerimaan', 'url' => Frontend::url('inventory.receipts.create')] : null),
                'right' => ['primary' => '', 'secondary' => $human($item->ordered_at ?? $item->created_at), 'secondary_title' => $title($item->ordered_at)],
            ],
            'courier_pending', 'shopee_ahead' => (function () use ($item, $group, $orderUrl, $human, $title, $channel) {
                $since = $group === 'courier_pending' ? $item->shipped_at : $item->shopee_synced_at;

                return [
                    'title' => $item->number,
                    'title_url' => $orderUrl($item),
                    'subtitle' => ($item->tracking_number ?? $item->external_number).' · '.$item->warehouse?->code,
                    'right' => ['primary' => 'Gudang: '.$item->statusLabel().' · '.$channel($item).': '.($item->isTiktok() ? $item->tiktokStatusLabel() : $item->shopeeStatusLabel()), 'secondary' => $human($since), 'secondary_title' => $title($since)],
                ];
            })(),
            'cancel_requests' => [
                'title' => $item->number,
                'title_url' => $orderUrl($item),
                'subtitle' => "{$item->channel_name} · {$item->warehouse?->code}".($item->tracking_number ? " · {$item->tracking_number}" : ($item->external_number ? " · {$item->external_number}" : '')),
                'right' => [
                    'primary' => $item->status === 'packed' ? 'Sudah dikemas: tahan paket' : 'Gudang: '.$item->statusLabel(),
                    'primary_tone' => $item->status === 'packed' ? 'rose' : null,
                    'secondary' => 'Putuskan di '.$channel($item).' Seller Center',
                ],
            ],
            'qc_skipped' => [
                'title' => $item->number,
                'title_url' => $orderUrl($item),
                'subtitle' => ($item->tracking_number ?? $item->external_number).' · '.$item->warehouse?->code,
                'right' => ['primary' => 'Dikirim otomatis dari '.$channel($item), 'secondary' => $human($item->shipped_at), 'secondary_title' => $title($item->shipped_at)],
            ],
            'pending_orders', 'draft_orders' => (function () use ($item, $group, $orderUrl, $human, $title) {
                $since = $group === 'pending_orders' ? $item->confirmed_at : $item->created_at;

                return [
                    'title' => $item->number,
                    'title_url' => $orderUrl($item),
                    'subtitle' => "{$item->customer_name} · {$item->warehouse?->code}".($item->external_number ? " · {$item->external_number}" : ''),
                    'right' => ['primary' => SalesOrder::STATUSES[$item->status]['label'] ?? $item->status, 'secondary' => $human($since), 'secondary_title' => $title($since)],
                ];
            })(),
            'marketplace', 'backup' => [
                'title' => $item->shop,
                'title_url' => $item->url,
                'lines' => [['text' => $item->problem, 'tone' => $item->severe ? 'rose' : null]],
                'right' => $item->since ? ['primary' => '', 'secondary' => $human($item->since), 'secondary_title' => $title($item->since)] : null,
            ],
            'draft_receipts' => [
                'title' => $item->number,
                'title_url' => Frontend::url('inventory.receipts.show', $item),
                'subtitle' => ($item->supplier?->name ?? 'Tanpa supplier').' · '.$item->warehouse?->code,
                'right' => ['primary' => '', 'secondary' => $human($item->created_at), 'secondary_title' => $title($item->created_at)],
            ],
            'pending_adjustments' => [
                'title' => $item->number,
                'title_url' => Frontend::url('inventory.adjustments.show', $item),
                'subtitle' => $item->reasonLabel().' · '.$item->warehouse?->code.' · diajukan '.($item->submitter?->name ?? '—'),
                'right' => ['primary' => '', 'secondary' => $human($item->submitted_at), 'secondary_title' => $title($item->submitted_at)],
            ],
            default => ['title' => (string) ($item->number ?? $item->sku ?? $item->alert_key)],
        };

        return [
            'key' => (string) $item->alert_key,
            'unread' => (bool) $item->alert_unread,
            'title' => $row['title'],
            'title_url' => $row['title_url'] ?? null,
            'mono' => $row['mono'] ?? false,
            'subtitle' => $row['subtitle'] ?? null,
            'lines' => $row['lines'] ?? [],
            'right' => $row['right'] ?? null,
            'action' => $row['action'] ?? null,
        ];
    }
}
