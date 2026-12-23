<?php

namespace App\Support\Admin;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Log Aktivitas: filter & daftar untuk halaman Blade (viewData) dan API Next.js (api). */
class ActivityLogs
{
    public const PER_PAGE = 25;

    public function __construct(private Request $request) {}

    public function logs(): LengthAwarePaginator
    {
        $request = $this->request;
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return ActivityLog::query()
            ->with('user:id,name,username')
            ->when($request->filled('user'), fn ($query) => $query->where('user_id', $request->integer('user')))
            ->when($request->filled('module'), fn ($query) => $query->where('module', $request->input('module')))
            ->when($request->filled('event'), fn ($query) => $query->where('event', $request->input('event')))
            ->when($request->filled('from'), fn ($query) => $query->where('created_at', '>=', Carbon::parse($request->input('from'))->startOfDay()))
            ->when($request->filled('to'), fn ($query) => $query->where('created_at', '<=', Carbon::parse($request->input('to'))->endOfDay()))
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search')->trim()->toString();
                $query->where(fn ($q) => $q
                    ->where('description', 'like', "%{$search}%")
                    ->orWhere('subject_label', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%"));
            })
            ->latest('created_at')
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /** @return array<string, mixed> */
    public function viewData(): array
    {
        return [
            'logs' => $this->logs(),
            'users' => User::orderBy('name')->get(['id', 'name', 'username']),
            'modules' => ActivityLog::modules(),
            'events' => ActivityLog::EVENTS,
        ];
    }

    /** @return array<string, mixed> */
    public function api(): array
    {
        $logs = $this->logs();

        return [
            'rows' => collect($logs->items())->map(fn (ActivityLog $log) => [
                'id' => $log->id,
                'date' => $log->created_at->format('d/m/Y'),
                'time' => $log->created_at->format('H:i:s'),
                'user' => $log->user?->name ?? $log->user_name ?? 'Sistem',
                'username' => $log->user?->username,
                'module' => $log->moduleLabel(),
                'event' => $log->event,
                'event_label' => $log->eventLabel(),
                'description' => $log->description,
                'url' => $log->subjectUrl(),
                'ip' => $log->ip_address,
                'user_agent' => $log->user_agent,
                'changes' => $log->hasDiff() ? $log->diffRows() : [],
            ])->values()->all(),
            'pagination' => $logs,
            'users' => User::orderBy('name')->get(['id', 'name'])->map(fn ($u) => ['value' => (string) $u->id, 'label' => $u->name])->values()->all(),
            'modules' => collect(ActivityLog::modules())->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values()->all(),
            'events' => collect(ActivityLog::EVENTS)->map(fn ($meta, $key) => ['value' => $key, 'label' => $meta['label']])->values()->all(),
            'filtered' => $this->request->hasAny(['search', 'user', 'module', 'event', 'from', 'to']),
        ];
    }
}
