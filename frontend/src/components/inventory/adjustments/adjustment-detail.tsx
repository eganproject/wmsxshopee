"use client";

import { useState, useTransition } from "react";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import {
  ArrowLeftIcon,
  ArrowUturnLeftIcon,
  CheckCircleIcon,
  CheckIcon,
  ClockIcon,
  DocumentIcon,
  PaperAirplaneIcon,
  PencilSquareIcon,
  TrashIcon,
  XCircleIcon,
  XMarkIcon,
} from "@heroicons/react/24/outline";
import type { AdjustmentDetail, MasterResult } from "@/lib/types";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { AppLink } from "@/components/ui/app-link";
import { useToast } from "@/components/ui/toast";
import { ActivityHistory } from "@/components/order-detail/activity-history";
import { DocAction, DocStatusBadge, InfoCell } from "../doc-shared";

const th = "h-8 px-4 py-0 font-normal";
const signed = (v: number) => (v > 0 ? "+" : v < 0 ? "−" : "") + num(Math.abs(v));

const NOTICES = {
  draft: ["bg-slate-100 text-slate-700", DocumentIcon, "Draft: stok belum berubah. Ajukan supaya bisa disetujui."],
  pending: ["bg-amber-50 text-amber-700", ClockIcon, "Menunggu approval: stok belum berubah sampai penyesuaian ini disetujui."],
  approved: ["bg-emerald-50 text-emerald-700", CheckCircleIcon, "Disetujui: stok sudah disesuaikan dan dokumen terkunci."],
  rejected: ["bg-rose-50 text-rose-700", XCircleIcon, "Ditolak: stok tidak berubah dan dokumen terkunci."],
} as const;

