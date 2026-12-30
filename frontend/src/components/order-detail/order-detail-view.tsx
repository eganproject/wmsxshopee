"use client";

import { useCallback, useState, useTransition } from "react";
import { useRouter } from "@/lib/use-router";
import { ArrowUpTrayIcon, InformationCircleIcon, ShoppingCartIcon } from "@heroicons/react/24/outline";
import type { OrderActionResult, OrderDetail } from "@/lib/types";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { useToast } from "@/components/ui/toast";
import { ConfirmDialog, type ConfirmOptions } from "@/components/ui/confirm-dialog";
import { HeaderActions, type HeaderCommand } from "./header-actions";
import { DetailBanners, PackedHint } from "./detail-banners";
import { SkuMappingCard } from "./sku-mapping-card";
import { Steps } from "./steps";
import { ShipmentCard } from "./shipment-card";
import { InfoGrid } from "./info-grid";
import { ItemsTable } from "./items-table";
import { ShipForm, type ShipPayload } from "./ship-form";
import { ShopeeIncomeCard, TiktokPaymentCard } from "./income-cards";
import { ReturnsCard } from "./returns-card";
import { ActivityHistory } from "./activity-history";
import { CancelModal } from "./cancel-modal";

type Pending = { options: ConfirmOptions; run: () => Promise<OrderActionResult> };

