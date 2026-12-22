"use client";

import { useState, type ReactNode } from "react";
import clsx from "clsx";
import {
  ArrowsRightLeftIcon,
  BuildingStorefrontIcon,
  CheckBadgeIcon,
  HandRaisedIcon,
  LinkIcon,
  MusicalNoteIcon,
  PaperAirplaneIcon,
  PauseCircleIcon,
  ShieldExclamationIcon,
  TruckIcon,
  WrenchScrewdriverIcon,
  XCircleIcon,
} from "@heroicons/react/24/outline";
import type { OrderDetail } from "@/lib/types";

type Tone = "amber" | "emerald" | "sky" | "rose" | "slate";
const tones: Record<Tone, string> = {
  amber: "border-amber-200 bg-amber-50 text-amber-800",
  emerald: "border-emerald-200 bg-emerald-50 text-emerald-800",
  sky: "border-sky-200 bg-sky-50 text-sky-800",
  rose: "border-rose-200 bg-rose-50 text-rose-800",
  slate: "border-slate-200 bg-slate-50 text-slate-600",
};

function Banner({ tone, icon, children, testId }: { tone: Tone; icon: ReactNode; children: ReactNode; testId?: string }) {
  return (
    <div className={clsx("mb-5 flex items-start gap-3 rounded-lg border px-4 py-3 text-sm", tones[tone])} data-testid={testId}>
      <span className="mt-0.5 size-5 shrink-0 [&>svg]:size-5">{icon}</span>
      <div className="min-w-0 flex-1">{children}</div>
    </div>
  );
}

type Props = {
  banners: OrderDetail["banners"];
  onQcSkipCheck: (note: string) => Promise<void>;
  busy: boolean;
};

