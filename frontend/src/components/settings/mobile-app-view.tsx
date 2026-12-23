"use client";

import { useState } from "react";
import clsx from "clsx";
import { ArrowDownTrayIcon, ArrowUpTrayIcon, DevicePhoneMobileIcon, KeyIcon, PencilSquareIcon } from "@heroicons/react/24/outline";
import type { MobileAppPage, ReleaseForm } from "@/lib/types";
import { AppLink } from "@/components/ui/app-link";
import { EmptyState } from "@/components/ui/empty-state";
import { DeleteButton } from "@/components/master/list-tools";
import { ActiveToggle, Field, FormSection, GroupErrors, Input, ResourceForm, Textarea } from "@/components/forms/resource-form";
import { SettingsPageHead } from "./settings-shared";

const STEPS = (host: string) => [
  <>
    Buka halaman ini di HP, atau scan QR di samping, lalu tekan <b>Download APK</b>.
  </>,
  <>
    Buka file <span className="font-mono">optima-gudang.apk</span>. Jika muncul peringatan, izinkan <b>Instal aplikasi tidak dikenal</b> untuk browser/File Manager.
  </>,
  <>
    Buka aplikasi, pilih server <b>{host}</b>, lalu login dengan akun Optima yang sama.
  </>,
  <>Izinkan kamera (scan &amp; foto) dan Bluetooth (printer) saat diminta.</>,
];

