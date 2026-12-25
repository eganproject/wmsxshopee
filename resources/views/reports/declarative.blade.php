{{-- Laporan deklaratif: merender hasil Report::api() apa adanya (filter, kartu, kolom, sel), sama dengan komponen report-view di Next.js. --}}
@php
    $rows = $data['rows'];
    $columns = $data['columns'];
    $toneClass = ['rose' => 'text-rose-600', 'amber' => 'text-amber-600', 'emerald' => 'text-emerald-600', 'sky' => 'text-sky-600', 'muted' => 'text-slate-400'];
    $badgeClass = ['rose' => 'bg-rose-50 text-rose-700', 'amber' => 'bg-amber-50 text-amber-800', 'emerald' => 'bg-emerald-50 text-emerald-700', 'sky' => 'bg-sky-50 text-sky-700', 'slate' => 'bg-slate-100 text-slate-600', 'violet' => 'bg-violet-50 text-violet-700', 'brand' => 'bg-brand-50 text-brand-700'];
    $cardCols = ['sm:grid-cols-2', 'sm:grid-cols-2', 'sm:grid-cols-3', 'sm:grid-cols-4', 'sm:grid-cols-5', 'sm:grid-cols-3 lg:grid-cols-6'];
    $filterNames = collect($data['filters'])->pluck('name')->all();
@endphp