/** Peringatan di atas halaman detail: terlewat QC, QC ditahan, substitusi, hitung manual, pengajuan batal, status marketplace, kekurangan stok. */
export function DetailBanners({ banners, onQcSkipCheck, busy }: Props) {
  const [qcNote, setQcNote] = useState("");
  const { qc_skip: qcSkip, qc_hold: qcHold, cancel_request: cancelRequest, marketplace: mp, shortage } = banners;

  return (
    <>
      {qcSkip && (
        <Banner tone={qcSkip.checked ? "emerald" : "amber"} icon={<ShieldExclamationIcon />} testId="qc-skip-banner">
          <p className="font-medium">Terlewat QC kemas dan serah terima</p>
          <p className="mt-0.5">
            Paket sudah diambil kurir ({qcSkip.platform} melaporkan dikirim) sebelum di-scan di gudang, jadi pesanan dikirim otomatis {qcSkip.shipped_at}. Stok keluar dari bin di
            kolom &quot;Diambil dari&quot; di bawah.
          </p>
          {qcSkip.checked ? (
            <p className="mt-1">
              Sudah dicek oleh <span className="font-medium">{qcSkip.checker ?? "—"}</span> pada {qcSkip.checked_at}
              {qcSkip.note ? `: ${qcSkip.note}` : "."}
            </p>
          ) : (
            <>
              <p className="mt-1">
                Cek ke packer barang &amp; jumlah yang terkirim, dan apakah barangnya diambil dari bin yang sama. Bila bin berbeda, betulkan stok lewat Penyesuaian Stok. Bila barang
                salah kirim, tangani lewat Retur.
              </p>
              {qcSkip.check_url && (
                <form
                  className="mt-2 flex flex-wrap items-center gap-2"
                  onSubmit={(e) => {
                    e.preventDefault();
                    void onQcSkipCheck(qcNote);
                  }}
                >
                  <input
                    name="qc_skip_note"
                    maxLength={255}
                    value={qcNote}
                    onChange={(e) => setQcNote(e.target.value)}
                    className="form-input max-w-md flex-1 bg-white"
                    placeholder="Catatan, cth. barang & bin sesuai"
                    aria-label="Catatan pengecekan"
                  />
                  <button type="submit" className="btn-primary" disabled={busy}>
                    <CheckBadgeIcon className="size-5" /> Tandai Sudah Dicek
                  </button>
                  {qcSkip.adjustment_url && (
                    <a href={qcSkip.adjustment_url} className="btn-secondary">
                      Penyesuaian Stok
                    </a>
                  )}
                </form>
              )}
            </>
          )}
        </Banner>
      )}

      {qcHold && (
        <Banner tone="amber" icon={<PauseCircleIcon />}>
          <p className="font-medium">QC ditahan: {qcHold.reason}</p>
          <p className="mt-0.5">
            Oleh {qcHold.by} pada {qcHold.at}.{" "}
            {qcHold.qc_url && (
              <>
                <a href={qcHold.qc_url} className="font-medium underline">
                  Buka QC
                </a>{" "}
                untuk melepas tahanan.
              </>
            )}
          </p>
        </Banner>
      )}

      {banners.substitutions.length > 0 && (
        <Banner tone="sky" icon={<ArrowsRightLeftIcon />}>
          <p className="font-medium">Barang diganti saat QC</p>
          {banners.substitutions.map((s, i) => (
            <p key={i} className="mt-0.5">
              {s.qty} × <span className="font-mono">{s.from}</span> → <span className="font-mono font-medium">{s.to}</span>: {s.reason} ({s.user}, {s.at})
            </p>
          ))}
        </Banner>
      )}

      {banners.manual_counts.length > 0 && (
        <Banner tone="amber" icon={<HandRaisedIcon />}>
          <p className="font-medium">Barang dihitung manual tanpa scan saat QC</p>
          {banners.manual_counts.map((m, i) => (
            <p key={i} className="mt-0.5">
              {m.qty} × <span className="font-mono">{m.sku}</span>: {m.reason} ({m.user}, {m.source}, {m.at})
            </p>
          ))}
        </Banner>
      )}

      {cancelRequest && (
        <Banner tone="rose" icon={<HandRaisedIcon />} testId="cancel-request-banner">
          {cancelRequest.requested ? (
            <>
              <p className="font-medium">Pembeli mengajukan pembatalan di {cancelRequest.platform}. Tahan pesanan ini.</p>
              <p className="mt-0.5">
                {cancelRequest.hold} Terima atau tolak pembatalan di Seller Center {cancelRequest.platform}, lalu tekan Sinkronkan ulang supaya status di sini ikut berubah.
              </p>
            </>
          ) : (
            <>
              <p className="font-medium">Pesanan ini sudah dibatalkan di {cancelRequest.platform}, tapi belum dibatalkan di gudang.</p>
              <p className="mt-0.5">
                Jangan diproses. Batalkan pesanan ini di Optima{cancelRequest.restock ? ` lalu ${cancelRequest.restock.charAt(0).toLowerCase()}${cancelRequest.restock.slice(1)}` : ""}
              </p>
            </>
          )}
        </Banner>
      )}

      {mp && (
        <Banner tone={mp.sync_error ? "amber" : "slate"} icon={mp.platform === "tiktok" ? <MusicalNoteIcon /> : <BuildingStorefrontIcon />} testId="marketplace-banner">
          <p>
            Pesanan {mp.platform_label} <span className="font-mono">{mp.external_number}</span> · status di {mp.platform_label}{" "}
            <span className="font-medium">{mp.status_label}</span>
            {mp.parts.map((part, i) => (
              <span key={i}> · {part}</span>
            ))}
          </p>
          {mp.sync_error && (
            <>
              <p className="mt-0.5 font-medium">{mp.sync_error}</p>
              {mp.unmapped && (
                <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1">
                  {mp.unmapped.mapping_url && (
                    <a href={mp.unmapped.mapping_url} className="inline-flex items-center gap-1 font-medium underline">
                      <LinkIcon className="size-4" /> Buka Pemetaan SKU
                    </a>
                  )}
                  {mp.unmapped.has_card && (
                    <a href="#sku-mapping" className="inline-flex items-center gap-1 font-medium underline">
                      <WrenchScrewdriverIcon className="size-4" /> Selesaikan di bawah
                    </a>
                  )}
                  <span>Setelah SKU dipetakan, pesanan ini terhubung &amp; dikonfirmasi otomatis. Bisa juga tekan Sinkronkan ulang.</span>
                </p>
              )}
            </>
          )}
          {mp.arrange_hint && <p className="mt-0.5">Atur pickup / drop off dengan tombol Atur Pengiriman (atau dari TikTok Shop Seller Center); status &amp; resi masuk otomatis.</p>}
        </Banner>
      )}

      {shortage && (
        <div className="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
          <p className="flex items-center gap-1.5 font-medium">
            <TruckIcon className="size-4" /> Menunggu stok dari gudang cadangan
          </p>
          <p className="mt-1">
            Pesanan diterima memakai stok gudang cadangan. Picking bisa dilakukan setelah transfer antar gudang diterima di {shortage.warehouse}: {shortage.items.join(", ")}.
          </p>
          {shortage.transfers_url && (
            <a href={shortage.transfers_url} className="mt-1.5 inline-flex items-center gap-1 font-medium text-amber-900 underline">
              Lihat transfer &amp; saran isi ulang
            </a>
          )}
        </div>
      )}

      {banners.cancelled && (
        <div className="mb-6 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700" data-testid="cancelled-banner">
          <p className="flex items-center gap-1.5 font-medium">
            <XCircleIcon className="size-4" /> Dibatalkan {banners.cancelled.at}
          </p>
          {banners.cancelled.reason && <p className="mt-1">Alasan: {banners.cancelled.reason}</p>}
        </div>
      )}
    </>
  );
}

/** Petunjuk "paket lolos QC, scan di Serah Terima" di atas form kirim (ditaruh setelah info pesanan seperti Blade). */
export function PackedHint({ handoverUrl }: { handoverUrl: string }) {
  return (
    <div className="mb-6 flex items-start gap-3 rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-800">
      <PaperAirplaneIcon className="mt-0.5 size-5 shrink-0" />
      <p>
        Paket sudah lolos QC. Scan resinya di{" "}
        <a href={handoverUrl} className="font-medium underline">
          Serah Terima
        </a>{" "}
        saat diserahkan ke kurir; pesanan otomatis jadi Dikirim dan stok keluar.
      </p>
    </div>
  );
}