/** Halaman Aplikasi Android (padanan mobile-app/page.blade.php): unduh APK, QR, cara pasang, daftar versi. */
export function MobileAppView({ data }: { data: MobileAppPage }) {
  return (
    <>
      <SettingsPageHead
        title="Aplikasi Android"
        description="Optima Gudang untuk HP: QC kemas, serah terima kurir, penerimaan, stock opname, retur dan cetak label Bluetooth."
        icon={DevicePhoneMobileIcon}
      >
        {data.urls.create && (
          <AppLink href={data.urls.create} className="btn-primary" data-testid="create-release">
            <ArrowUpTrayIcon className="size-5" /> Upload Versi Baru
          </AppLink>
        )}
      </SettingsPageHead>

      <div className="grid gap-5 lg:grid-cols-[1fr_320px]">
        <div className="card p-6">
          <div className="flex items-start gap-4">
            <span className="flex size-14 shrink-0 items-center justify-center rounded-2xl bg-slate-900 text-white">
              <DevicePhoneMobileIcon className="size-7" />
            </span>
            <div className="min-w-0">
              <h2 className="text-lg font-semibold text-slate-900">Optima Gudang</h2>
              <p className="text-sm text-slate-500" data-testid="app-version">
                Versi {data.app.version_name} (build {data.app.version_code}) · Android 8.0 ke atas
              </p>
            </div>
          </div>
          <div className="mt-5 flex flex-wrap gap-2">
            <a href={data.app.url} className="btn-primary" rel="nofollow">
              <ArrowDownTrayIcon className="size-5" /> Download APK
            </a>
          </div>
          {data.app.changelog && (
            <div className="mt-5 rounded-xl border border-slate-200 p-4">
              <p className="text-sm font-semibold text-slate-900">Yang baru di versi {data.app.version_name}</p>
              <p className="mt-1 text-sm whitespace-pre-line text-slate-600">{data.app.changelog}</p>
            </div>
          )}
          <h3 className="mt-8 text-sm font-semibold text-slate-900">Cara pasang</h3>
          <ol className="mt-3 space-y-3 text-sm text-slate-600">
            {STEPS(data.host).map((step, i) => (
              <li key={i} className="flex gap-3">
                <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-semibold text-slate-700">{i + 1}</span>
                <span>{step}</span>
              </li>
            ))}
          </ol>
          <div className="mt-6 rounded-xl bg-slate-50 p-4 text-sm text-slate-600">
            <b className="text-slate-800">Menu ikut hak akses.</b> Aplikasi hanya bisa dipakai akun yang role-nya punya hak <b>Aplikasi Android</b>. Menu di dalamnya (QC, serah terima, penerimaan,
            opname, retur, cetak label) tampil sesuai hak role masing-masing. Atur di Pengaturan → Role &amp; Permission.
          </div>
        </div>

        <div className="card flex flex-col items-center p-6 text-center">
          {/* SVG QR dibuat server (App\Support\Barcode) dari URL unduhan; bukan masukan pengguna. */}
          {data.qr && <div className="rounded-xl bg-white p-3 [&_svg]:size-56" dangerouslySetInnerHTML={{ __html: data.qr }} data-testid="qr" />}
          <p className="mt-3 text-sm text-slate-500">Scan dengan kamera HP untuk download langsung.</p>
          <p className="mt-1 text-xs text-slate-400">Update berikutnya ditawarkan otomatis di dalam aplikasi dan bisa dipasang langsung dari sana.</p>
        </div>
      </div>

      {data.can.releases && (
        <div className="card mt-5">
          <div className="border-b border-slate-100 px-5 py-3">
            <h2 className="text-base font-semibold text-slate-900">Versi Aplikasi</h2>
            <p className="mt-0.5 text-sm text-slate-500">Versi dengan nomor build tertinggi ditawarkan ke HP. Versi wajib memblokir aplikasi lama sampai update dipasang.</p>
          </div>
          <div className="overflow-x-auto">
            <table className="min-w-full text-sm">
              <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
                <tr>
                  <th className="h-8 px-4 py-0 font-normal">Versi</th>
                  <th className="h-8 px-4 py-0 font-normal">Catatan</th>
                  <th className="h-8 px-4 py-0 text-right font-normal">Ukuran</th>
                  <th className="h-8 px-4 py-0 font-normal">Diterbitkan</th>
                  <th className="h-8 w-24 px-4 py-0"></th>
                </tr>
              </thead>
              <tbody>
                {data.releases.map((release) => (
                  <tr key={release.id} className="border-t border-slate-100 align-top hover:bg-slate-50/60" data-testid="release-row">
                    <td className="px-4 py-2.5 whitespace-nowrap">
                      <span className="font-medium text-slate-900">{release.version_name}</span> <span className="text-xs text-slate-400">build {release.version_code}</span>
                      <div className="mt-1 flex gap-1">
                        {release.is_latest && <span className="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">Terbaru</span>}
                        {release.is_mandatory && <span className="rounded-full bg-rose-50 px-2 py-0.5 text-xs font-medium text-rose-700">Wajib</span>}
                      </div>
                    </td>
                    <td className="max-w-md px-4 py-2.5 text-slate-600">
                      <p className="line-clamp-3 whitespace-pre-line">{release.changelog || "-"}</p>
                    </td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap text-slate-600 tabular-nums">{release.size}</td>
                    <td className="px-4 py-2.5 whitespace-nowrap text-slate-700">
                      {release.created_at}
                      <p className="text-xs text-slate-400">
                        {release.creator ?? "-"} · {release.source}
                      </p>
                    </td>
                    <td className="px-4 py-2.5">
                      <div className="flex justify-end gap-1">
                        <a href={release.download_url} className="btn-icon" title="Unduh">
                          <ArrowDownTrayIcon className="size-5" />
                        </a>
                        <AppLink href={release.edit_url} className="btn-icon" title="Ubah">
                          <PencilSquareIcon className="size-5" />
                        </AppLink>
                        <DeleteButton
                          url={`/api/admin/mobile-app/releases/${release.id}`}
                          title={`Hapus versi ${release.version_name}?`}
                          message="File APK dihapus dari server. HP yang belum memasangnya akan ditawari versi sebelumnya."
                        />
                      </div>
                    </td>
                  </tr>
                ))}
                {data.releases.length === 0 && (
                  <EmptyState
                    colSpan={5}
                    icon={DevicePhoneMobileIcon}
                    title="Belum ada versi yang diunggah"
                    description="Saat ini tombol download memakai APK dari GitHub Release. Upload versi supaya HP bisa update dari dalam aplikasi."
                  />
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}
    </>
  );
}

/** Form upload versi baru / ubah catatan versi (padanan mobile-app/releases/{create,edit}.blade.php). */
export function ReleaseFormView({ data }: { data: ReleaseForm }) {
  const isNew = data.record.id === null;
  const [source, setSource] = useState<"github" | "upload">("github");
  const [name, setName] = useState(data.record.version_name ?? "");

  return (
    <ResourceForm action={data.urls.submit} method={isNew ? "POST" : "PUT"} back={data.urls.back} submitLabel={isNew ? "Terbitkan Versi" : "Simpan"} title={isNew ? "Terbitkan versi" : "Simpan versi"}>
      <div className="space-y-6">
        {isNew ? (
          <>
            <FormSection
              title="Versi"
              description={
                <>
                  {data.latest ? `Versi terakhir: ${data.latest.version_name} (build ${data.latest.version_code}).` : "Belum ada versi yang diunggah."} Isi sama persis dengan{" "}
                  <span className="font-mono text-xs">android/version.properties</span> saat APK dibuat.
                </>
              }
            >
              <Input
                name="version_name"
                label="Nama Versi"
                tip="Versi yang tampil ke pengguna, cth. 1.2.0 (versionName)."
                placeholder="cth. 1.2.0"
                required
                inputProps={{ value: name, onChange: (e) => setName(e.target.value) }}
              />
              <Input
                name="version_code"
                type="number"
                label="Nomor Build"
                tip="Angka versionCode di APK. Harus lebih besar dari versi sebelumnya, karena HP memakai angka ini untuk tahu ada update."
                defaultValue={data.record.version_code}
                required
                inputProps={{ min: 1 }}
              />
              <Textarea
                name="changelog"
                label="Catatan Perubahan"
                tip="Ditampilkan di HP saat update ditawarkan. Tulis singkat, satu perubahan per baris."
                defaultValue={data.record.changelog}
                rows={4}
                className="sm:col-span-2"
              />
            </FormSection>

            <div className="card">
              <div className="border-b border-slate-100 px-5 py-3">
                <h2 className="text-base font-semibold text-slate-900">File APK</h2>
              </div>
              <div className="space-y-4 p-5">
                {(["github", "upload"] as const).map((option) => (
                  <label
                    key={option}
                    className={clsx("flex cursor-pointer gap-3 rounded-lg border p-3", source === option ? "border-slate-900 bg-slate-50" : "border-slate-200")}
                    data-testid={`source-${option}`}
                  >
                    <input type="radio" name="source" value={option} checked={source === option} onChange={() => setSource(option)} className="mt-1" />
                    {option === "github" ? (
                      <span>
                        <span className="block font-medium text-slate-900">Ambil dari GitHub Release</span>
                        <span className="block text-sm text-slate-500">
                          Server mengunduh APK yang dibuat otomatis oleh GitHub Actions setelah perubahan Android di-merge ke main. Tidak terkena batas ukuran upload.
                        </span>
                        <span className="mt-1 block font-mono text-xs break-all text-slate-400">{data.github_template.replace("{version}", name || "{versi}")}</span>
                      </span>
                    ) : (
                      <span>
                        <span className="block font-medium text-slate-900">Upload file APK</span>
                        <span className="block text-sm text-slate-500">Pilih file .apk dari komputer.{data.max_upload_mb ? ` Batas upload server saat ini ${data.max_upload_mb} MB.` : ""}</span>
                      </span>
                    )}
                  </label>
                ))}
                <GroupErrors prefix="source" />
                <div className={clsx(source !== "upload" && "hidden")}>
                  <Field name="apk" label="File APK" required>
                    {({ id, invalid }) => (
                      <input
                        id={id}
                        name="apk"
                        type="file"
                        accept=".apk,application/vnd.android.package-archive"
                        disabled={source !== "upload"}
                        className={clsx("form-input file:mr-3 file:border-0 file:bg-transparent file:text-sm file:font-medium", invalid && "form-input-error")}
                      />
                    )}
                  </Field>
                </div>
              </div>
            </div>
          </>
        ) : (
          <div className="card p-5">
            <Textarea name="changelog" label="Catatan Perubahan" tip="Ditampilkan di HP saat update ditawarkan." defaultValue={data.record.changelog} rows={5} />
          </div>
        )}

        <ActiveToggle
          name="is_mandatory"
          checked={data.record.is_mandatory}
          title="Wajib update"
          description="Aplikasi versi lama tidak bisa dipakai sampai update ini dipasang. Pakai untuk perbaikan penting saja."
        />

        {isNew && (
          <div className="flex gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            <KeyIcon className="mt-0.5 size-5 shrink-0" />
            <p>APK harus ditandatangani kunci (keystore) yang sama dengan versi sebelumnya. Kalau berbeda, Android menolak memasang update dan aplikasi harus di-uninstall dulu.</p>
          </div>
        )}
      </div>
    </ResourceForm>
  );
}