export function AdjustmentDetailView({ data }: { data: AdjustmentDetail }) {
  const { adjustment: a, items, can } = data;
  const base = `/api/inventory/adjustments/${a.id}`;
  const router = useRouter();
  const toast = useToast();
  const [, startTransition] = useTransition();
  const [rejectOpen, setRejectOpen] = useState(false);
  const [reason, setReason] = useState("");
  const [reasonError, setReasonError] = useState("");
  const [busy, setBusy] = useState(false);
  const [cls, Icon, text] = NOTICES[a.status.key as keyof typeof NOTICES] ?? NOTICES.draft;

  const reject = async () => {
    setBusy(true);
    setReasonError("");
    try {
      const result = await clientApi<MasterResult>(`${base}/reject`, { method: "POST", json: { rejection_reason: reason } });
      toast.push(result.type, result.message);
      setRejectOpen(false);
      startTransition(() => router.refresh());
    } catch (err) {
      if (err instanceof ClientApiError && err.status === 422) setReasonError(Object.values(err.errors).flat()[0] ?? "Periksa isian.");
      else toast.push("error", err instanceof Error ? err.message : "Gagal memproses.");
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
          <h1 className="text-xl font-semibold text-slate-900" data-testid="adjustment-number">
            {a.number}
          </h1>
          <p className="mt-0.5 text-sm text-slate-500">{a.reason}</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <AppLink href={data.urls.list} className="btn-secondary">
            <ArrowLeftIcon className="size-5" /> Kembali
          </AppLink>
          {can.delete && (
            <DocAction
              url={base}
              method="DELETE"
              className="btn-secondary hover:text-rose-600"
              confirm={{ title: "Hapus draft?", message: `Draft ${a.number} akan dihapus permanen.`, confirmText: "Hapus" }}
              label={
                <>
                  <TrashIcon className="size-5" /> Hapus
                </>
              }
            />
          )}
          {can.edit && (
            <AppLink href={data.urls.edit} className="btn-secondary">
              <PencilSquareIcon className="size-5" /> Edit
            </AppLink>
          )}
          {can.submit && (
            <DocAction
              url={`${base}/submit`}
              className="btn-primary"
              label={
                <>
                  <PaperAirplaneIcon className="size-5" /> Ajukan
                </>
              }
            />
          )}
          {can.recall && (
            <DocAction
              url={`${base}/recall`}
              className="btn-secondary"
              title="Kembalikan ke draft supaya bisa diubah"
              label={
                <>
                  <ArrowUturnLeftIcon className="size-5" /> Tarik ke Draft
                </>
              }
            />
          )}
          {can.reject && (
            <button type="button" className="btn-secondary hover:text-rose-600" onClick={() => setRejectOpen(true)}>
              <XMarkIcon className="size-5" /> Tolak
            </button>
          )}
          {can.approve && (
            <DocAction
              url={`${base}/approve`}
              className="btn-primary"
              confirm={{
                title: "Setujui penyesuaian?",
                message: "Stok akan ditambah / dikurangi sesuai baris di bawah, dihitung dari saldo terbaru. Setelah ini dokumen tidak bisa diubah.",
                confirmText: "Setujui",
                variant: "primary",
              }}
              label={
                <>
                  <CheckIcon className="size-5" /> Setujui
                </>
              }
            />
          )}
        </div>
      </div>

      <p className={clsx("mb-6 flex items-center gap-2 rounded-lg px-4 py-3 text-sm", cls)} data-testid="status-notice">
        <Icon className="size-5 shrink-0" /> {text}
      </p>

      {rejectOpen && (
        <div className="card mb-6 p-5" data-testid="reject-card">
          <label htmlFor="rejection_reason" className="form-label">
            Alasan penolakan <span className="text-rose-500">*</span>
          </label>
          <textarea
            id="rejection_reason"
            rows={2}
            className={clsx("form-input", reasonError && "form-input-error")}
            value={reason}
            onChange={(e) => setReason(e.target.value)}
            placeholder="Contoh: hitung ulang dulu, selisih terlalu besar."
            autoFocus
          />
          {reasonError && <p className="mt-1 text-xs text-rose-600">{reasonError}</p>}
          <div className="mt-3 flex justify-end gap-2">
            <button type="button" className="btn-secondary" disabled={busy} onClick={() => setRejectOpen(false)}>
              Batal
            </button>
            <button type="button" className="btn-danger" disabled={busy} onClick={reject}>
              <XMarkIcon className="size-5" /> {busy ? "Memproses..." : "Tolak Penyesuaian"}
            </button>
          </div>
        </div>
      )}

      <div className="card mb-6 grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4">
        <InfoCell label="Status">
          <DocStatusBadge status={a.status} />
        </InfoCell>
        <InfoCell label="Tanggal">{a.date}</InfoCell>
        <InfoCell label="Gudang">
          {a.warehouse.code} · {a.warehouse.name}
        </InfoCell>
        <InfoCell label="Alasan">{a.reason}</InfoCell>
        <InfoCell label="Referensi">{a.reference ?? "—"}</InfoCell>
        <InfoCell
          label={
            <>
              Mutasi{" "}
              <span className="whitespace-nowrap">
                Stok <Hint text="Mutasi Penyesuaian yang tercatat di kartu stok saat dokumen disetujui." />
              </span>
            </>
          }
        >
          {a.movement ? (
            a.movement.url ? (
              <AppLink href={a.movement.url} className="font-mono text-brand-600 hover:underline">
                {a.movement.number}
              </AppLink>
            ) : (
              <span className="font-mono text-slate-700">{a.movement.number}</span>
            )
          ) : (
            <span className="font-normal text-slate-400">{a.is_open ? "Dibuat saat disetujui" : "Tidak ada"}</span>
          )}
        </InfoCell>
        <InfoCell label="Dibuat oleh" muted>
          {a.creator ?? "—"} · {a.created_at}
        </InfoCell>
        <InfoCell label="Diajukan oleh" muted>
          {a.submitted_at ? `${a.submitter ?? "—"} · ${a.submitted_at}` : <span className="text-slate-400">Belum diajukan</span>}
        </InfoCell>
        {a.approved_at && (
          <InfoCell label="Disetujui oleh" muted>
            {a.approver ?? "—"} · {a.approved_at}
          </InfoCell>
        )}
        {a.rejected_at && (
          <>
            <InfoCell label="Ditolak oleh" muted>
              {a.rejecter ?? "—"} · {a.rejected_at}
            </InfoCell>
            <InfoCell label="Alasan ditolak" className="sm:col-span-2 lg:col-span-3" muted>
              <span className="whitespace-pre-line text-rose-700">{a.rejection_reason}</span>
            </InfoCell>
          </>
        )}
        {a.notes && (
          <InfoCell label="Catatan" className="sm:col-span-2 lg:col-span-4" muted>
            <span className="whitespace-pre-line">{a.notes}</span>
          </InfoCell>
        )}
      </div>

      <div className="card mb-6">
        <div className="border-b border-slate-100 px-5 py-3">
          <h2 className="font-semibold text-slate-900">Barang</h2>
        </div>
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className={th}>#</th>
                <th className={th}>SKU</th>
                <th className={th}>Produk / Varian</th>
                <th className={th}>Lokasi</th>
                <th className={`${th} text-right`}>
                  <span className="whitespace-nowrap">
                    {a.is_open ? "Stok Saat Ini" : "Stok Sebelum"}{" "}
                    <Hint text={a.is_open ? "Saldo terbaru di lokasi ini. Penyesuaian dihitung dari saldo saat disetujui." : "Saldo lokasi tepat sebelum penyesuaian disetujui."} />
                  </span>
                </th>
                <th className={`${th} text-right`}>Penyesuaian</th>
                <th className={`${th} text-right`}>Menjadi</th>
                <th className={th}>Keterangan</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {items.map((item) => (
                <tr key={item.no} data-testid="item-row">
                  <td className="px-4 py-2.5 text-slate-400">{item.no}</td>
                  <td className="px-4 py-2.5 font-mono font-medium text-slate-900">{item.sku}</td>
                  <td className="cell-wrap px-4 py-2.5">
                    <p className="font-medium text-slate-900">{item.product}</p>
                    {item.name && <p className="text-xs text-slate-500">{item.name}</p>}
                  </td>
                  <td className="px-4 py-2.5 font-mono text-slate-700">{item.location ?? "Tanpa bin"}</td>
                  <td className="px-4 py-2.5 text-right tabular-nums text-slate-600">{item.before === null ? "—" : num(item.before)}</td>
                  <td className={clsx("px-4 py-2.5 text-right font-semibold tabular-nums", item.qty > 0 ? "text-emerald-600" : "text-rose-600")}>
                    {signed(item.qty)} <span className="text-xs font-normal text-slate-500">{item.unit}</span>
                  </td>
                  <td className={clsx("px-4 py-2.5 text-right font-medium tabular-nums", item.after !== null && item.after < 0 ? "text-rose-600" : "text-slate-900")}>
                    {item.after === null ? "—" : num(item.after)}
                    {a.is_open && item.after !== null && item.after < 0 && <Hint text="Saldo saat ini tidak cukup untuk dikurangi. Penyesuaian akan ditolak sistem sampai stoknya cukup." />}
                  </td>
                  <td className="cell-wrap px-4 py-2.5 text-slate-600">{item.notes ?? "—"}</td>
                </tr>
              ))}
            </tbody>
            <tfoot className="border-t border-slate-200 bg-slate-50 text-sm">
              <tr>
                <td colSpan={5} className="px-4 py-2 text-right text-slate-500">
                  Total
                </td>
                <td className="px-4 py-2 text-right font-semibold whitespace-nowrap tabular-nums">
                  <span className="text-emerald-600">{a.totals.plus ? signed(a.totals.plus) : "0"}</span> <span className="text-slate-300">/</span>{" "}
                  <span className="text-rose-600">{a.totals.minus ? signed(a.totals.minus) : "0"}</span>
                </td>
                <td colSpan={2} />
              </tr>
            </tfoot>
          </table>
        </div>
      </div>

      <ActivityHistory history={data.history} />
    </>
  );
}
