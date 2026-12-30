"use client";

import { useRef, useState, useTransition } from "react";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import { CheckCircleIcon, EyeIcon, PaperAirplaneIcon, PrinterIcon, QrCodeIcon, SpeakerWaveIcon, SpeakerXMarkIcon } from "@heroicons/react/24/outline";
import type { HandoverList, HandoverOrderRow, HandoverScanResult } from "@/lib/types";
import { clientApi } from "@/lib/client-api";
import { beep, useAutoScan } from "@/lib/scan";
import { speak, VOICE_KEY } from "@/lib/speech";
import { useStored } from "@/lib/use-stored";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { AppLink } from "@/components/ui/app-link";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { ListFooter } from "@/components/master/list-tools";

export const HANDOVERS_PATH = "/serah-terima";
const th = "h-8 px-4 py-0 font-normal";

/** Halaman Serah Terima (padanan sales/handovers/index.blade.php): kolom scan, scan terakhir, siap diserahkan, manifest. */
export function HandoversView({ data }: { data: HandoverList }) {
  const router = useRouter();
  const inputRef = useRef<HTMLInputElement>(null);
  const [feedback, setFeedback] = useState<{ type: string; message: string } | null>(null);
  const [busy, setBusy] = useState(false);
  const [, startTransition] = useTransition();
  // Suara nama ekspedisi setelah scan berhasil ("Shopee", "J N T Instan"), bisa dimatikan; pilihan disimpan di browser.
  const [voice, setVoice] = useStored(VOICE_KEY, "on");
  const voiceOn = voice !== "off";

  const scan = async (code: string) => {
    if (busy) return;
    setBusy(true);
    if (inputRef.current) inputRef.current.value = "";
    try {
      const result = await clientApi<HandoverScanResult>("/api/sales/handovers/scan", { method: "POST", json: { code } });
      // Umpan balik di bawah kolom scan, bukan toast, supaya tidak menumpuk saat scan beruntun.
      setFeedback(result);
      beep(result.type === "success");
      if (result.type === "success") {
        if (voiceOn) speak(result.speech);
        startTransition(() => router.refresh());
      }
    } catch (e) {
      setFeedback({ type: "error", message: e instanceof Error ? e.message : "Gagal memproses scan." });
      beep(false);
    } finally {
      setBusy(false);
      inputRef.current?.focus();
    }
  };
  useAutoScan(inputRef, scan);

  return (
    <>
      <div className="mb-6 grid gap-6 lg:grid-cols-3">
        <div className="card lg:col-span-2">
          <div className="p-5">
            <div className="flex items-start justify-between gap-3">
              <label htmlFor="code" className="form-label">
                Scan Resi / No.{" "}
                <span className="whitespace-nowrap">
                  Pesanan <Hint text="Scan resi setiap paket saat diserahkan ke kurir. Pesanan langsung berstatus Dikirim, stok berkurang, dan paket masuk manifest kurir hari ini." />
                </span>
              </label>
              <button
                type="button"
                onClick={() => setVoice(voiceOn ? "off" : "on")}
                className={clsx("btn-secondary -mt-1 h-8 gap-1.5 px-2.5 text-xs", !voiceOn && "text-slate-400")}
                title={voiceOn ? "Suara nama ekspedisi menyala. Klik untuk mematikan." : "Suara nama ekspedisi mati. Klik untuk menyalakan."}
                aria-pressed={voiceOn}
                data-testid="voice-toggle"
              >
                {voiceOn ? <SpeakerWaveIcon className="size-4" /> : <SpeakerXMarkIcon className="size-4" />}
                {voiceOn ? "Suara nyala" : "Suara mati"}
              </button>
            </div>
            <div className="relative">
              <QrCodeIcon className="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-slate-400" />
              <input
                ref={inputRef}
                id="code"
                autoFocus
                autoComplete="off"
                maxLength={100}
                className="form-input h-12 pl-10 font-mono text-lg"
                placeholder="Scan resi paket, terkirim otomatis..."
                data-testid="scan-input"
              />
            </div>
            {feedback && (
              <div
                className={clsx("mt-3 rounded-lg px-4 py-3 text-base font-medium", feedback.type === "success" ? "bg-emerald-50 text-emerald-700" : "bg-rose-50 text-rose-700")}
                role="status"
                data-testid="scan-feedback"
              >
                {feedback.message}
              </div>
            )}
            <p className="mt-3 text-sm text-slate-500">
              Hari ini{" "}
              <span className="font-semibold text-slate-900" data-testid="today-count">
                {num(data.today_count)}
              </span>{" "}
              paket diserahkan.
            </p>
          </div>
          <div className="border-t border-slate-100">
            <div className="px-5 py-3">
              <h2 className="text-base font-semibold text-slate-900">Scan Terakhir</h2>
            </div>
            <OrderRows rows={data.recent} empty="Belum ada paket yang di-scan hari ini." />
          </div>
        </div>

        <div className="card self-start">
          <div className="border-b border-slate-100 px-5 py-3">
            <h2 className="text-base font-semibold text-slate-900">Siap Diserahkan</h2>
            <p className="mt-0.5 text-sm text-slate-500">Paket yang sudah lolos QC.</p>
          </div>
          <div className="divide-y divide-slate-100 text-sm">
            {data.ready.map((row) => (
              <div key={row.courier} className="flex justify-between px-5 py-2.5" data-testid="ready-row">
                <span className="text-slate-700">{row.courier}</span>
                <span className="font-semibold text-slate-900 tabular-nums">{num(row.count)}</span>
              </div>
            ))}
            {data.ready.length === 0 && <p className="px-5 py-4 text-slate-500">Belum ada paket yang siap.</p>}
          </div>
        </div>
      </div>

      <div className="card">
        <div className="border-b border-slate-100 px-5 py-3">
          <h2 className="text-base font-semibold text-slate-900">Manifest</h2>
          <p className="mt-0.5 text-sm text-slate-500">Dibuat otomatis per gudang &amp; kurir tiap hari. Cetak untuk ditandatangani kurir.</p>
        </div>
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className={th}>No.</th>
                <th className={th}>Tanggal</th>
                <th className={th}>Gudang</th>
                <th className={th}>Kurir</th>
                <th className={`${th} text-right`}>
                  <span className="whitespace-nowrap">
                    Paket <Hint text="Jumlah paket yang sudah di-scan ke manifest ini." />
                  </span>
                </th>
                <th className={th}>
                  <span className="whitespace-nowrap">
                    Status <Hint text="Hari ini: manifest masih terbuka dan bisa bertambah. Selesai: manifest hari sebelumnya yang sudah ditutup." />
                  </span>
                </th>
                <th className={`${th} text-right`}>Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {data.rows.map((h) => (
                <tr key={h.id} className="hover:bg-slate-50/60" data-testid="handover-row">
                  <td className="px-4 py-2.5 font-mono font-medium text-slate-900">
                    <AppLink href={h.url} className="hover:text-brand-600">
                      {h.number}
                    </AppLink>
                  </td>
                  <td className="px-4 py-2.5 whitespace-nowrap text-slate-600">{h.date}</td>
                  <td className="px-4 py-2.5 text-slate-600">{h.warehouse}</td>
                  <td className="px-4 py-2.5 text-slate-700">{h.courier}</td>
                  <td className="px-4 py-2.5 text-right text-slate-700 tabular-nums">{num(h.orders_count)}</td>
                  <td className="px-4 py-2.5">
                    <HandoverStatus open={h.is_open} />
                  </td>
                  <td className="px-4 py-2.5">
                    <div className="flex justify-end gap-1">
                      <a href={h.manifest_url} target="_blank" rel="noreferrer" className="btn-icon" title="Cetak manifest">
                        <PrinterIcon className="size-5" />
                      </a>
                      <AppLink href={h.url} className="btn-icon" title="Lihat">
                        <EyeIcon className="size-5" />
                      </AppLink>
                    </div>
                  </td>
                </tr>
              ))}
              {data.rows.length === 0 && <EmptyState colSpan={7} icon={PaperAirplaneIcon} title="Belum ada manifest" description="Manifest dibuat otomatis saat paket pertama di-scan." />}
            </tbody>
          </table>
        </div>
        {data.pagination.last_page > 1 && (
          <ListFooter>
            <Pagination
              {...data.pagination}
              current={data.pagination.current_page}
              last={data.pagination.last_page}
              href={(page) => `${HANDOVERS_PATH}${withQuery(data.query, { page: String(page) })}`}
            />
          </ListFooter>
        )}
      </div>
    </>
  );
}

