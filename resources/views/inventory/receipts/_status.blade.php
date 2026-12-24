@php
    $meta = \App\Models\GoodsReceipt::STATUSES[$receipt->status] ?? ['label' => $receipt->status, 'color' => 'slate', 'hint' => ''];
    $cls = match ($meta['color']) {
        'emerald' => 'bg-emerald-50 text-emerald-700',
        'amber' => 'bg-amber-50 text-amber-700',
        'sky' => 'bg-sky-50 text-sky-700',
        default => 'bg-slate-100 text-slate-600',
    };
@endphp
<span class="inline-flex cursor-help items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap {{ $cls }}"
      data-hint-title="{{ $meta['label'] }}" data-hint="{{ $meta['hint'] }}">
    @if ($receipt->isDraft())<x-heroicon-o-document class="size-3.5" />@elseif ($receipt->isPendingApproval())<x-heroicon-o-clock class="size-3.5" />@elseif ($receipt->awaitsPutaway())<x-heroicon-o-arrows-right-left class="size-3.5" />@else<x-heroicon-o-check-circle class="size-3.5" />@endif
    {{ $meta['label'] }}
</span>
