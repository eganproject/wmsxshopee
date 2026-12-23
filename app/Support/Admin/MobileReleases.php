<?php

namespace App\Support\Admin;

use App\Models\MobileAppRelease;
use App\Support\Barcode;
use App\Support\Frontend;
use App\Support\MobileApp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;
use ZipArchive;

/**
 * Halaman Aplikasi Android & kelola versi APK (upload / ambil dari GitHub Release,
 * catatan perubahan, tanda wajib update); dipakai halaman Blade dan API Next.js.
 */
class MobileReleases
{
    public function __construct(private Request $request) {}

    /** @return array<string, mixed> */
    public function pageViewData(): array
    {
        // Link di halaman & QR berlaku 7 hari, cukup untuk dibagikan ke HP tim gudang.
        $app = MobileApp::version($this->request, 7);

        return [
            'app' => $app,
            'qr' => Barcode::qr($app['url']),
            'releases' => $this->request->user()->can('mobile.releases')
                ? MobileAppRelease::with('creator')->orderByDesc('version_code')->get()
                : collect(),
        ];
    }

    /** @return array<string, mixed> */
    public function pageApi(): array
    {
        $data = $this->pageViewData();
        $canManage = $this->request->user()->can('mobile.releases');

        return [
            'app' => [
                'version_name' => $data['app']['versionName'],
                'version_code' => $data['app']['versionCode'],
                'url' => $data['app']['url'],
                'changelog' => $data['app']['changelog'],
            ],
            'qr' => $data['qr'],
            'host' => $this->request->getHost(),
            'can' => ['releases' => $canManage],
            'releases' => $data['releases']->values()->map(fn (MobileAppRelease $release, int $i) => [
                'id' => $release->id,
                'version_name' => $release->version_name,
                'version_code' => $release->version_code,
                'changelog' => $release->changelog,
                'is_mandatory' => (bool) $release->is_mandatory,
                'is_latest' => $i === 0,
                'size' => Number::fileSize($release->file_size, 1),
                'created_at' => $release->created_at->format('d/m/Y H:i'),
                'creator' => $release->creator?->name,
                'source' => $release->source === 'github' ? 'GitHub' : 'Upload',
                'download_url' => MobileApp::downloadUrl($release),
                'edit_url' => Frontend::url('mobile.releases.edit', $release),
            ])->all(),
            'urls' => ['create' => $canManage ? Frontend::url('mobile.releases.create') : null],
        ];
    }

    /** Usulan versi berikutnya untuk form upload. */
    public function proposed(): MobileAppRelease
    {
        $props = MobileApp::properties();
        $latest = MobileAppRelease::latestRelease();
        $code = (int) ($props['versionCode'] ?? 1);

        // Usulan: versi di kode (android/version.properties) bila lebih baru dari yang sudah diunggah.
        return new MobileAppRelease([
            'version_code' => $latest && $latest->version_code >= $code ? $latest->version_code + 1 : $code,
            'version_name' => $latest && $latest->version_code >= $code ? '' : ($props['versionName'] ?? ''),
        ]);
    }

    /** @return array<string, mixed> */
    public function createViewData(): array
    {
        return [
            'release' => $this->proposed(),
            'latest' => MobileAppRelease::latestRelease(),
            'githubTemplate' => (string) config('mobile.apk_url'),
            'maxUploadMb' => $this->maxUploadMb(),
        ];
    }

    /** @return array<string, mixed> */
    public function formApi(?MobileAppRelease $release = null): array
    {
        $latest = MobileAppRelease::latestRelease();
        $record = $release ?? $this->proposed();

        return [
            'record' => [
                'id' => $release?->id,
                'version_name' => $record->version_name,
                'version_code' => $record->version_code,
                'changelog' => $record->changelog,
                'is_mandatory' => (bool) $record->is_mandatory,
                'size' => $release ? Number::fileSize($release->file_size, 1) : null,
            ],
            'latest' => $latest ? ['version_name' => $latest->version_name, 'version_code' => $latest->version_code] : null,
            'github_template' => (string) config('mobile.apk_url'),
            'max_upload_mb' => $this->maxUploadMb(),
            'urls' => [
                'back' => Frontend::url('mobile.app'),
                'submit' => $release ? "/api/admin/mobile-app/releases/{$release->id}" : '/api/admin/mobile-app/releases',
            ],
        ];
    }