export function HandoverStatus({ open }: { open: boolean }) {
  return open ? (
    <span className="inline-flex items-center gap-1 rounded-full bg-sky-50 px-2 py-0.5 text-xs font-medium text-sky-700">
      <QrCodeIcon className="size-3.5" /> Hari ini
    </span>
  ) : (
    <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">
      <CheckCircleIcon className="size-3.5" /> Selesai
    </span>
  );
}

/** Daftar paket (resi · pesanan · pembeli · kurir · jam), tautan ke pesanan bila boleh. */
export function OrderRows({ rows, empty }: { rows: HandoverOrderRow[]; empty: string }) {
  return (
    <div className="divide-y divide-slate-100 border-t border-slate-100 text-sm">
      {rows.map((order) => {
        const content = (
          <>
            <span>
              <span className="font-mono font-medium text-slate-900">{order.code}</span>
              <span className="block text-xs text-slate-500">
                {order.number} · {order.customer} · {order.courier ?? "—"}
              </span>
            </span>
            <span className="text-xs text-slate-500">{order.time}</span>
          </>
        );
        const className = clsx("flex items-center justify-between gap-3 px-5 py-2.5", order.url && "hover:bg-slate-50/60");

        return order.url ? (
          <AppLink key={order.id} href={order.url} className={className} data-testid="order-row">
            {content}
          </AppLink>
        ) : (
          <div key={order.id} className={className} data-testid="order-row">
            {content}
          </div>
        );
      })}
      {rows.length === 0 && <p className="px-5 py-4 text-slate-500">{empty}</p>}
    </div>
  );
}
