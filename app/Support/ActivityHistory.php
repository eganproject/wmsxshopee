<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Riwayat perubahan satu data untuk halaman detail Next.js (padanan x-activity.history). */
class ActivityHistory
{
    public const LIMIT = 30;

    /**
     * @return array{more_url: ?string, logs: list<array<string, mixed>>}
     */
    public static function for(Model $subject, User $user, int $limit = self::LIMIT): array
    {
        $logs = $subject->exists ? $subject->activityLogs()->with('user:id,name')->limit($limit + 1)->get() : collect();
        $more = $logs->count() > $limit;

        return [
            'more_url' => $more && $user->can('activity.view') ? Frontend::url('admin.activity.index', ['search' => Activity::label($subject)]) : null,
            'logs' => $logs->take($limit)->map(fn ($log) => [
                'id' => $log->id,
                'event' => $log->event,
                'event_label' => $log->eventLabel(),
                'description' => $log->description,
                'user' => $log->user?->name ?? $log->user_name ?? 'Sistem',
                'at' => $log->created_at->format('d/m/Y H:i'),
                'at_full' => $log->created_at->format('d/m/Y H:i:s'),
                'changes' => $log->hasDiff() ? $log->diffRows() : [],
            ])->values()->all(),
        ];
    }
}