<x-layouts.app :title="$title">
    <x-slot:breadcrumb>
        <x-heroicon-o-home class="size-4" />
        <x-heroicon-o-chevron-right class="size-3.5" />
        <a href="{{ route('reports.index') }}" class="hover:text-slate-700">Laporan</a>
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span class="font-medium text-slate-700">{{ $title }}</span>
    </x-slot:breadcrumb>

    <x-page-header :title="$title" :description="$data['description']" :icon="$icon">
        <x-reports.export-button />
    </x-page-header>

    <x-reports.tabs />

    @if ($data['cards'] !== [])
        <div class="mb-6 grid gap-4 {{ $cardCols[min(count($data['cards']), 6) - 1] }}">
            @foreach ($data['cards'] as $card)
                @php($tag = ! empty($card['href']) ? 'a' : 'div')
                <{{ $tag }} @if ($tag === 'a') href="{{ $card['href'] }}" @endif @class(['card p-4', 'transition hover:bg-slate-50/60' => $tag === 'a', 'ring-2 ring-brand-500' => ! empty($card['active'])])>
                    <p class="flex items-center gap-1 text-xs text-slate-500">{{ $card['label'] }} @if (! empty($card['hint'])) <x-hint :text="$card['hint']" /> @endif</p>
                    <p @class(['mt-1 font-semibold tabular-nums', 'text-sm font-medium text-slate-900' => ! empty($card['small']), 'text-xl' => empty($card['small']), $toneClass[$card['tone'] ?? ''] ?? 'text-slate-900' => empty($card['small'])])>
                        {{ $card['value'] }}
                        @if (! empty($card['unit'])) <span class="ml-1 text-xs font-normal text-slate-500">{{ $card['unit'] }}</span> @endif
                    </p>
                    @if (! empty($card['sub'])) <p class="text-xs text-slate-500">{{ $card['sub'] }}</p> @endif
                </{{ $tag }}>
            @endforeach
        </div>
    @endif

    <div class="card">
        <form method="GET" class="flex flex-col gap-3 border-b border-slate-100 p-4 lg:flex-row lg:flex-wrap lg:items-center">
            @foreach ($data['filters'] as $filter)
                @if ($filter['type'] === 'search')
                    <div class="relative flex-1 lg:min-w-56">
                        <x-heroicon-o-magnifying-glass class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
                        <input type="search" name="{{ $filter['name'] }}" value="{{ $filter['value'] }}" placeholder="{{ $filter['placeholder'] ?? '' }}" class="form-input pl-8">
                    </div>
                @elseif ($filter['type'] === 'select')
                    <select name="{{ $filter['name'] }}" class="form-input {{ $filter['width'] ?? 'lg:w-48' }}" title="{{ $filter['label'] ?? '' }}" onchange="this.form.submit()">
                        @foreach ($filter['options'] as $option)
                            <option value="{{ $option['value'] }}" @selected((string) $filter['value'] === (string) $option['value'])>{{ $option['text'] }}</option>
                        @endforeach
                    </select>
                @elseif ($filter['type'] === 'date')
                    <input type="date" name="{{ $filter['name'] }}" value="{{ $filter['value'] }}" class="form-input lg:w-40" title="{{ $filter['label'] ?? '' }}" @if (! empty($filter['max'])) max="{{ $filter['max'] }}" @endif>
                @elseif ($filter['type'] === 'number')
                    <label class="flex items-center gap-2 text-sm text-slate-600">
                        {{ $filter['prefix'] ?? '' }}
                        <input type="number" name="{{ $filter['name'] }}" value="{{ $filter['value'] }}" min="{{ $filter['min'] ?? 0 }}" max="{{ $filter['max'] ?? '' }}" class="form-input {{ $filter['width'] ?? 'w-20' }}">
                        {{ $filter['suffix'] ?? '' }}
                    </label>
                @elseif ($filter['type'] === 'check')
                    <label class="flex items-center gap-2 text-sm text-slate-600">
                        <input type="checkbox" name="{{ $filter['name'] }}" value="1" @checked($filter['value']) class="rounded border-slate-300" onchange="this.form.submit()"> {{ $filter['label'] ?? '' }}
                    </label>
                @endif
            @endforeach
            <div class="flex gap-2">
                <button type="submit" class="btn-secondary"><x-heroicon-o-funnel class="size-5" /> {{ $data['submit_label'] ?? 'Filter' }}</button>
                @if (request()->hasAny($filterNames))
                    <a href="{{ url()->current() }}" class="btn-icon" title="Reset filter"><x-heroicon-o-x-mark class="size-5" /></a>
                @endif
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
                    <tr>
                        @foreach ($columns as $column)
                            <th @class(['h-8 px-4 py-0 font-normal', 'text-right' => ($column['align'] ?? null) === 'right'])>
                                <span class="whitespace-nowrap">{{ $column['label'] }} @if (! empty($column['hint'])) <x-hint :text="$column['hint']" /> @endif</span>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($rows as $row)
                        <tr class="hover:bg-slate-50/60">
                            @foreach ($columns as $column)
                                @php($cell = $row[$column['key']] ?? ['text' => '—'])
                                @php($right = ($column['align'] ?? null) === 'right')
                                <td @class(['px-4 py-2.5 align-top', 'text-right whitespace-nowrap' => $right])>
                                    @if (! empty($cell['badge']))
                                        <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium {{ $badgeClass[$cell['badge']['color']] ?? $badgeClass['slate'] }}">{{ $cell['badge']['label'] }}</span>
                                    @else
                                        <span @class(['font-mono whitespace-nowrap' => ! empty($cell['mono']), 'font-semibold' => ! empty($cell['bold']), 'tabular-nums' => $right, 'block max-w-40 truncate' => ! empty($cell['truncate']),
                                            $toneClass[$cell['tone'] ?? ''] ?? (! empty($cell['bold']) ? 'text-slate-900' : (! empty($cell['mono']) ? 'text-slate-700' : 'text-slate-600'))])
                                            @if (! empty($cell['title'])) title="{{ $cell['title'] }}" @endif>
                                            @if (! empty($cell['prefix'])) <span class="mr-1 text-slate-500">{{ $cell['prefix'] }}</span> @endif
                                            @if (! empty($cell['href']))
                                                <a href="{{ $cell['href'] }}" class="hover:text-brand-600">{{ $cell['text'] }}</a>
                                            @else
                                                {{ $cell['text'] }}
                                            @endif
                                            @if (! empty($cell['unit'])) <span class="text-xs font-normal text-slate-500">{{ $cell['unit'] }}</span> @endif
                                        </span>
                                    @endif
                                    @if (! empty($cell['link']))
                                        @if (! empty($cell['link']['href']))
                                            <a href="{{ $cell['link']['href'] }}" class="block font-mono text-xs text-brand-600 hover:text-brand-700">{{ $cell['link']['label'] }}</a>
                                        @else
                                            <span class="block font-mono text-xs text-slate-500">{{ $cell['link']['label'] }}</span>
                                        @endif
                                    @endif
                                    @if (! empty($cell['sub'])) <p class="text-xs text-slate-500">{{ $cell['sub'] }}</p> @endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <x-empty-state :colspan="count($columns)" :icon="$icon" :title="$data['empty']['title']" :description="$data['empty']['description']" />
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($rows->hasPages())
            <div class="border-t border-slate-100 px-5 py-4">{{ $rows->links() }}</div>
        @endif
    </div>

    @if (! empty($data['note']))
        <p class="mt-4 flex items-center gap-1.5 text-xs text-slate-500">
            <x-heroicon-o-information-circle class="size-4" /> {{ $data['note'] }}
        </p>
    @endif
</x-layouts.app>
