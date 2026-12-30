"use client";

import { useRef, useState, useTransition, type ReactNode } from "react";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import { ExclamationTriangleIcon, QrCodeIcon } from "@heroicons/react/24/outline";
import type { DocItemsSummary, DocStatus, MasterResult, VariantOption } from "@/lib/types";
import { num } from "@/lib/format";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { normalizeScanCode } from "@/lib/scan";
import { useToast } from "@/components/ui/toast";
import { ConfirmDialog, type ConfirmOptions } from "@/components/ui/confirm-dialog";

const STATUS_CLASS: Record<string, string> = {
  slate: "bg-slate-100 text-slate-600",
  emerald: "bg-emerald-50 text-emerald-700",
  amber: "bg-amber-50 text-amber-700",
  rose: "bg-rose-50 text-rose-700",
  sky: "bg-sky-50 text-sky-700",
};

/** Lencana status dokumen (draft / diterima / dalam perjalanan ...), keterangan di title. */
export function DocStatusBadge({ status }: { status: DocStatus }) {
  return (
    <span
      className={clsx("inline-flex cursor-help items-center rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap", STATUS_CLASS[status.color] ?? STATUS_CLASS.slate)}
      title={status.hint}
    >
      {status.label}
    </span>
  );
}

/** Sel info di kartu kepala dokumen. */
export function InfoCell({ label, children, className, muted }: { label: ReactNode; children: ReactNode; className?: string; muted?: boolean }) {
  return (
    <div className={className}>
      <p className="text-xs text-slate-500">{label}</p>
      <div className={clsx("mt-1 text-sm", muted ? "text-slate-700" : "font-medium text-slate-900")}>{children}</div>
    </div>
  );
}

/** Cari varian dari kode scan: SKU, barcode, atau alias barcode. */
export function findVariant(variants: VariantOption[], raw: string): VariantOption | undefined {
  const code = normalizeScanCode(raw).toUpperCase();
  if (!code) return undefined;
  return variants.find((v) => v.sku.toUpperCase() === code || (v.barcode && v.barcode.toUpperCase() === code) || (v.aliases || []).includes(code));
}

/** Laporkan kode scan yang tidak dikenali ke daftar "Barcode Tidak Dikenali" (gagal kirim diabaikan). */
export function reportScanMiss(code: string, context: string) {
  if (code.trim().length < 3) return;
  clientApi("/scan-misses", { method: "POST", json: { code: code.trim(), context } }).catch(() => null);
}

/** Kotak scan SKU / barcode: Enter memanggil onScan dengan kode yang sudah dinormalkan. */
export function ScanBox({ onScan, error, placeholder = "Scan SKU / barcode lalu Enter", className }: { onScan: (code: string) => void; error: string; placeholder?: string; className?: string }) {
  const [value, setValue] = useState("");

  return (
    <div className={className}>
      <div className="relative">
        <QrCodeIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
        <input
          type="text"
          className="form-input pl-8"
          placeholder={placeholder}
          value={value}
          data-testid="scan-input"
          onChange={(e) => setValue(e.target.value)}
          onKeyDown={(e) => {
            if (e.key !== "Enter") return;
            e.preventDefault();
            const code = normalizeScanCode(value);
            if (!code) return;
            onScan(code);
            setValue("");
          }}
        />
      </div>
      {error && (
        <p className="mt-1 text-xs text-rose-600" data-testid="scan-error">
          {error}
        </p>
      )}
    </div>
  );
}

/** Pesan galat untuk satu kolom baris tabel. */
export function RowError({ message }: { message?: string }) {
  return message ? <p className="mt-1 max-w-48 text-xs text-rose-600">{message}</p> : null;
}

/** Pesan galat umum bagian barang (kunci `items`). */
export function ItemsError({ message }: { message?: string }) {
  return message ? (
    <p className="mx-5 mt-4 flex items-center gap-1 text-sm text-rose-600" data-testid="items-error">
      <ExclamationTriangleIcon className="size-4" /> {message}
    </p>
  ) : null;
}

type ActionProps = {
  url: string;
  label: ReactNode;
  className?: string;
  confirm?: ConfirmOptions;
  method?: "POST" | "DELETE";
  body?: Record<string, unknown>;
  disabled?: boolean;
  title?: string;
};