    /** @return array{0: string, 1: string, 2: string} */
    public function store(): array
    {
        $request = $this->request;
        $latestCode = (int) MobileAppRelease::max('version_code');

        $data = $request->validate([
            'source' => ['required', Rule::in(['github', 'upload'])],
            'version_code' => ['required', 'integer', 'min:1', 'max:2100000000', 'gt:'.$latestCode, Rule::unique('mobile_app_releases', 'version_code')],
            'version_name' => ['required', 'string', 'max:30', 'regex:/^[0-9A-Za-z][0-9A-Za-z.\-_]*$/'],
            'changelog' => ['nullable', 'string', 'max:3000'],
            'is_mandatory' => ['boolean'],
            'apk' => ['exclude_unless:source,upload', 'required', 'file', 'extensions:apk', 'max:204800'],
        ], [
            'version_code.gt' => "Nomor build harus lebih besar dari versi terakhir ({$latestCode}). HP hanya mau memasang update dengan nomor build yang lebih tinggi.",
            'version_name.regex' => 'Nama versi hanya boleh angka, huruf, titik atau strip, cth. 1.2.0.',
            'apk.extensions' => 'File harus berformat .apk.',
            'apk.max' => 'Ukuran APK maksimal 200 MB.',
        ], [
            'version_code' => 'nomor build',
            'version_name' => 'nama versi',
            'apk' => 'file APK',
        ]);

        $disk = Storage::disk(MobileAppRelease::DISK);
        $path = "mobile-releases/optima-gudang-{$data['version_code']}.apk";
        $disk->makeDirectory('mobile-releases');
        $target = $disk->path($path);

        if ($data['source'] === 'upload') {
            $request->file('apk')->move(dirname($target), basename($target));
        } else {
            $this->fetchFromGithub($data['version_name'], $target);
        }

        if (! $this->looksLikeApk($target)) {
            @unlink($target);

            throw ValidationException::withMessages([$data['source'] === 'upload' ? 'apk' : 'source' => 'File ini bukan APK Android yang valid.']);
        }

        $release = MobileAppRelease::create([
            'version_code' => $data['version_code'],
            'version_name' => $data['version_name'],
            'changelog' => $data['changelog'] ?? null,
            'is_mandatory' => $request->boolean('is_mandatory'),
            'file_path' => $path,
            'file_size' => filesize($target),
            'sha256' => hash_file('sha256', $target),
            'source' => $data['source'],
            'created_by' => $request->user()->id,
        ]);

        return ['success', "Versi {$release->version_name} diterbitkan. Aplikasi di HP akan menawarkan update saat dibuka.", Frontend::url('mobile.app')];
    }

    /**
     * Hanya catatan & tanda wajib yang bisa diubah; file & nomor build tetap.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    public function update(MobileAppRelease $release): array
    {
        $data = $this->request->validate([
            'changelog' => ['nullable', 'string', 'max:3000'],
            'is_mandatory' => ['boolean'],
        ]);

        $release->update([
            'changelog' => $data['changelog'] ?? null,
            'is_mandatory' => $this->request->boolean('is_mandatory'),
        ]);

        return ['success', "Versi {$release->version_name} diperbarui.", Frontend::url('mobile.app')];
    }

    /** @return array{0: string, 1: string, 2: string} */
    public function destroy(MobileAppRelease $release): array
    {
        Storage::disk(MobileAppRelease::DISK)->delete($release->file_path);
        $release->delete();

        return ['success', "Versi {$release->version_name} dihapus. HP akan ditawari versi sebelumnya bila belum terpasang.", Frontend::url('mobile.app')];
    }

    /** Unduh optima-gudang.apk dari GitHub Release android-v{versi} (dibuat otomatis workflow Android). */
    private function fetchFromGithub(string $versionName, string $target): void
    {
        $url = MobileApp::githubUrl($versionName);

        try {
            $response = Http::timeout(600)->withOptions(['sink' => $target])->get($url);
        } catch (Throwable $e) {
            @unlink($target);

            throw ValidationException::withMessages(['source' => 'Gagal mengambil APK dari GitHub: '.$e->getMessage()]);
        }

        if (! $response->successful()) {
            @unlink($target);

            throw ValidationException::withMessages(['source' => "APK versi {$versionName} belum ada di GitHub Release (HTTP {$response->status()}). Pastikan perubahan Android sudah di-merge ke main dan build Actions selesai, atau upload file APK."]);
        }
    }

    /** APK = file zip yang berisi AndroidManifest.xml. */
    private function looksLikeApk(string $path): bool
    {
        if (! is_file($path) || filesize($path) < 100) {
            return false;
        }

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }
        $ok = $zip->locateName('AndroidManifest.xml') !== false;
        $zip->close();

        return $ok;
    }

    /** Batas upload PHP (upload_max_filesize / post_max_size), untuk petunjuk di form. */
    public function maxUploadMb(): int
    {
        $toMb = function (string $value): int {
            $value = trim($value);
            $number = (int) $value;

            return match (strtolower(substr($value, -1))) {
                'g' => $number * 1024,
                'k' => (int) ceil($number / 1024),
                'm' => $number,
                default => (int) ceil($number / 1048576),
            };
        };

        $limits = array_filter([$toMb((string) ini_get('upload_max_filesize')), $toMb((string) ini_get('post_max_size'))]);

        return $limits ? min($limits) : 0;
    }
}
