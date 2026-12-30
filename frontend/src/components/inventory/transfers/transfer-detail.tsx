"use client";

import { useEffect, useState, useTransition } from "react";
import { usePathname } from "next/navigation";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import { ArrowLeftIcon, CheckIcon, ClipboardDocumentListIcon, InboxArrowDownIcon, PrinterIcon, QrCodeIcon, XCircleIcon } from "@heroicons/react/24/outline";
import type { MasterResult, TransferDetail } from "@/lib/types";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { AppLink } from "@/components/ui/app-link";
import { useToast } from "@/components/ui/toast";
import { ActivityHistory } from "@/components/order-detail/activity-history";
import { DocStatusBadge, InfoCell, ScanBox } from "../doc-shared";
import { SelectInput } from "@/components/ui/select-input";
import { ReceiptPutaway } from "../receipts/receipt-putaway";

/** Isian terima per baris: jumlah / bin, atau rincian koli × isi + pcs lepas (gudang berlabel koli). */
type ReceiveRow = { qty: string; loc: string; koli: boolean; count: string; per: string; loose: string; codes: string[] };

const int = (v: string) => Math.max(0, parseInt(v, 10) || 0);
/** Total pcs sebuah baris koli: koli × isi + pcs lepas. */
const koliTotal = (r: ReceiveRow) => int(r.count) * int(r.per) + int(r.loose);

const th = "h-8 px-4 py-0 font-normal";