/** Tombol aksi dokumen (Terima / Hapus / Batalkan): konfirmasi → kirim → toast → ikuti redirect. */
export function DocAction({ url, label, className = "btn-secondary", confirm, method = "POST", body, disabled, title }: ActionProps) {
  const router = useRouter();
  const toast = useToast();
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [, startTransition] = useTransition();

  const run = async () => {
    setBusy(true);
    try {
      const result = await clientApi<MasterResult>(url, { method, json: body ?? {} });
      toast.push(result.type, result.message);
      setOpen(false);
      if (result.type === "error") return;
      if (result.redirect?.startsWith("/app/")) {
        const target = result.redirect.slice(4);
        startTransition(() => {
          router.push(target);
          router.refresh();
        });
      } else if (result.redirect) window.location.assign(result.redirect);
      else startTransition(() => router.refresh());
    } catch (err) {
      const message = err instanceof ClientApiError && err.status === 422 ? Object.values(err.errors).flat()[0] : err instanceof Error ? err.message : "Gagal memproses.";
      toast.push("error", message ?? "Gagal memproses.");
      setOpen(false);
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <button type="button" className={className} disabled={disabled || busy} title={title} onClick={() => (confirm ? setOpen(true) : run())}>
        {label}
      </button>
      {confirm && <ConfirmDialog options={open ? confirm : null} onConfirm={run} onCancel={() => !busy && setOpen(false)} busy={busy} />}
    </>
  );
}

/**
 * Tombol submit form yang minta konfirmasi dulu (Simpan & Terima / Simpan & Setujui): stok langsung berubah,
 * jadi pengguna ditanya sebelum dikirim. Setelah dikonfirmasi, form dikirim dengan name/value tombol ini
 * sebagai submitter (sama seperti tombol submit biasa di ResourceForm).
 */
export function ConfirmSubmit({
  name,
  value,
  confirm,
  className = "btn-primary",
  disabled,
  title,
  children,
  testId,
}: {
  name: string;
  value: string;
  confirm: ConfirmOptions;
  className?: string;
  disabled?: boolean;
  title?: string;
  children: ReactNode;
  testId?: string;
}) {
  const [open, setOpen] = useState(false);
  const hidden = useRef<HTMLButtonElement>(null);

  return (
    <>
      <button type="button" className={className} disabled={disabled} title={title} onClick={() => setOpen(true)} data-testid={testId}>
        {children}
      </button>
      <button ref={hidden} type="submit" name={name} value={value} className="hidden" tabIndex={-1} aria-hidden="true" />
      <ConfirmDialog
        options={open ? confirm : null}
        onConfirm={() => {
          setOpen(false);
          const button = hidden.current;
          button?.form?.requestSubmit(button);
        }}
        onCancel={() => setOpen(false)}
      />
    </>
  );
}

/** Berapa SKU yang langsung tampil di kolom Barang sebuah daftar; sisanya di balik "+N lagi". */
const ITEMS_SHOWN = 3;

/**
 * Kolom "Barang" di daftar dokumen: chip `SKU (qty)` per varian, urut qty terbesar, maksimal tiga
 * lalu tombol "+N lagi" untuk membuka sisanya di baris itu saja. Nama produk & daftar lengkap ada di tooltip.
 */
export function DocItemsCell({ summary, className }: { summary: DocItemsSummary; className?: string }) {
  const [open, setOpen] = useState(false);
  if (!summary.count) return <span className={clsx("text-slate-400", className)}>—</span>;
  const shown = open ? summary.items : summary.items.slice(0, ITEMS_SHOWN);
  const hidden = summary.count - shown.length;
  const title = summary.items.map((it) => `${it.sku} (${num(it.qty)})${it.name ? ` · ${it.name}` : ""}`).join("\n") + (summary.more > 0 ? `\n… ${summary.more} SKU lainnya` : "");

  return (
    <div className={clsx("flex max-w-xs flex-wrap items-center gap-1", className)} title={title} data-testid="doc-items">
      {shown.map((it) => (
        <span
          key={it.sku}
          className="inline-flex max-w-full items-baseline gap-1 rounded-md border border-slate-200 bg-slate-50 px-1.5 py-0.5 font-mono text-[11px] leading-4 whitespace-nowrap text-slate-700"
        >
          <span className="truncate">{it.sku}</span>
          <span className="font-sans font-semibold tabular-nums text-slate-900">({num(it.qty)})</span>
        </span>
      ))}
      {hidden > 0 && (
        <button type="button" className="rounded-md px-1.5 py-0.5 text-[11px] leading-4 font-medium text-brand-600 hover:bg-brand-50" onClick={() => setOpen(true)} data-testid="doc-items-more">
          +{num(hidden)} lagi
        </button>
      )}
      {open && summary.items.length > ITEMS_SHOWN && (
        <button type="button" className="rounded-md px-1.5 py-0.5 text-[11px] leading-4 text-slate-500 hover:bg-slate-100" onClick={() => setOpen(false)}>
          ringkas
        </button>
      )}
    </div>
  );
}
