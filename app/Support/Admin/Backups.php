<?php

namespace App\Support\Admin;

use App\Models\User;
use App\Services\DatabaseBackup;
use App\Support\Activity;
use Illuminate\Support\Number;
use InvalidArgumentException;
use Throwable;

/** Backup Database: daftar, buat dan hapus; dipakai controller Blade dan API Next.js. */
class Backups
{
    public function __construct(private DatabaseBackup $backup) {}

    /** @return array<string, mixed> */
    public function viewData(): array
    {
        return [
            'backups' => $this->backup->all(),
            'keepDays' => config('backup.keep_days'),
            'time' => config('backup.time'),
            'offsite' => $this->backup->offsiteEnabled() ? ($this->backup->offsiteStatus() ?? ['ok' => null]) : null,
            'offsiteKeepDays' => config('backup.offsite.keep_days'),
        ];
    }

    /** @return array<string, mixed> */
    public function api(User $user): array
    {
        $data = $this->viewData();
        $offsite = $data['offsite'];

        return [
            'rows' => $data['backups']->map(fn (array $b) => [
                'name' => $b['name'],
                'created_at' => $b['created_at']->format('d/m/Y H:i'),
                'created_human' => $b['created_at']->diffForHumans(),
                'size' => Number::fileSize($b['size'], 1),
                'download_url' => route('admin.backups.download', $b['name']),
                'destroy_url' => '/api/admin/backups/'.rawurlencode($b['name']),
            ])->values()->all(),
            'keep_days' => (int) $data['keepDays'],
            'time' => $data['time'],
            'offsite' => $offsite === null ? null : [
                'ok' => $offsite['ok'],
                'name' => $offsite['name'] ?? null,
                'at' => isset($offsite['at']) ? $offsite['at']->translatedFormat('d M Y H:i') : null,
                'at_human' => isset($offsite['at']) ? $offsite['at']->diffForHumans() : null,
                'last_ok_at' => isset($offsite['last_ok_at']) && $offsite['last_ok_at'] ? $offsite['last_ok_at']->translatedFormat('d M Y H:i') : null,
                'error' => $offsite['error'] ?? null,
                'keep_days' => (int) $data['offsiteKeepDays'],
            ],
            'can' => ['create' => $user->can('backups.create'), 'delete' => $user->can('backups.delete')],
            'urls' => ['store' => '/api/admin/backups'],
        ];
    }

    /** @return array{0: string, 1: string} */
    public function store(): array
    {
        try {
            $name = $this->backup->create();
        } catch (Throwable $e) {
            report($e);

            return ['error', 'Backup gagal: '.$e->getMessage()];
        }

        Activity::record('created', 'backups', "Backup database {$name} dibuat");

        if ($this->backup->offsiteEnabled()) {
            try {
                $this->backup->upload($name);
            } catch (Throwable $e) {
                report($e);

                return ['error', "Backup {$name} dibuat di server, tapi gagal disalin ke offsite: ".$e->getMessage()];
            }

            return ['success', "Backup {$name} berhasil dibuat dan disalin ke offsite."];
        }

        return ['success', "Backup {$name} berhasil dibuat."];
    }

    /** @return array{0: string, 1: string} */
    public function destroy(string $name): array
    {
        $this->pathOr404($name);
        $this->backup->delete($name);
        Activity::record('deleted', 'backups', "Backup database {$name} dihapus");

        return ['success', "Backup {$name} dihapus."];
    }

    public function pathOr404(string $name): string
    {
        try {
            return $this->backup->path($name);
        } catch (InvalidArgumentException) {
            abort(404);
        }
    }
}
