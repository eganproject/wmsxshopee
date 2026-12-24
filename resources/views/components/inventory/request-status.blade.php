@props(['request'])

@php
    $classes = [
        'amber' => 'bg-amber-50 text-amber-700',
        'sky' => 'bg-sky-50 text-sky-700',
        'emerald' => 'bg-emerald-50 text-emerald-700',
        'slate' => 'bg-slate-100 text-slate-600',
    ];
@endphp

<span class="inline-flex cursor-help items-center rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap {{ $classes[$request->statusColor()] ?? $classes['slate'] }}"
      data-hint-title="{{ $request->statusLabel() }}" data-hint="{{ \App\Models\StockRequest::STATUSES[$request->status]['hint'] ?? $request->statusLabel() }}">
    {{ $request->statusLabel() }}
</span>
