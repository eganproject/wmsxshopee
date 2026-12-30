"use client";

import { useCallback, useEffect, useRef, useState, useTransition } from "react";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import { ArrowLeftIcon, ArrowPathIcon, ArrowRightIcon, ArrowsRightLeftIcon, CheckIcon, EyeIcon, NoSymbolIcon, PauseCircleIcon, PlayIcon, QrCodeIcon } from "@heroicons/react/24/outline";
import type { OrderActionResult, QcLine, QcScan } from "@/lib/types";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { beep, useAutoScan } from "@/lib/scan";
import { useToast } from "@/components/ui/toast";
import { Hint } from "@/components/ui/hint";
import { HoldModal, SubstituteModal, type SubstitutePayload } from "./scan-modals";

type Scanned = Record<number, number>;

/** Pindah halaman penuh sambil membawa pesan hasil aksi (toast hilang saat navigasi penuh). */
function leave(url: string, message: string, type: string) {
  const target = new URL(url, window.location.href);
  target.searchParams.set("notice", message);
  target.searchParams.set("notice_type", type);
  window.location.href = target.toString();
}

function initialScanned(lines: QcLine[]): Scanned {
  const scanned: Scanned = {};
  for (const line of lines) scanned[line.variant_id] = line.exempt ? line.qty : 0;

  return scanned;
}

/**
 * Halaman QC per pesanan: scan barang satu per satu (SKU / barcode / alias / kode paket), progres,
 * tutup paket otomatis saat semua cocok, tahan / lepas tahan, ganti SKU. Logika sama dengan show.blade.php.
 */
