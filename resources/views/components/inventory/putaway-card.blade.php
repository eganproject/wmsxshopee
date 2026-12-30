@props(['putaway', 'racks', 'action', 'awaiting'])
{{-- Kartu "Putaway dari Area Terima" bersama untuk Penerimaan dan Transfer masuk: sisa koli & pcs + tombol Taruh / Taruh semua. --}}
<div class="card mt-6" data-testid="putaway-card">
    <div class="flex flex-col gap-2 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="flex items-center gap-2 text-base font-semibold text-slate-900"><x-heroicon-o-arrows-right-left class="size-5 text-slate-400" /> Putaway dari Area Terima</h2>
            <p class="mt-0.5 text-sm text-slate-500">{{ number_format($putaway['done'], 0, ',', '.') }} dari {{ number_format($putaway['total'], 0, ',', '.') }} pcs sudah di rak{{ $putaway['remaining'] ? ', sisa '.number_format($putaway['remaining'], 0, ',', '.').' pcs di '.$putaway['receipt']['area'] : '. Selesai.' }} Di Android: menu Putaway, scan koli / SKU lalu scan rak.</p>
        </div>
        @if ($awaiting && $putaway['suggest_all'])
            @can('receipts.putaway')
                <form method="POST" action="{{ $action }}">
                    @csrf
                    <input type="hidden" name="all" value="1">
                    <button class="btn-primary" title="Semua koli dan pcs yang punya saran rak (bin tujuan / lokasi tetap SKU) ditaruh sekaligus tanpa scan."><x-heroicon-o-bolt class="size-5" /> Taruh semua ke rak saran</button>
                </form>
            @endcan
        @endif
    </div>
    @if ($awaiting)
        <div class="divide-y divide-slate-100">
            @foreach ($putaway['cartons'] as $c)
                <form method="POST" action="{{ $action }}" class="flex flex-wrap items-center gap-3 px-5 py-2.5 text-sm">
                    @csrf
                    <input type="hidden" name="carton_id" value="{{ $c['id'] }}">
                    <span class="font-mono font-medium text-slate-900">{{ $c['code'] }}</span>
                    <span class="text-slate-600">{{ $c['sku'] }} · {{ $c['qty'] }} pcs</span>
                    @can('receipts.putaway')
                        <select name="to_location_id" class="form-input w-44" @required($putaway['receipt']['rack_scan'] !== 'optional')>
                            <option value="">{{ $putaway['receipt']['rack_scan'] === 'optional' ? 'Tanpa bin' : 'Rak tujuan…' }}</option>
                            @foreach ($racks as $rack)<option value="{{ $rack->id }}" @selected($c['suggested'] === $rack->code)>{{ $rack->code }}{{ $c['suggested'] === $rack->code ? ' (saran)' : '' }}</option>@endforeach
                        </select>
                        <button class="btn-secondary">Taruh</button>
                    @endcan
                </form>
            @endforeach
            @foreach ($putaway['items'] as $i)
                @if ($i['loose_remaining'] > 0)
                    <form method="POST" action="{{ $action }}" class="flex flex-wrap items-center gap-3 px-5 py-2.5 text-sm">
                        @csrf
                        <input type="hidden" name="item_id" value="{{ $i['id'] }}">
                        <span class="font-mono font-medium text-slate-900">{{ $i['sku'] }}</span>
                        <span class="text-slate-600">sisa {{ $i['loose_remaining'] }} pcs</span>
                        @can('receipts.putaway')
                            <input type="number" name="qty" class="form-input w-24" min="1" max="{{ $i['loose_remaining'] }}" value="{{ $i['loose_remaining'] }}" required>
                            <select name="to_location_id" class="form-input w-44" @required($putaway['receipt']['rack_scan'] !== 'optional')>
                                <option value="">{{ $putaway['receipt']['rack_scan'] === 'optional' ? 'Tanpa bin' : 'Rak tujuan…' }}</option>
                                @foreach ($racks as $rack)<option value="{{ $rack->id }}" @selected(($i['suggested']['code'] ?? null) === $rack->code)>{{ $rack->code }}{{ ($i['suggested']['code'] ?? null) === $rack->code ? ' (saran)' : '' }}</option>@endforeach
                            </select>
                            <button class="btn-secondary">Taruh</button>
                        @endcan
                    </form>
                @endif
            @endforeach
        </div>
    @endif
</div>