/** Halaman detail pesanan: tombol aksi, peringatan, langkah status, kartu pengiriman, info, barang, pendapatan, retur, riwayat. */
export function OrderDetailView({ data }: { data: OrderDetail }) {
  const router = useRouter();
  const toast = useToast();
  const [pending, setPending] = useState<Pending | null>(null);
  const [cancelOpen, setCancelOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [shipErrors, setShipErrors] = useState<Record<string, string[]>>({});
  const [, startTransition] = useTransition();

  const { order, actions, banners } = data;
  const closeCancel = useCallback(() => !busy && setCancelOpen(false), [busy]);
  const cancelPending = useCallback(() => !busy && setPending(null), [busy]);

  /** Jalankan aksi: tampilkan hasilnya, lalu muat ulang data atau pindah halaman bila diminta server. */
  const run = async (action: () => Promise<OrderActionResult>, onValidation?: (errors: Record<string, string[]>) => void): Promise<boolean> => {
    setBusy(true);
    try {
      const result = await action();
      toast.push(result.type, result.message, Object.keys(result.failures ?? {}).length ? result.failures : undefined);
      if (result.redirect) {
        window.location.href = result.redirect;
      } else {
        startTransition(() => router.refresh());
      }

      return true;
    } catch (err) {
      if (err instanceof ClientApiError && err.status === 422 && onValidation) onValidation(err.errors);
      toast.push("error", err instanceof Error ? err.message : "Aksi gagal.");

      return false;
    } finally {
      setBusy(false);
    }
  };

  const runPending = async () => {
    if (!pending) return;
    await run(pending.run);
    setPending(null);
  };

  const post = (url: string, json?: unknown) => () => clientApi<OrderActionResult>(url, { method: "POST", json });

  const onCommand = (command: HeaderCommand) => {
    switch (command) {
      case "resync":
        if (!actions.resync) return;
        setPending({ options: { title: "Sinkronkan ulang pesanan?", message: actions.resync.confirm, confirmText: "Sinkronkan" }, run: post(actions.resync.url) });
        break;
      case "cancel":
        setCancelOpen(true);
        break;
      case "delete":
        if (!actions.delete) return;
        setPending({
          options: { title: "Hapus draft?", message: `Draft ${order.number} akan dihapus permanen.`, confirmText: "Hapus", variant: "danger" },
          run: () => clientApi<OrderActionResult>(actions.delete!, { method: "DELETE" }),
        });
        break;
      case "confirm":
        if (!actions.confirm) return;
        setPending({
          options: { title: "Konfirmasi pesanan?", message: "Stok di gudang akan dicadangkan untuk pesanan ini dan dokumen tidak bisa diubah lagi.", confirmText: "Konfirmasi" },
          run: post(actions.confirm),
        });
        break;
      case "reopen":
        if (!actions.reopen) return;
        setPending({
          options: { title: "Kembalikan ke draft?", message: "Cadangan stok dan hasil picking dilepas supaya pesanan bisa diubah. Konfirmasi ulang setelah selesai.", confirmText: "Kembalikan" },
          run: post(actions.reopen),
        });
        break;
      case "hand_to_customer":
        if (actions.next?.kind !== "hand_to_customer") return;
        setPending({ options: { title: "Serahkan ke pembeli?", message: actions.next.confirm, confirmText: "Serahkan" }, run: post(actions.next.url) });
        break;
    }
  };

  const onCancelSubmit = async (reason: string) => {
    if (!actions.cancel) return;
    const ok = await run(post(actions.cancel, { cancel_reason: reason || null }));
    if (ok) setCancelOpen(false);
  };

  const onQcSkipCheck = async (note: string) => {
    if (!banners.qc_skip?.check_url) return;
    await run(post(banners.qc_skip.check_url, { qc_skip_note: note || null }));
  };

  const onShip = (payload: ShipPayload) => {
    if (!data.ship_form) return;
    const url = data.ship_form.url;
    setShipErrors({});
    setPending({
      options: {
        title: `Kirim pesanan ${order.number}?`,
        message: "Stok keluar dari bin hasil picking dan status pesanan menjadi Dikirim. Pastikan kurir dan nomor resi sudah benar.",
        confirmText: "Kirim",
      },
      run: () =>
        clientApi<OrderActionResult>(url, { method: "POST", json: { courier_id: payload.courier_id || null, courier_service: payload.courier_service || null, tracking_number: payload.tracking_number } }).catch((err) => {
          if (err instanceof ClientApiError && err.status === 422) setShipErrors(err.errors);
          throw err;
        }),
    });
  };

  const onMap = (mappingId: number, target: string) => {
    if (!data.sku_mapping) return;
    void run(post(data.sku_mapping.map_url, { mapping_id: mappingId, target }));
  };

  const Icon = order.is_outbound ? ArrowUpTrayIcon : ShoppingCartIcon;

  return (
    <>
      <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div className="flex items-start gap-3">
          <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-700">
            <Icon className="size-5" />
          </span>
          <div>
            <h1 className="font-mono text-xl font-semibold text-slate-900" data-testid="order-number">
              {order.number}
            </h1>
            <p className="mt-0.5 text-sm text-slate-500">{order.description}</p>
          </div>
        </div>
        <HeaderActions data={data} onCommand={onCommand} busy={busy} />
      </div>

      <DetailBanners banners={banners} onQcSkipCheck={onQcSkipCheck} busy={busy} />
      {data.sku_mapping && <SkuMappingCard mapping={data.sku_mapping} busy={busy} onMap={onMap} />}
      {data.steps && <Steps steps={data.steps} />}
      {data.shipment && <ShipmentCard shipment={data.shipment} />}
      <InfoGrid data={data} />
      {banners.packed && <PackedHint handoverUrl={banners.packed.handover_url} />}
      {data.ship_form && <ShipForm key={order.status} form={data.ship_form} errors={shipErrors} busy={busy} onSubmit={onShip} />}
      <ItemsTable items={data.items} />
      {data.shopee_income && <ShopeeIncomeCard income={data.shopee_income} />}
      {data.tiktok_payment && <TiktokPaymentCard payment={data.tiktok_payment} />}

      <p className="mt-4 flex items-center gap-1.5 text-xs text-slate-500" data-testid="order-hint">
        <InformationCircleIcon className="size-4 shrink-0" /> {data.hint}
      </p>

      {data.returns.length > 0 && <ReturnsCard returns={data.returns} />}
      <ActivityHistory history={data.history} />

      <ConfirmDialog options={pending?.options ?? null} onConfirm={runPending} onCancel={cancelPending} busy={busy} />
      <CancelModal number={order.number} open={cancelOpen} busy={busy} onClose={closeCancel} onSubmit={onCancelSubmit} />
    </>
  );
}