export function TransferDetailView({ data, autoPrint = false }: { data: TransferDetail; autoPrint?: boolean }) {
  const { transfer: t, items } = data;
  const router = useRouter();
  const pathname = usePathname();
  // Dibuka dari Kirim Transfer (?cetak=1): surat jalan dicetak otomatis lewat iframe tersembunyi,
  // lalu ?cetak dihapus dari URL supaya muat ulang / refresh tidak mencetak lagi.
  const [printing, setPrinting] = useState(autoPrint);
  useEffect(() => {
    if (autoPrint) router.replace(pathname, { scroll: false });
  }, [autoPrint, pathname, router]);
  const toast = useToast();
  const [, startTransition] = useTransition();
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [cancelOpen, setCancelOpen] = useState(false);
  const [reason, setReason] = useState("");
  const dest = data.destination;
  const [received, setReceived] = useState<Record<number, ReceiveRow>>(() =>
    Object.fromEntries(
      items.map((i) => {
        // Gudang berlabel koli + SKU punya isi per koli: baris pcs otomatis dirinci jadi koli × isi + pcs lepas.
        const koli = dest.labels_cartons && !i.carton && !!i.per && i.per > 0;
        const per = i.per ?? 0;
        // Bin tujuan: pilihan pengirim, kalau kosong bin utama lokasi tetap SKU di gudang tujuan (bisa diubah).
        const suggested = data.suggested_bins?.[String(i.variant_id)];
        const loc = i.to_location_id ? String(i.to_location_id) : data.receiving && suggested ? String(suggested) : "";
        return [i.id, { qty: String(i.qty), loc, koli, count: koli ? String(Math.floor(i.qty / per)) : "", per: koli ? String(per) : "", loose: koli ? String(i.qty % per) : "", codes: [] }];
      }),
    ),
  );
  const patch = (id: number, p: Partial<ReceiveRow>) => setReceived((s) => ({ ...s, [id]: { ...s[id], ...p } }));
  // Baris yang terakhir disentuh: scan rak mengisi bin baris ini; bila belum ada, semua baris yang masih kosong.
  const [activeId, setActiveId] = useState<number | null>(null);
  const [allBin, setAllBin] = useState("");
  const [scanError, setScanError] = useState("");
  const suggestedCount = data.receiving ? items.filter((i) => !i.to_location_id && data.suggested_bins?.[String(i.variant_id)]).length : 0;
  /** Isi bin yang sama ke semua baris (onlyEmpty: hanya baris yang belum punya bin). */
  const applyBinToAll = (loc: string, onlyEmpty = false) => {
    setAllBin(loc);
    if (!loc) return;
    setReceived((s) => Object.fromEntries(Object.entries(s).map(([id, v]) => [id, onlyEmpty && v.loc ? v : { ...v, loc }])));
  };
  /** Scan kode rak/bin gudang tujuan: baris aktif, atau semua baris tanpa bin. */
  const onScanBin = (code: string) => {
    const loc = data.locations.find((l) => l.code.toUpperCase() === code.toUpperCase());
    if (!loc) {
      setScanError(`Kode ${code} bukan bin di ${t.to.code}.`);
      return;
    }
    setScanError("");
    if (activeId !== null && received[activeId]) patch(activeId, { loc: String(loc.id) });
    else applyBinToAll(String(loc.id), true);
    toast.push("success", activeId !== null ? `Bin ${loc.code} dipakai untuk baris aktif.` : `Bin ${loc.code} dipakai untuk semua baris tanpa bin.`);
  };
  /** Semua sesuai: jumlah diterima = dikirim di semua baris (rincian koli dihitung ulang). */
  const allMatch = () =>
    setReceived((s) =>
      Object.fromEntries(
        items.map((i) => {
          const v = s[i.id];
          const per = int(v.per);
          return [i.id, v.koli && per > 0 ? { ...v, count: String(Math.floor(i.qty / per)), loose: String(i.qty % per) } : { ...v, qty: String(i.qty) }];
        }),
      ),
    );
  // Daftar kode koli per baris dipadatkan jadi ringkasan; dibuka per baris bila perlu.
  const [openCartons, setOpenCartons] = useState<Record<number, boolean>>({});

  const send = async (url: string, body: Record<string, unknown>) => {
    setBusy(true);
    setErrors({});
    try {
      const result = await clientApi<MasterResult>(url, { method: "POST", json: body });
      toast.push(result.type, result.message);
      setCancelOpen(false);
      startTransition(() => router.refresh());
    } catch (err) {
      if (err instanceof ClientApiError && err.status === 422) {
        setErrors(err.errors);
        toast.push("error", Object.values(err.errors).flat()[0] ?? "Periksa isian.");
      } else toast.push("error", err instanceof Error ? err.message : "Gagal memproses.");
    } finally {
      setBusy(false);
    }
  };

  const receive = () =>
    send(`/api/inventory/transfers/${t.id}/receive`, {
      items: Object.fromEntries(
        Object.entries(received).map(([id, v]) => [
          id,
          v.koli
            ? {
                received_qty: koliTotal(v),
                to_location_id: v.loc,
                carton_qtys: Array.from({ length: int(v.count) }, () => int(v.per)),
                loose_qty: int(v.loose),
                ...(dest.scans_cartons ? { carton_codes: Array.from({ length: int(v.count) }, (_, j) => v.codes[j] ?? "") } : {}),
              }
            : { received_qty: v.qty, to_location_id: v.loc },
        ]),
      ),
    });
  const total = items.reduce((s, i) => s + i.qty, 0);
  const totalReceived = items.reduce((s, i) => s + (i.received_qty ?? 0), 0);

  return (
    <>
      <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
          <h1 className="text-xl font-semibold text-slate-900" data-testid="transfer-number">
            {t.number}
          </h1>
          <p className="mt-0.5 text-sm text-slate-500">
            {t.from.code} → {t.to.code}
          </p>
          {data.requests.length > 0 && (
            <p className="mt-1 flex flex-wrap items-center gap-1 text-sm text-sky-700" data-testid="transfer-requests">
              <ClipboardDocumentListIcon className="size-4" /> Memenuhi{" "}
              {data.requests.map((pb, i) => (
                <span key={pb.id}>
                  {i > 0 && ", "}
                  <AppLink href={pb.url} className="font-mono font-medium hover:underline">
                    {pb.number}
                  </AppLink>
                </span>
              ))}
            </p>
          )}
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <AppLink href={data.urls.list} className="btn-secondary">
            <ArrowLeftIcon className="size-5" /> Kembali
          </AppLink>
          <a href={data.urls.delivery_note} target="_blank" rel="noreferrer" className="btn-secondary" data-testid="print-delivery-note">
            <PrinterIcon className="size-5" /> Cetak Surat Jalan
          </a>
          {data.urls.labels && (
            <a href={data.urls.labels} target="_blank" rel="noreferrer" className="btn-secondary" data-testid="print-carton-labels">
              <QrCodeIcon className="size-5" /> Cetak Label Koli
            </a>
          )}
          {data.can.cancel && (
            <button type="button" className="btn-secondary text-rose-600" onClick={() => setCancelOpen(true)}>
              <XCircleIcon className="size-5" /> Batalkan
            </button>
          )}
        </div>
      </div>

      {printing && (
        <div className="mb-6 flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" data-testid="auto-print-banner">
          <PrinterIcon className="mt-0.5 size-5 shrink-0" />
          <p>
            Surat jalan <span className="font-mono font-medium">{t.delivery_note_number}</span> dibuat otomatis dan dialog cetaknya sedang dibuka. Bila tidak muncul, klik <strong>Cetak Surat Jalan</strong>.{" "}
            <button type="button" className="underline" onClick={() => setPrinting(false)}>
              Tutup
            </button>
          </p>
          <iframe src={data.urls.delivery_note_print} title={`Surat Jalan ${t.delivery_note_number}`} className="hidden" aria-hidden="true" />
        </div>
      )}

      <div className="card mb-6 grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4">
        <InfoCell label="Status">
          <DocStatusBadge status={t.status} />
        </InfoCell>
        <InfoCell label="No. Surat Jalan">
          <span className="font-mono" data-testid="delivery-note-number">
            {t.delivery_note_number}
          </span>
        </InfoCell>
        <InfoCell label="Tanggal Kirim">{t.date}</InfoCell>
        <InfoCell label="Gudang Asal">
          {t.from.code}
          <p className="text-xs font-normal text-slate-500">{t.from.name}</p>
        </InfoCell>
        <InfoCell label="Gudang Tujuan">
          {t.to.code}
          <p className="text-xs font-normal text-slate-500">{t.to.name}</p>
        </InfoCell>
        <InfoCell label="Referensi" muted>
          {t.reference ?? "—"}
        </InfoCell>
        <InfoCell label="Dibuat oleh" muted>
          {t.creator ?? "—"} · {t.created_at}
        </InfoCell>
        <InfoCell label="Diterima oleh" muted>
          {t.received_at ? `${t.receiver ?? "—"} · ${t.received_at}` : <span className="text-slate-400">Belum diterima</span>}
          {data.putaway && <p className="text-xs text-slate-500">{t.completed_at ? `Putaway selesai · ${t.completed_at}` : `Menunggu putaway di ${dest.area ?? "Area Terima"}`}</p>}
        </InfoCell>
        <InfoCell
          label={
            <>
              Mutasi{" "}
              <span className="whitespace-nowrap">
                Stok <Hint text="Dokumen mutasi yang tercatat: keluar dari gudang asal saat dikirim, masuk ke gudang tujuan saat diterima." />
              </span>
            </>
          }
          muted
        >
          {t.movements.length ? (
            <span className="flex flex-wrap gap-x-2 font-mono text-xs">
              {t.movements.map((m) => (
                <AppLink key={m.number} href={m.url} className="text-brand-600 hover:underline">
                  {m.number}
                </AppLink>
              ))}
            </span>
          ) : (
            <span className="text-slate-400">—</span>
          )}
        </InfoCell>
        {t.cancelled_at && (
          <InfoCell label="Dibatalkan" className="sm:col-span-2" muted>
            <span className="text-rose-600">
              {t.cancelled_at}
              {t.cancel_reason ? ` · ${t.cancel_reason}` : ""}
            </span>
          </InfoCell>
        )}
        {t.notes && (
          <InfoCell label="Catatan" className="sm:col-span-2 lg:col-span-4" muted>
            <span className="whitespace-pre-line">{t.notes}</span>
          </InfoCell>
        )}
      </div>

      <div className="card">
        {data.receiving && (
          <div className="border-b border-slate-100 px-5 py-3" id="terima">
            <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
              <InboxArrowDownIcon className="size-5 text-slate-400" /> Terima di {t.to.code}
            </h2>
            <p className="mt-0.5 text-sm text-slate-500">
              {dest.stages_putaway ? (
                <>
                  Cocokkan jumlah yang benar-benar sampai, lalu klik Terima. Stok masuk ke <span className="font-mono">{dest.area}</span> dan dinaikkan ke rak lewat Putaway (bin di sini hanya saran rak). Kekurangan tercatat sebagai barang hilang.
                </>
              ) : (
                "Cocokkan jumlah yang benar-benar sampai dan pilih bin tujuan, lalu klik Terima. Kekurangan tercatat sebagai barang hilang di laporan Barang Hilang."
              )}
              {dest.labels_cartons && " Baris pcs bisa dirinci jadi koli × isi + pcs lepas; tiap koli dapat label QR yang bisa dicetak."}
            </p>
            <div className="mt-3 flex flex-wrap items-center gap-2" data-testid="receive-tools">
              <button type="button" className="btn-secondary" onClick={allMatch} data-testid="all-match" title="Isi jumlah diterima = jumlah dikirim di semua baris">
                <CheckIcon className="size-5 text-emerald-600" /> Semua sesuai
              </button>
              <SelectInput className="form-input w-56" value={allBin} aria-label="Samakan bin untuk semua baris" onChange={(e) => applyBinToAll(e.target.value)} data-testid="all-bin">
                <option value="">{dest.stages_putaway ? "Samakan saran rak semua baris…" : "Samakan bin semua baris…"}</option>
                {data.locations.map((l) => (
                  <option key={l.id} value={l.id}>
                    {l.code}
                  </option>
                ))}
              </SelectInput>
              <ScanBox onScan={onScanBin} error={scanError} placeholder={activeId !== null ? "Scan rak untuk baris aktif" : "Scan rak → semua baris tanpa bin"} className="sm:w-64" />
              {suggestedCount > 0 && (
                <p className="text-xs text-slate-500" data-testid="suggested-bins-note">
                  {num(suggestedCount)} baris diisi otomatis dari lokasi tetap SKU di {t.to.code}.
                </p>
              )}
            </div>
          </div>
        )}
        {errors.items && <p className="mx-5 mt-4 text-sm text-rose-600">{errors.items[0]}</p>}
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className={th}>SKU</th>
                <th className={th}>Produk / Varian</th>
                <th className={th}>
                  Dari{" "}
                  <span className="whitespace-nowrap">
                    Bin <Hint text="Bin gudang asal tempat barang diambil." />
                  </span>
                </th>
                <th className={th}>
                  {dest.stages_putaway ? "Saran" : "Ke"}{" "}
                  <span className="whitespace-nowrap">
                    {dest.stages_putaway ? "Rak" : "Bin"}
                    {data.bin_required && <span className="text-rose-500"> *</span>}{" "}
                    <Hint
                      text={
                        dest.stages_putaway
                          ? "Gudang tujuan berputaway terpisah: barang masuk Area Terima dulu. Bin di sini hanya saran rak yang ditawarkan saat putaway."
                          : data.bin_required
                            ? 'Gudang tujuan mewajibkan bin untuk setiap barang yang diterima (setelan gudang "Lokasi bin wajib diisi").'
                            : "Bin gudang tujuan tempat barang ditaruh saat diterima: tempat akhir barang / koli."
                      }
                    />
                  </span>
                </th>
                <th className={`${th} text-right`}>Dikirim</th>
                <th className={`${th} text-right`}>
                  <span className="whitespace-nowrap">
                    Diterima <Hint text="Jumlah yang benar-benar sampai. Bila kurang dari yang dikirim, selisihnya tercatat sebagai barang hilang." />
                  </span>
                </th>
                <th className={th}>Keterangan</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {items.map((item) => {
                const row = received[item.id];
                const short = item.received_qty !== null && item.received_qty < item.qty;
                const others = item.arrived_cartons.filter((c) => c.id !== item.carton?.id);
                const cartonsOpen = openCartons[item.id] ?? false;
                return (
                  <tr key={item.id} data-testid="item-row" className={clsx(data.receiving && activeId === item.id && "bg-brand-50/40")} onFocus={data.receiving ? () => setActiveId(item.id) : undefined}>
                    <td className="px-4 py-2.5 font-mono font-medium text-slate-900">
                      {item.sku}
                      {item.request && (
                        <p className="mt-0.5 text-xs font-normal text-sky-700">
                          {item.request.url ? (
                            <AppLink href={item.request.url} className="hover:underline">
                              {item.request.number}
                            </AppLink>
                          ) : (
                            item.request.number
                          )}
                        </p>
                      )}
                      {item.carton && (
                        <p className="mt-0.5 text-xs font-normal text-violet-700">
                          {item.carton.url ? (
                            <AppLink href={item.carton.url} className="hover:underline">
                              Koli {item.carton.code}
                            </AppLink>
                          ) : (
                            <>Koli {item.carton.code}</>
                          )}{" "}
                          · {item.carton.status}
                        </p>
                      )}
                      {others.length > 0 && (
                        <p className="mt-0.5 text-xs font-normal text-violet-700" data-testid="arrived-cartons-summary">
                          {num(others.length)} koli · {num(others.reduce((s, c) => s + c.qty, 0))} pcs ·{" "}
                          <button type="button" className="hover:underline" onClick={() => setOpenCartons((o) => ({ ...o, [item.id]: !cartonsOpen }))}>
                            {cartonsOpen ? "sembunyikan kode" : "lihat kode koli"}
                          </button>
                          {data.putaway && (
                            <>
                              {" · "}
                              <a href="#putaway" className="hover:underline">
                                ke Putaway
                              </a>
                            </>
                          )}
                        </p>
                      )}
                      {cartonsOpen &&
                        others.map((c) => (
                          <p key={c.id} className="mt-0.5 text-xs font-normal text-violet-700" data-testid="arrived-carton">
                            {c.url ? (
                              <AppLink href={c.url} className="hover:underline">
                                Koli {c.code}
                              </AppLink>
                            ) : (
                              <>Koli {c.code}</>
                            )}{" "}
                            · {num(c.qty)} pcs · {c.status}
                          </p>
                        ))}
                    </td>
                    <td className="cell-wrap px-4 py-2.5">
                      <p className="font-medium text-slate-900">{item.product}</p>
                      {item.name && <p className="text-xs text-slate-500">{item.name}</p>}
                    </td>
                    <td className={clsx("px-4 py-2.5", item.from_location ? "font-mono text-slate-700" : "text-slate-400")}>{item.from_location ?? "Tanpa bin"}</td>
                    <td className="px-4 py-2.5">
                      {data.receiving ? (
                        <>
                          <SelectInput
                            className={clsx("form-input min-w-36", errors[`items.${item.id}.to_location_id`] && "form-input-error")}
                            value={row.loc}
                            aria-label="Ke bin"
                            onChange={(e) => setReceived((s) => ({ ...s, [item.id]: { ...s[item.id], loc: e.target.value } }))}
                          >
                            <option value="">{data.bin_required ? "Pilih bin…" : dest.stages_putaway ? "Tanpa saran" : "Tanpa bin"}</option>
                            {data.locations.map((l) => (
                              <option key={l.id} value={l.id}>
                                {l.code}
                              </option>
                            ))}
                          </SelectInput>
                          {errors[`items.${item.id}.to_location_id`] && <p className="mt-1 text-xs text-rose-600">{errors[`items.${item.id}.to_location_id`][0]}</p>}
                        </>
                      ) : (
                        <span className={clsx(item.to_location ? "font-mono text-slate-700" : "text-slate-400")}>{item.to_location ?? "Tanpa bin"}</span>
                      )}
                    </td>
                    <td className="px-4 py-2.5 text-right tabular-nums text-slate-700">
                      {num(item.qty)}
                      {item.unit && <span className="ml-1 text-xs text-slate-500">{item.unit}</span>}
                      {item.qty_label && <p className="text-xs text-slate-400">{item.qty_label}</p>}
                    </td>
                    <td className="px-4 py-2.5 text-right tabular-nums">
                      {data.receiving ? (
                        <>
                          {row.koli ? (
                            <div className="ml-auto inline-flex flex-col items-end gap-1 rounded-md border border-dashed border-violet-300 p-2" data-testid="receive-koli">
                              <div className="flex items-center gap-1 text-xs text-slate-500">
                                <label className="flex flex-col items-start">
                                  Koli
                                  <input type="number" min={0} className="form-input w-16 py-1 text-right" value={row.count} aria-label="Koli" onChange={(e) => patch(item.id, { count: e.target.value })} />
                                </label>
                                <span className="pt-4">×</span>
                                <label className="flex flex-col items-start">
                                  Isi per koli
                                  <input type="number" min={1} className="form-input w-20 py-1 text-right" value={row.per} aria-label="Isi per koli" onChange={(e) => patch(item.id, { per: e.target.value })} />
                                </label>
                                <span className="pt-4">+</span>
                                <label className="flex flex-col items-start">
                                  Pcs lepas
                                  <input type="number" min={0} className="form-input w-20 py-1 text-right" value={row.loose} aria-label="Pcs lepas" onChange={(e) => patch(item.id, { loose: e.target.value })} />
                                </label>
                              </div>
                              {dest.scans_cartons && int(row.count) > 0 && (
                                <div className="flex flex-col items-end gap-1">
                                  {Array.from({ length: Math.min(int(row.count), 200) }, (_, j) => (
                                    <input
                                      key={j}
                                      className={clsx("form-input w-44 py-1 font-mono text-xs", errors[`items.${item.id}.carton_codes.${j}`] && "form-input-error")}
                                      placeholder={`Scan QR koli ${j + 1} (kosong = kode otomatis)`}
                                      value={row.codes[j] ?? ""}
                                      aria-label={`Kode koli ${j + 1}`}
                                      onChange={(e) => {
                                        const codes = [...row.codes];
                                        codes[j] = e.target.value;
                                        patch(item.id, { codes });
                                      }}
                                    />
                                  ))}
                                </div>
                              )}
                              <p className={clsx("text-xs", koliTotal(row) > item.qty ? "text-rose-600" : "text-slate-600")}>
                                = <b>{num(koliTotal(row))}</b> pcs{koliTotal(row) > item.qty && ` (dikirim ${num(item.qty)})`} ·{" "}
                                <button type="button" className="text-brand-600 hover:underline" onClick={() => patch(item.id, { koli: false, qty: String(Math.min(item.qty, koliTotal(row))) })}>
                                  tanpa koli
                                </button>
                              </p>
                            </div>
                          ) : (
                            <>
                              <input
                                type="number"
                                min={0}
                                max={item.qty}
                                className={clsx("form-input ml-auto w-28 text-right", errors[`items.${item.id}.received_qty`] && "form-input-error")}
                                value={row.qty}
                                aria-label="Diterima"
                                onChange={(e) => patch(item.id, { qty: e.target.value })}
                              />
                              {dest.labels_cartons && !item.carton && (
                                <button
                                  type="button"
                                  className="mt-1 text-xs text-brand-600 hover:underline"
                                  data-testid="to-koli"
                                  onClick={() => {
                                    const per = item.per ?? 0;
                                    const qty = int(row.qty);
                                    patch(item.id, { koli: true, count: per > 0 ? String(Math.floor(qty / per)) : "1", per: per > 0 ? String(per) : String(qty), loose: per > 0 ? String(qty % per) : "0" });
                                  }}
                                >
                                  rinci koli
                                </button>
                              )}
                            </>
                          )}
                          {errors[`items.${item.id}.received_qty`] && <p className="mt-1 text-xs text-rose-600">{errors[`items.${item.id}.received_qty`][0]}</p>}
                          {Object.keys(errors)
                            .filter((k) => k.startsWith(`items.${item.id}.carton_`))
                            .slice(0, 1)
                            .map((k) => (
                              <p key={k} className="mt-1 text-xs text-rose-600">
                                {errors[k][0]}
                              </p>
                            ))}
                        </>
                      ) : item.received_qty !== null ? (
                        <>
                          <span className={clsx("font-medium", short ? "text-rose-600" : "text-slate-900")}>{num(item.received_qty)}</span>
                          {short && (
                            <p className="text-xs text-rose-600">
                              kurang {num(item.qty - item.received_qty!)}{" "}
                              {item.lost_url ? (
                                <a href={item.lost_url} className="text-brand-600 hover:text-brand-700">
                                  · tercatat hilang
                                </a>
                              ) : (
                                <span className="text-slate-500">· tercatat hilang</span>
                              )}
                            </p>
                          )}
                        </>
                      ) : (
                        <span className="text-slate-400">—</span>
                      )}
                    </td>
                    <td className="cell-wrap px-4 py-2.5 text-slate-600">{item.notes ?? "—"}</td>
                  </tr>
                );
              })}
            </tbody>
            <tfoot className="border-t border-slate-200 bg-slate-50 text-[13px]">
              <tr>
                <td colSpan={4} className="px-4 py-2 text-right text-slate-500">
                  Total
                </td>
                <td className="px-4 py-2 text-right font-semibold tabular-nums text-slate-900">{num(total)}</td>
                <td className="px-4 py-2 text-right font-medium tabular-nums text-slate-700">{data.receiving ? "" : t.received_at ? num(totalReceived) : "—"}</td>
                <td />
              </tr>
            </tfoot>
          </table>
        </div>
        {data.receiving && (
          <div className="flex justify-end border-t border-slate-100 px-5 py-3">
            <button type="button" className="btn-primary" disabled={busy} onClick={receive} data-testid="receive-button">
              <InboxArrowDownIcon className="size-5" /> {busy ? "Memproses..." : `Terima di ${t.to.code}`}
            </button>
          </div>
        )}
      </div>

      {data.putaway && <div id="putaway" />}
      {data.putaway && <ReceiptPutaway endpoint={`/api/inventory/transfers/${t.id}/putaway`} putaway={data.putaway} racks={data.racks} canPutaway={data.can.putaway} />}

      <ActivityHistory history={data.history} />

      {cancelOpen && (
        <div>
          <div className="fixed inset-0 z-[70] bg-black/40" onClick={() => !busy && setCancelOpen(false)} />
          <div className="fixed inset-0 z-[80] flex items-center justify-center p-4" onClick={() => !busy && setCancelOpen(false)}>
            <div role="dialog" aria-modal="true" data-testid="cancel-modal" className="w-full max-w-md rounded-xl border border-slate-200 bg-white p-6 shadow-xl" onClick={(e) => e.stopPropagation()}>
              <h3 className="text-base font-semibold text-slate-900">Batalkan {t.number}?</h3>
              <p className="mt-1 text-sm text-slate-600">Stok yang sedang dalam perjalanan dikembalikan ke bin asal di {t.from.code}. Transfer yang dibatalkan tidak bisa diaktifkan lagi.</p>
              <label htmlFor="cancel_reason" className="form-label mt-3">
                Alasan (opsional)
              </label>
              <input id="cancel_reason" value={reason} onChange={(e) => setReason(e.target.value)} maxLength={255} className="form-input" placeholder="cth. Truk batal berangkat" autoFocus />
              {errors.cancel_reason && <p className="mt-1 text-xs text-rose-600">{errors.cancel_reason[0]}</p>}
              <div className="mt-5 flex justify-end gap-2">
                <button type="button" className="btn-secondary" disabled={busy} onClick={() => setCancelOpen(false)}>
                  Kembali
                </button>
                <button type="button" className="btn-danger" disabled={busy} onClick={() => send(`/api/inventory/transfers/${t.id}/cancel`, { cancel_reason: reason })}>
                  {busy ? "Memproses..." : "Batalkan Transfer"}
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </>
  );
}
