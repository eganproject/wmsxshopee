"use client";

import { useState, useTransition } from "react";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import { ArrowDownTrayIcon, ArrowPathIcon, CircleStackIcon, CloudArrowUpIcon, ExclamationTriangleIcon, PlusIcon, TrashIcon, XCircleIcon } from "@heroicons/react/24/outline";
import type { BackupsPage, MasterResult } from "@/lib/types";
import { clientApi } from "@/lib/client-api";
import { Hint } from "@/components/ui/hint";
import { EmptyState } from "@/components/ui/empty-state";
import { ConfirmDialog, type ConfirmOptions } from "@/components/ui/confirm-dialog";
import { useToast } from "@/components/ui/toast";
import { SettingsPageHead } from "./settings-shared";

/** Backup Database (padanan admin/backups/index.blade.php); unduhan tetap lewat route web Laravel. */
export function BackupsView({ data }: { data: BackupsPage }) {
  const router = useRouter();
  const toast = useToast();
  const [busy, setBusy] = useState<string | null>(null);
  const [confirm, setConfirm] = useState<{ options: ConfirmOptions; run: () => Promise<void> } | null>(null);
  const [, startTransition] = useTransition();

  const act = async (key: string, url: string, method: "POST" | "DELETE") => {
    setBusy(key);
    try {
      const result = await clientApi<MasterResult>(url, { method });
      toast.push(result.type, result.message);
      startTransition(() => router.refresh());
    } catch (e) {
      toast.push("error", e instanceof Error ? e.message : "Aksi gagal.");
    } finally {
      setBusy(null);
    }
  };

  const offsite = data.offsite;

  return (
    <>
      <SettingsPageHead title="Backup Database" description={`Salinan seluruh data Optima. Dibuat otomatis tiap hari pukul ${data.time} dan disimpan ${data.keep_days} hari.`} icon={CircleStackIcon}>
        {data.can.create && (
          <button type="button" className="btn-primary" disabled={busy !== null} onClick={() => act("store", data.urls.store, "POST")} data-testid="create-backup">
            {busy === "store" ? <ArrowPathIcon className="size-5 animate-spin" /> : <PlusIcon className="size-5" />}
            {busy === "store" ? "Membuat backup..." : "Backup sekarang"}
          </button>
        )}
      </SettingsPageHead>

      {offsite === null ? (
        <div className="mb-4 flex gap-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="alert">
          <ExclamationTriangleIcon className="mt-0.5 size-5 shrink-0" />
          <div>
            <p className="font-medium">Backup hanya tersimpan di server ini</p>
            <p className="mt-0.5 text-xs">
              Bila server rusak, backup ikut hilang. Atur salinan offsite dengan mengisi <code className="rounded bg-white/70 px-1 font-mono">BACKUP_OFFSITE_DISK=offsite</code> dan{" "}
              <code className="rounded bg-white/70 px-1 font-mono">BACKUP_S3_*</code> di .env (Cloudflare R2, Backblaze B2 atau S3), atau unduh backup secara berkala.
            </p>
          </div>
        </div>
      ) : offsite.ok === false ? (
        <div className="mb-4 flex gap-3 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">
          <XCircleIcon className="mt-0.5 size-5 shrink-0" />
          <div>
            <p className="font-medium">Salinan offsite gagal {offsite.at_human}</p>
            <p className="mt-0.5 text-xs break-words">
              {offsite.error}
              {offsite.last_ok_at ? ` · Terakhir berhasil ${offsite.last_ok_at}` : ""}
            </p>
          </div>
        </div>
      ) : (
        <div className="mb-4 flex gap-3 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
          <CloudArrowUpIcon className="mt-0.5 size-5 shrink-0" />
          <div>
            <p className="font-medium">Salinan offsite aktif</p>
            <p className="mt-0.5 text-xs">
              {offsite.ok ? `Terakhir disalin ${offsite.at} (${offsite.name}).` : "Belum ada backup yang disalin; akan disalin pada backup berikutnya."} Disimpan {offsite.keep_days} hari di offsite.
            </p>
          </div>
        </div>
      )}

      <div className="card">
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className="h-8 px-4 py-0 font-normal">
                  <span className="whitespace-nowrap">
                    File <Hint text="Nama file backup (.sql.gz) berisi salinan seluruh database. Unduh dan simpan di tempat lain (misalnya Google Drive) supaya aman bila server rusak." />
                  </span>
                </th>
                <th className="h-8 px-4 py-0 font-normal">Dibuat</th>
                <th className="h-8 px-4 py-0 text-right font-normal">Ukuran</th>
                <th className="h-8 w-24 px-4 py-0"></th>
              </tr>
            </thead>
            <tbody>
              {data.rows.length === 0 ? (
                <EmptyState colSpan={4} icon={CircleStackIcon} title="Belum ada backup" description="Backup pertama akan dibuat otomatis malam ini, atau klik Backup sekarang." />
              ) : (
                data.rows.map((b) => (
                  <tr key={b.name} className="border-t border-slate-100 hover:bg-slate-50/60" data-testid="backup-row">
                    <td className="px-4 py-2.5 font-mono text-[13px] text-slate-900">{b.name}</td>
                    <td className="px-4 py-2.5 whitespace-nowrap text-slate-700">
                      {b.created_at}
                      <p className="text-xs text-slate-400">{b.created_human}</p>
                    </td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap text-slate-600 tabular-nums">{b.size}</td>
                    <td className="px-4 py-2.5">
                      <div className="flex justify-end gap-1">
                        <a href={b.download_url} className="btn-icon" title="Unduh">
                          <ArrowDownTrayIcon className="size-5" />
                        </a>
                        {data.can.delete && (
                          <button
                            type="button"
                            className={clsx("btn-icon hover:bg-rose-50 hover:text-rose-600")}
                            title="Hapus"
                            disabled={busy !== null}
                            data-testid="delete-backup"
                            onClick={() =>
                              setConfirm({
                                options: {
                                  title: "Hapus backup?",
                                  message: `File ${b.name} akan dihapus permanen dan tidak bisa dipakai untuk memulihkan data.`,
                                  confirmText: "Hapus",
                                  variant: "danger",
                                },
                                run: () => act(`delete-${b.name}`, b.destroy_url, "DELETE"),
                              })
                            }
                          >
                            <TrashIcon className="size-5" />
                          </button>
                        )}
                      </div>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>

      <div className="mt-4 rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">
        <p className="font-medium text-slate-800">Cara memulihkan</p>
        <p className="mt-1">
          Unduh file backup, ekstrak (.gz), lalu buka di HeidiSQL (Laragon › Database) dan pilih <span className="font-medium">File › Run SQL file</span> pada database Optima. Semua tabel akan diganti
          dengan isi backup.
        </p>
        <p className="mt-2">
          Backup otomatis butuh scheduler berjalan: biarkan <code className="rounded bg-white px-1 font-mono text-[12px]">php artisan schedule:work</code> terbuka, atau jadwalkan{" "}
          <code className="rounded bg-white px-1 font-mono text-[12px]">php artisan schedule:run</code> tiap menit di Task Scheduler Windows.
        </p>
      </div>

      <ConfirmDialog
        options={confirm?.options ?? null}
        busy={busy !== null}
        onCancel={() => setConfirm(null)}
        onConfirm={async () => {
          const run = confirm?.run;
          setConfirm(null);
          await run?.();
        }}
      />
    </>
  );
}
