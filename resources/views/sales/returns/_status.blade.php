@php($meta = \App\Models\SalesReturn::STATUSES[$return->status] ?? ['label' => $return->status, 'color' => 'slate', 'hint' => ''])
@php($classes = ['amber' => 'bg-amber-50 text-amber-700', 'sky' => 'bg-sky-50 text-sky-700', 'emerald' => 'bg-emerald-50 text-emerald-700'][$meta['color']] ?? 'bg-slate-100 text-slate-600')
<span class="inline-flex cursor-help items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap {{ $classes }}"
      data-hint-title="{{ $meta['label'] }}" data-hint="{{ $meta['hint'] }}">
    @if ($return->isFinal())
        <x-heroicon-o-check-circle class="size-3.5" />
    @elseif ($return->isInspected())
        <x-heroicon-o-clipboard-document-check class="size-3.5" />
    @else
        <x-heroicon-o-inbox-arrow-down class="size-3.5" />
    @endif
    {{ $meta['label'] }}
</span>
