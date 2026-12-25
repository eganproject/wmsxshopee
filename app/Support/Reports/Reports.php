<?php

namespace App\Support\Reports;

use App\Support\ReportsMenu;
use Illuminate\Http\Request;

/** Daftar kelas laporan per kunci route, dan tab antar laporan untuk Next.js. */
class Reports
{
    /** @var array<string, class-string<Report>> */
    public const CLASSES = [
        'stock-locations' => StockLocationsReport::class,
        'balance' => BalanceReport::class,
        'movements' => MovementsReport::class,
        'moving' => MovingReport::class,
        'min-stock' => MinStockReport::class,
        'reorder' => ReorderReport::class,
        'runout' => RunoutReport::class,
        'lost-items' => LostItemsReport::class,
        'request-fulfillment' => RequestFulfillmentReport::class,
        'receiving-queue' => ReceivingQueueReport::class,
        'cartons' => CartonsReport::class,
        'rework' => ReworkReport::class,
    ];

    public static function make(string $key, Request $request): Report
    {
        abort_unless(isset(self::CLASSES[$key]), 404);

        return new (self::CLASSES[$key])($request);
    }

    /** Kunci laporan dari slug halaman Next.js (/laporan/{slug}); null bila tidak ada. */
    public static function keyForSlug(string $slug): ?string
    {
        foreach (ReportsMenu::items() as $item) {
            if ($item['slug'] === $slug) {
                return substr($item['route'], strlen('reports.'));
            }
        }

        return null;
    }

    /** @return list<array{key: string, label: string, icon: string, href: string}> */
    public static function tabs(): array
    {
        return array_map(fn ($item) => [
            'key' => substr($item['route'], strlen('reports.')),
            'label' => $item['label'],
            'icon' => substr($item['icon'], strlen('heroicon-o-')),
            'href' => Report::pageUrl($item['route']),
        ], ReportsMenu::items());
    }

    /** Menu laporan untuk halaman indeks Next.js. */
    public static function groups(): array
    {
        return array_map(fn ($group) => [
            'heading' => $group['heading'],
            'items' => array_map(fn ($item) => [
                'key' => substr($item['route'], strlen('reports.')),
                'label' => $item['label'],
                'description' => $item['description'],
                'icon' => substr($item['icon'], strlen('heroicon-o-')),
                'href' => Report::pageUrl($item['route']),
            ], $group['items']),
        ], ReportsMenu::groups());
    }
}
