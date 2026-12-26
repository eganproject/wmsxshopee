@php
    $totals = [
        'ordered' => $receipt->items->sum(fn ($item) => $item->qty_ordered ?? 0),
        'received' => $receipt->items->sum('qty_received'),
        'damaged' => $receipt->items->sum('qty_damaged'),
    ];
    $hasOrdered = $receipt->items->contains(fn ($item) => $item->qty_ordered !== null);
@endphp

<x-layouts.app :title="$receipt->number">
    <x-slot:breadcrumb>
        <x-heroicon-o-home class="size-4" />
        <x-heroicon-o-chevron-right class="size-3.5" />
        <a href="{{ route('inventory.receipts.index') }}" class="hover:text-slate-700">Penerimaan Barang</a>
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span class="font-medium text-slate-700">{{ $receipt->number }}</span>
    </x-slot:breadcrumb>

    <x-page-header :title="$receipt->number" :description="'Penerimaan dari '.$receipt->supplier->name" icon="heroicon-o-inbox-arrow-down">
        <a href="{{ route('inventory.receipts.index') }}" class="btn-secondary"><x-heroicon-o-arrow-left class="size-5" /> Kembali</a>
        @if ($receipt->isDraft())
            @can('receipts.delete')
                <form id="delete-receipt" method="POST" action="{{ route('inventory.receipts.destroy', $receipt) }}">@csrf @method('DELETE')</form>
                <button type="button" class="btn-secondary hover:text-rose-600"
                        @click="$dispatch('confirm', { form: 'delete-receipt', title: 'Hapus draft?', message: @js("Draft {$receipt->number} akan dihapus permanen."), confirmText: 'Hapus' })">
                    <x-heroicon-o-trash class="size-5" /> Hapus
                </button>
            @endcan
            @can('receipts.create')
                <a href="{{ route('inventory.receipts.edit', $receipt) }}" class="btn-secondary"><x-heroicon-o-pencil-square class="size-5" /> Edit</a>
            @endcan
            @can('receipts.receive')
                <form id="receive-receipt" method="POST" action="{{ route('inventory.receipts.receive', $receipt) }}">@csrf</form>
                <button type="button" class="btn-primary"
                        @click="$dispatch('confirm', { form: 'receive-receipt', title: @js($receipt->requiresApproval() ? 'Ajukan penerimaan?' : 'Konfirmasi diterima?'), message: @js($receipt->requiresApproval() ? "Dokumen diajukan ke kepala gudang. Stok {$totals['received']} barang baru masuk setelah disetujui." : ($receipt->stagesPutaway() ? "Stok {$totals['received']} barang kondisi baik masuk ke Area Terima, lalu dipindah ke rak lewat Putaway. Setelah ini dokumen tidak bisa diubah." : "Stok {$totals['received']} barang kondisi baik akan masuk ke lokasi bin. Setelah ini dokumen tidak bisa diubah.")), confirmText: @js($receipt->requiresApproval() ? 'Ajukan' : 'Terima'), variant: 'primary' })">
                    <x-heroicon-o-check class="size-5" /> {{ $receipt->requiresApproval() ? 'Ajukan Terima' : 'Terima' }}
                </button>
            @endcan
        @endif
        @if ($receipt->isPendingApproval())
            @can('receipts.approve')
                <form id="reject-receipt" method="POST" action="{{ route('inventory.receipts.reject', $receipt) }}" class="flex items-center gap-2">
                    @csrf
                    <input type="text" name="note" class="form-input w-56" placeholder="Alasan penolakan" value="{{ old('note') }}" required>
                    <button class="btn-secondary hover:text-rose-600"><x-heroicon-o-x-mark class="size-5" /> Tolak</button>
                </form>
                <form id="approve-receipt" method="POST" action="{{ route('inventory.receipts.approve', $receipt) }}">@csrf</form>
                <button type="button" class="btn-primary"
                        @click="$dispatch('confirm', { form: 'approve-receipt', title: 'Setujui penerimaan?', message: @js("Stok {$totals['received']} barang kondisi baik akan masuk".($receipt->stagesPutaway() ? ' ke Area Terima (menunggu putaway).' : ' ke lokasi bin.')), confirmText: 'Setujui', variant: 'primary' })">
                    <x-heroicon-o-check-badge class="size-5" /> Setujui
                </button>
            @endcan
        @endif
    </x-page-header>


    <div class="card mb-6 grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4">
        <div>
            <p class="text-xs text-slate-500">Status</p>
            <p class="mt-1">@include('inventory.receipts._status')</p>
        </div>
        <div>
            <p class="text-xs text-slate-500">Tanggal Terima</p>
            <p class="mt-1 text-sm font-medium text-slate-900">{{ $receipt->receipt_date->translatedFormat('d F Y') }}</p>
        </div>
        <div>
            <p class="text-xs text-slate-500">Supplier</p>
            <p class="mt-1 text-sm font-medium text-slate-900">{{ $receipt->supplier->name }}</p>
            <p class="font-mono text-xs text-slate-500">{{ $receipt->supplier->code }}</p>
        </div>
        <div>
            <p class="text-xs text-slate-500">Gudang <span class="whitespace-nowrap">Tujuan <x-hint text="Gudang yang menerima barang ini." /></span></p>
            <p class="mt-1 text-sm font-medium text-slate-900">{{ $receipt->warehouse->code }} · {{ $receipt->warehouse->name }}</p>
        </div>
        <div>
            <p class="text-xs text-slate-500">No. PO / Surat <span class="whitespace-nowrap">Jalan <x-hint text="Nomor dokumen dari supplier untuk pencocokan." /></span></p>
            <p class="mt-1 text-sm font-medium text-slate-900">{{ $receipt->supplier_reference ?? '—' }}</p>
        </div>
        <div>
            <p class="text-xs text-slate-500">Lampiran</p>
            @if ($receipt->attachment_path)
                <a href="{{ Storage::url($receipt->attachment_path) }}" target="_blank" class="mt-1 inline-flex items-center gap-1 text-sm text-brand-600 hover:underline">
                    <x-heroicon-o-paper-clip class="size-4" /> {{ $receipt->attachmentIsImage() ? 'Foto surat jalan' : 'Dokumen surat jalan' }}
                </a>
            @else
                <p class="mt-1 text-sm text-slate-400">—</p>
            @endif
        </div>
        @if ($receipt->requiresApproval() && ($receipt->submitted_at || $receipt->approved_at))
            <div>
                <p class="text-xs text-slate-500">Persetujuan</p>
                <p class="mt-1 text-sm text-slate-700">Diajukan {{ $receipt->submitter?->name ?? '—' }} · {{ $receipt->submitted_at?->format('d/m/Y H:i') }}</p>
                @if ($receipt->approved_at)
                    <p class="text-xs {{ $receipt->isDraft() ? 'text-rose-600' : 'text-emerald-700' }}">{{ $receipt->isDraft() ? 'Ditolak' : 'Disetujui' }} {{ $receipt->approver?->name ?? '—' }} · {{ $receipt->approved_at->format('d/m/Y H:i') }}@if ($receipt->approval_note) · {{ $receipt->approval_note }}@endif</p>
                @endif
            </div>
        @endif
        <div>
            <p class="text-xs text-slate-500">Dibuat oleh</p>
            <p class="mt-1 text-sm text-slate-700">{{ $receipt->creator?->name ?? '—' }} · {{ $receipt->created_at->format('d/m/Y H:i') }}</p>
        </div>
        <div>
            <p class="text-xs text-slate-500">Diterima <span class="whitespace-nowrap">oleh <x-hint text="Orang yang mengonfirmasi penerimaan. Nomor di bawahnya adalah dokumen mutasi stok yang tercatat." /></span></p>
            @if ($receipt->received_at)
                <p class="mt-1 text-sm text-slate-700">{{ $receipt->receiver?->name ?? '—' }} · {{ $receipt->received_at->format('d/m/Y H:i') }}</p>
                @if ($receipt->movement)
                    @can('inventory.view')
                        <a href="{{ route('inventory.movements.show', $receipt->movement) }}" class="font-mono text-xs text-brand-600 hover:underline">{{ $receipt->movement->number }}</a>
                    @else
                        <span class="font-mono text-xs text-slate-600">{{ $receipt->movement->number }}</span>
                    @endcan
                @endif
                @if ($totals['damaged'])
                    @can('damaged.view')
                        <a href="{{ route('inventory.damaged.index', ['warehouse' => $receipt->warehouse_id]) }}" class="ml-2 text-xs text-brand-600 hover:underline">{{ $totals['damaged'] }} rusak di Stok Rusak</a>
                    @endcan
                @endif
            @else
                <p class="mt-1 text-sm text-slate-400">Belum diterima</p>
            @endif
        </div>
        @if ($receipt->notes)
            <div class="sm:col-span-2 lg:col-span-4">
                <p class="text-xs text-slate-500">Catatan</p>
                <p class="mt-1 text-sm whitespace-pre-line text-slate-700">{{ $receipt->notes }}</p>
            </div>
        @endif
    </div>

    <div class="card">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
                    <tr>
                        <th class="h-8 px-4 py-0 font-normal">#</th>
                        <th class="h-8 px-4 py-0 font-normal">SKU</th>
                        <th class="h-8 px-4 py-0 font-normal">Produk / Varian</th>
                        @if ($hasOrdered)
                            <th class="h-8 px-4 py-0 text-right font-normal"><span class="whitespace-nowrap">Dipesan <x-hint text="Jumlah yang dipesan ke supplier." /></span></th>
                        @endif
                        <th class="h-8 px-4 py-0 text-right font-normal">Diterima <span class="whitespace-nowrap">Baik <x-hint text="Barang kondisi baik yang masuk stok di lokasi bin." /></span></th>
                        <th class="h-8 px-4 py-0 text-right font-normal"><span class="whitespace-nowrap">Rusak <x-hint text="Barang rusak yang masuk Stok Rusak gudang." /></span></th>
                        @if ($hasOrdered)
                            <th class="h-8 px-4 py-0 text-right font-normal"><span class="whitespace-nowrap">Selisih <x-hint text="Dipesan dikurangi (Diterima Baik + Rusak). Positif berarti kiriman kurang." /></span></th>
                        @endif
                        <th class="h-8 px-4 py-0 font-normal">Lokasi <span class="whitespace-nowrap">Bin <x-hint text="Bin tempat barang ditaruh. Tanpa bin berarti stok belum ditaruh di rak." /></span></th>
                        <th class="h-8 px-4 py-0 font-normal">Keterangan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($receipt->items as $item)
                        @php($variance = $item->variance())
                        <tr>
                            <td class="px-4 py-2.5 text-slate-400">{{ $loop->iteration }}</td>
                            <td class="px-4 py-2.5 font-mono font-medium text-slate-900">{{ $item->variant->sku }}</td>
                            <td class="cell-wrap px-4 py-2.5">
                                <p class="font-medium text-slate-900">{{ $item->variant->product->name }}</p>
                                @if ($item->variant->name)
                                    <p class="text-xs text-slate-500">{{ $item->variant->name }}</p>
                                @endif
                            </td>
                            @if ($hasOrdered)
                                <td class="px-4 py-2.5 text-right tabular-nums text-slate-600">{{ $item->qty_ordered === null ? '—' : number_format($item->qty_ordered, 0, ',', '.') }}</td>
                            @endif
                            <td class="px-4 py-2.5 text-right font-semibold tabular-nums text-slate-900">
                                {{ number_format($item->qty_received, 0, ',', '.') }}
                                <span class="text-xs font-normal text-slate-500">{{ $item->variant->product->unit->code }}</span>
                            </td>
                            <td @class(['px-4 py-2.5 text-right tabular-nums', 'text-rose-600' => $item->qty_damaged > 0, 'text-slate-400' => ! $item->qty_damaged])>
                                {{ number_format($item->qty_damaged, 0, ',', '.') }}
                            </td>
                            @if ($hasOrdered)
                                <td @class([
                                    'px-4 py-2.5 text-right font-medium tabular-nums',
                                    'text-slate-400' => $variance === null,
                                    'text-rose-600' => $variance !== null && $variance < 0,
                                    'text-amber-600' => $variance !== null && $variance > 0,
                                    'text-emerald-600' => $variance === 0,
                                ])>
                                    {{ $variance === null ? '—' : ($variance > 0 ? '+' : '').$variance }}
                                </td>
                            @endif
                            <td @class(['px-4 py-2.5', 'font-mono text-slate-700' => $item->location, 'text-slate-400' => ! $item->location])>{{ $item->location?->code ?? 'Tanpa bin' }}</td>
                            <td class="cell-wrap px-4 py-2.5 text-slate-600">{{ $item->notes ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="border-t border-slate-200 bg-slate-50 text-[13px]">
                    <tr>
                        <td colspan="3" class="px-4 py-2 text-right text-slate-500">Total</td>
                        @if ($hasOrdered)
                            <td class="px-4 py-2 text-right font-medium tabular-nums text-slate-700">{{ number_format($totals['ordered'], 0, ',', '.') }}</td>
                        @endif
                        <td class="px-4 py-2 text-right font-semibold tabular-nums text-slate-900">{{ number_format($totals['received'], 0, ',', '.') }}</td>
                        <td class="px-4 py-2 text-right font-medium tabular-nums text-slate-700">{{ number_format($totals['damaged'], 0, ',', '.') }}</td>
                        <td colspan="{{ $hasOrdered ? 3 : 2 }}"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    @if ($receipt->labelsCartons() && ! $receipt->isDraft())
        @php($cartons = $receipt->cartons()->with(['variant', 'location'])->get())
        <div class="card mt-6">
            <div class="flex flex-col gap-2 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                <h2 class="text-base font-semibold text-slate-900">Koli berlabel <span class="text-sm font-normal text-slate-500">· {{ $cartons->count() }} koli</span></h2>
                <div class="flex gap-2">
                    @can('cartons.view')
                        <a href="{{ \App\Support\Frontend::url('inventory.cartons.index', ['receipt' => $receipt->id]) }}" class="btn-secondary">Buka di halaman Koli</a>
                    @endcan
                    @can('cartons.manage')
                        <a href="{{ route('labels.cartons', ['receipt' => $receipt->id]) }}" target="_blank" class="btn-primary"><x-heroicon-o-qr-code class="size-5" /> Cetak Label Koli</a>
                    @endcan
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
                        <tr><th class="h-8 px-4 py-0 font-normal">Kode Koli</th><th class="h-8 px-4 py-0 font-normal">SKU</th><th class="h-8 px-4 py-0 text-right font-normal">Isi</th><th class="h-8 px-4 py-0 font-normal">Rak</th><th class="h-8 px-4 py-0 font-normal">Status</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($cartons as $carton)
                            <tr>
                                <td class="px-4 py-2 font-mono font-medium text-slate-900"><a href="{{ route('cartons.qr', ['code' => $carton->code]) }}" class="hover:text-brand-600">{{ $carton->code }}</a></td>
                                <td class="px-4 py-2 font-mono text-slate-700">{{ $carton->variant->sku }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">{{ $carton->qty_current }} / {{ $carton->qty_initial }}</td>
                                <td class="px-4 py-2 font-mono text-slate-600">{{ $carton->location?->code ?? 'Tanpa bin' }}</td>
                                <td class="px-4 py-2"><span class="badge badge-{{ $carton->statusColor() }}">{{ $carton->statusLabel() }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($putaway)
        <div class="card mt-6">
            <div class="flex flex-col gap-2 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="flex items-center gap-2 text-base font-semibold text-slate-900"><x-heroicon-o-arrows-right-left class="size-5 text-slate-400" /> Putaway dari Area Terima</h2>
                    <p class="mt-0.5 text-sm text-slate-500">{{ number_format($putaway['done'], 0, ',', '.') }} dari {{ number_format($putaway['total'], 0, ',', '.') }} pcs sudah di rak{{ $putaway['remaining'] ? ', sisa '.number_format($putaway['remaining'], 0, ',', '.').' pcs di '.$putaway['receipt']['area'] : '. Selesai.' }} Di Android: menu Putaway, scan koli / SKU lalu scan rak.</p>
                </div>
            </div>
            @if ($receipt->awaitsPutaway())
                <div class="divide-y divide-slate-100">
                    @foreach ($putaway['cartons'] as $c)
                        <form method="POST" action="{{ route('inventory.receipts.putaway', $receipt) }}" class="flex flex-wrap items-center gap-3 px-5 py-2.5 text-sm">
                            @csrf
                            <input type="hidden" name="carton_id" value="{{ $c['id'] }}">
                            <span class="font-mono font-medium text-slate-900">{{ $c['code'] }}</span>
                            <span class="text-slate-600">{{ $c['sku'] }} · {{ $c['qty'] }} pcs</span>
                            @can('receipts.putaway')
                                <select name="to_location_id" class="form-input w-44" @required($putaway['receipt']['rack_scan'] !== 'optional')>
                                    <option value="">{{ $putaway['receipt']['rack_scan'] === 'optional' ? 'Tanpa bin' : 'Rak tujuan…' }}</option>
                                    @foreach ($racks as $rack)<option value="{{ $rack->id }}" @selected($c['suggested'] === $rack->code)>{{ $rack->code }}</option>@endforeach
                                </select>
                                <button class="btn-secondary">Taruh</button>
                            @endcan
                        </form>
                    @endforeach
                    @foreach ($putaway['items'] as $i)
                        @if ($i['loose_remaining'] > 0)
                            <form method="POST" action="{{ route('inventory.receipts.putaway', $receipt) }}" class="flex flex-wrap items-center gap-3 px-5 py-2.5 text-sm">
                                @csrf
                                <input type="hidden" name="item_id" value="{{ $i['id'] }}">
                                <span class="font-mono font-medium text-slate-900">{{ $i['sku'] }}</span>
                                <span class="text-slate-600">sisa {{ $i['loose_remaining'] }} pcs</span>
                                @can('receipts.putaway')
                                    <input type="number" name="qty" class="form-input w-24" min="1" max="{{ $i['loose_remaining'] }}" value="{{ $i['loose_remaining'] }}" required>
                                    <select name="to_location_id" class="form-input w-44" @required($putaway['receipt']['rack_scan'] !== 'optional')>
                                        <option value="">{{ $putaway['receipt']['rack_scan'] === 'optional' ? 'Tanpa bin' : 'Rak tujuan…' }}</option>
                                        @foreach ($racks as $rack)<option value="{{ $rack->id }}" @selected(($i['suggested']['code'] ?? null) === $rack->code)>{{ $rack->code }}</option>@endforeach
                                    </select>
                                    <button class="btn-secondary">Taruh</button>
                                @endcan
                            </form>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>
    @endif

    <p class="mt-4 flex items-center gap-1.5 text-xs text-slate-500">
        @if ($receipt->isDraft())
            <x-heroicon-o-information-circle class="size-4" /> Stok belum bertambah. Klik {{ $receipt->requiresApproval() ? 'Ajukan Terima' : 'Terima' }} setelah barang dicek{{ $receipt->stagesPutaway() ? '.' : ' dan ditaruh di lokasi bin.' }}
            @if ($receipt->approval_note)<span class="text-rose-600">Ditolak: {{ $receipt->approval_note }}</span>@endif
        @elseif ($receipt->isPendingApproval())
            <x-heroicon-o-clock class="size-4" /> Menunggu persetujuan kepala gudang. Stok belum bertambah; dokumen terkunci sampai disetujui atau ditolak.
        @else
            <x-heroicon-o-lock-closed class="size-4" /> Penerimaan yang sudah diterima tidak bisa diubah. Untuk koreksi, catat penyesuaian stok.
        @endif
    </p>

    <x-activity.history :subject="$receipt" />
</x-layouts.app>