export function ScanView({ data }: { data: QcScan }) {
  const router = useRouter();
  const toast = useToast();
  const { order, lines, bundles, hold } = data;
  const held = hold !== null;
  const [scanned, setScanned] = useState<Scanned>(() => initialScanned(lines));
  const [feedback, setFeedback] = useState<{
    ok: boolean;
    text: string;
  } | null>(null);
  const [busy, setBusy] = useState(false);
  const [holdOpen, setHoldOpen] = useState(false);
  const [subOpen, setSubOpen] = useState(false);
  const [, startTransition] = useTransition();
  const submitting = useRef(false);
  const codeRef = useRef<HTMLInputElement>(null);

  // Baris berubah (ganti SKU): bawa hasil scan yang masih ada, baris baru mulai dari nol.
  const [knownLines, setKnownLines] = useState(lines);
  if (knownLines !== lines) {
    setKnownLines(lines);
    setScanned((prev) => {
      const next: Scanned = {};
      for (const line of lines) next[line.variant_id] = line.exempt ? line.qty : Math.min(line.qty, prev[line.variant_id] ?? 0);

      return next;
    });
  }

  const total = lines.reduce((s, l) => s + l.qty, 0);
  const done = lines.reduce((s, l) => s + Math.min(scanned[l.variant_id] ?? 0, l.qty), 0);
  const complete = lines.length > 0 && lines.every((l) => (scanned[l.variant_id] ?? 0) === l.qty);

  const say = useCallback((ok: boolean, text: string) => {
    setFeedback({ ok, text });
    beep(ok);
  }, []);

  const finishQc = useCallback(
    async (payload: Scanned) => {
      if (submitting.current) return;
      submitting.current = true;
      setBusy(true);
      try {
        const result = await clientApi<OrderActionResult>(data.urls.complete, { method: "POST", json: { scanned: payload } });
        leave(result.redirect ?? order.queue_url, result.message, result.type);
      } catch (err) {
        submitting.current = false;
        setBusy(false);
        say(false, err instanceof Error ? err.message : "Gagal menutup paket.");
      }
    },
    [data.urls.complete, order.queue_url, say],
  );

  const reportMiss = (code: string) => {
    if (code.length < 3) return;
    clientApi(data.urls.scan_miss, {
      method: "POST",
      json: {
        code,
        context: "qc",
        sales_order_id: order.id,
        warehouse_id: order.warehouse_id,
      },
    }).catch(() => null);
  };

  const scan = (raw: string) => {
    const value = raw.trim();
    if (codeRef.current) codeRef.current.value = "";
    if (!value || held || busy) return;
    const key = value.toLowerCase();
    const byId = (id: number | string) => lines.find((l) => l.variant_id === Number(id));

    let next: Scanned | null = null;
    let text = "";
    if (bundles[key]) {
      // Isi paket yang termasuk SKU tanpa scan sudah otomatis terhitung.
      const contents = Object.entries(bundles[key]).filter(([id]) => !byId(id)?.exempt);
      const over = contents.find(([id, qty]) => (scanned[Number(id)] ?? 0) + qty > (byId(id)?.qty ?? 0));
      if (over) return say(false, `Paket ${value} melebihi jumlah pesanan.`);
      next = { ...scanned };
      for (const [id, qty] of contents) next[Number(id)] = (next[Number(id)] ?? 0) + qty;
      text = `Paket ${value} ✓`;
    } else {
      const line = lines.find((l) => l.sku.toLowerCase() === key || l.barcode?.toLowerCase() === key || l.aliases.some((a) => a.toLowerCase() === key));
      if (!line) {
        reportMiss(value);

        return say(false, `${value} tidak ada di pesanan ini. Jangan dimasukkan ke paket.`);
      }
      if (line.exempt) return say(true, `${line.sku} tidak perlu di-scan (otomatis terhitung).`);
      if ((scanned[line.variant_id] ?? 0) >= line.qty) return say(false, `${line.sku} sudah cukup (${line.qty}). Kelebihan, keluarkan dari paket.`);
      next = {
        ...scanned,
        [line.variant_id]: (scanned[line.variant_id] ?? 0) + 1,
      };
      text = `${line.sku} ${next[line.variant_id]}/${line.qty}`;
    }

    setScanned(next);
    if (lines.every((l) => (next![l.variant_id] ?? 0) === l.qty)) {
      setFeedback({
        ok: true,
        text: "Semua barang cocok. Menutup paket...",
      });
      beep(true);
      void finishQc(next);
    } else {
      say(true, text);
    }
  };
  useAutoScan(codeRef, scan);

  // Fokus kembali ke kolom scan setiap kali kolom aktif lagi (setelah aksi server, modal ditutup, tahanan dilepas).
  useEffect(() => {
    if (!held && !busy && !holdOpen && !subOpen) codeRef.current?.focus();
  }, [held, busy, holdOpen, subOpen]);

  const reset = () => {
    setScanned(initialScanned(lines));
    setFeedback(null);
    codeRef.current?.focus();
  };

  /** Aksi server (tahan / lepas / ganti): toast lalu muat ulang data atau pindah halaman. */
  const run = async (action: () => Promise<OrderActionResult>): Promise<boolean> => {
    setBusy(true);
    try {
      const result = await action();
      if (result.redirect) {
        leave(result.redirect, result.message, result.type);
      } else {
        toast.push(result.type, result.message);
        startTransition(() => router.refresh());
      }

      return true;
    } catch (err) {
      toast.push("error", err instanceof ClientApiError ? err.message : "Aksi gagal.");

      return false;
    } finally {
      setBusy(false);
    }
  };

  const onHold = async (reason: string) => {
    if (
      await run(() =>
        clientApi<OrderActionResult>(data.urls.hold, {
          method: "POST",
          json: { reason },
        }),
      )
    )
      setHoldOpen(false);
  };
  const onRelease = () => run(() => clientApi<OrderActionResult>(data.urls.release, { method: "POST" }));
  const onSubstitute = async (payload: SubstitutePayload) => {
    if (!data.urls.substitute) return;
    if (
      await run(() =>
        clientApi<OrderActionResult>(data.urls.substitute!, {
          method: "POST",
          json: payload,
        }),
      )
    )
      setSubOpen(false);
  };

  return (
    <>
      <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
          <h1 className="text-xl font-semibold text-slate-900">QC {order.number}</h1>
          <p className="mt-0.5 text-sm text-slate-500">{order.description}</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {order.detail_url && (
            <a href={order.detail_url} className="btn-secondary">
              <EyeIcon className="size-5" /> Detail Pesanan
            </a>
          )}
          <a href={order.queue_url} className="btn-secondary">
            <ArrowLeftIcon className="size-5" /> Kembali
          </a>
        </div>
      </div>

      {hold && (
        <div className="mb-5 flex flex-col gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 sm:flex-row sm:items-center" role="status">
          <PauseCircleIcon className="size-6 shrink-0" />
          <div className="min-w-0 flex-1">
            <p className="font-medium">QC ditahan: {hold.reason}</p>
            <p className="mt-0.5">
              Oleh {hold.by} pada {hold.at}. Selesaikan masalahnya, lalu lepas tahan untuk melanjutkan scan.
            </p>
          </div>
          <button type="button" className="btn-primary" onClick={onRelease} disabled={busy}>
            <PlayIcon className="size-5" /> Lepas Tahan
          </button>
        </div>
      )}

      <div className={clsx("card mb-6 p-5", held && "opacity-60")}>
        <label htmlFor="scan-code" className="form-label">
          Scan Barcode / QR{" "}
          <span className="whitespace-nowrap">
            SKU <Hint text="Scan barcode, barcode alias atau SKU setiap barang yang dimasukkan ke paket. Paket ditandai Sudah Dikemas bila jumlah semua barang cocok dengan pesanan." />
          </span>
        </label>
        <div className="relative">
          <QrCodeIcon className="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-slate-400" />
          <input
            id="scan-code"
            ref={codeRef}
            autoComplete="off"
            disabled={held || busy}
            className="form-input h-12 pl-10 font-mono text-lg"
            placeholder={held ? "QC ditahan. Lepas tahan dulu." : "Scan barang satu per satu..."}
          />
        </div>
        {feedback && (
          <div
            role="status"
            data-testid="scan-feedback"
            className={clsx("mt-3 rounded-lg px-4 py-3 text-base font-medium", feedback.ok ? "bg-emerald-50 text-emerald-700" : "bg-rose-50 text-rose-700")}
          >
            {feedback.text}
          </div>
        )}
        <div className="mt-4">
          <div className="flex justify-between text-sm text-slate-600">
            <span>Progres</span>
            <span className="tabular-nums" data-testid="scan-progress">
              {done} / {total}
            </span>
          </div>
          <div className="mt-1 h-2 overflow-hidden rounded-full bg-slate-100">
            <div
              className="h-full rounded-full bg-emerald-500 transition-all"
              style={{
                width: `${total ? (done / total) * 100 : 0}%`,
              }}
            />
          </div>
        </div>
      </div>

      <div className="card">
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className="h-8 px-4 py-0 font-normal">SKU</th>
                <th className="h-8 px-4 py-0 font-normal">
                  <span className="whitespace-nowrap">
                    Barcode <Hint text="Barcode utama, lalu barcode alias (bila ada) yang juga dikenali." />
                  </span>
                </th>
                <th className="h-8 px-4 py-0 font-normal">Produk / Varian</th>
                <th className="h-8 px-4 py-0 text-right font-normal">
                  <span className="whitespace-nowrap">
                    Di-scan <Hint text="Jumlah yang sudah di-scan dibanding jumlah yang dipesan." />
                  </span>
                </th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {lines.map((line) => {
                const count = scanned[line.variant_id] ?? 0;
                const ok = count === line.qty;

                return (
                  <tr key={line.variant_id} className={clsx(ok && "bg-emerald-50/60")} data-testid="scan-line">
                    <td className="px-4 py-2.5 font-mono font-medium text-slate-900">{line.sku}</td>
                    <td className="px-4 py-2.5 font-mono text-slate-500">
                      {line.barcode || "—"}
                      {line.aliases.length > 0 && <p className="text-xs text-slate-400">+ {line.aliases.join(", ")}</p>}
                    </td>
                    <td className="px-4 py-2.5 text-slate-700">
                      {line.name}
                      {line.exempt && (
                        <p className="mt-0.5 inline-flex items-center gap-1 rounded-md bg-slate-100 px-1.5 text-xs text-slate-600">
                          <NoSymbolIcon className="size-3.5" /> Tanpa scan QC
                          {line.exempt_reason ? `: ${line.exempt_reason}` : ""}
                        </p>
                      )}
                    </td>
                    <td className={clsx("px-4 py-2.5 text-right text-base font-semibold tabular-nums", ok ? "text-emerald-600" : "text-slate-900")}>
                      {count} / {line.qty}
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      </div>

      <div className="mt-4 flex flex-wrap justify-end gap-2">
        {!held && data.can.substitute && (
          <button type="button" className="btn-secondary" onClick={() => setSubOpen(true)} disabled={busy}>
            <ArrowsRightLeftIcon className="size-5" /> Ganti SKU
          </button>
        )}
        {!held && (
          <button type="button" className="btn-secondary" onClick={() => setHoldOpen(true)} disabled={busy}>
            <PauseCircleIcon className="size-5" /> Tahan QC
          </button>
        )}
        <button type="button" className="btn-secondary" onClick={reset} disabled={held || busy}>
          <ArrowPathIcon className="size-5" /> Ulangi Scan
        </button>
        <button type="button" className="btn-primary" onClick={() => finishQc(scanned)} disabled={!complete || held || busy}>
          <CheckIcon className="size-5" /> Selesai QC
        </button>
      </div>

      {data.substitutions.length > 0 && (
        <div className="card mt-6">
          <div className="border-b border-slate-100 px-5 py-3">
            <h2 className="text-base font-semibold text-slate-900">Barang Diganti</h2>
          </div>
          <ul className="divide-y divide-slate-100 text-sm">
            {data.substitutions.map((s, i) => (
              <li key={i} className="px-5 py-2.5 text-slate-700">
                <span className="font-mono">
                  {s.qty} × {s.from}
                </span>{" "}
                <ArrowRightIcon className="inline size-4 text-slate-400" /> <span className="font-mono font-medium text-slate-900">{s.to}</span>{" "}
                <span className="text-slate-500">
                  · {s.reason} · {s.user} {s.at}
                </span>
              </li>
            ))}
          </ul>
        </div>
      )}

      <HoldModal open={holdOpen} number={order.number} busy={busy} onClose={() => !busy && setHoldOpen(false)} onSubmit={onHold} />
      {data.can.substitute && <SubstituteModal open={subOpen} lines={lines} busy={busy} onClose={() => !busy && setSubOpen(false)} onSubmit={onSubstitute} />}
    </>
  );
}
