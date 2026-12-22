"use client";

import clsx from "clsx";
import {
  ArrowLeftIcon,
  ArrowPathIcon,
  ArrowUturnLeftIcon,
  CheckIcon,
  HandRaisedIcon,
  PaperAirplaneIcon,
  PencilSquareIcon,
  PrinterIcon,
  TrashIcon,
  TruckIcon,
  ViewfinderCircleIcon,
  XCircleIcon,
} from "@heroicons/react/24/outline";
import type { OrderDetail } from "@/lib/types";

export type HeaderCommand = "resync" | "cancel" | "delete" | "confirm" | "reopen" | "hand_to_customer";

/** Tombol di kepala halaman detail, urutannya sama dengan show.blade.php. */
export function HeaderActions({ data, onCommand, busy }: { data: OrderDetail; onCommand: (command: HeaderCommand) => void; busy: boolean }) {
  const { actions, order } = data;
  const next = actions.next;

  return (
    <div className="flex flex-wrap items-center gap-2">
      <a href={order.list_url} className="btn-secondary">
        <ArrowLeftIcon className="size-5" /> Kembali
      </a>
      {actions.resync && (
        <button type="button" className="btn-secondary" onClick={() => onCommand("resync")} disabled={busy}>
          <ArrowPathIcon className="size-5" /> Sinkronkan ulang
        </button>
      )}
      {actions.cancel && (
        <button type="button" className="btn-secondary hover:text-rose-600" onClick={() => onCommand("cancel")} disabled={busy}>
          <XCircleIcon className="size-5" /> Batalkan
        </button>
      )}
      {actions.delete && (
        <button type="button" className="btn-secondary hover:text-rose-600" onClick={() => onCommand("delete")} disabled={busy}>
          <TrashIcon className="size-5" /> Hapus
        </button>
      )}
      {actions.edit && (
        <a href={actions.edit} className="btn-secondary">
          <PencilSquareIcon className="size-5" /> Edit
        </a>
      )}
      {actions.confirm && (
        <button type="button" className="btn-primary" onClick={() => onCommand("confirm")} disabled={busy}>
          <CheckIcon className="size-5" /> Konfirmasi
        </button>
      )}
      {actions.reopen && (
        <button type="button" className="btn-secondary" onClick={() => onCommand("reopen")} disabled={busy}>
          <ArrowUturnLeftIcon className="size-5" /> Ke Draft
        </button>
      )}
      {actions.pick_list && (
        <a href={actions.pick_list} target="_blank" rel="noreferrer" className="btn-secondary">
          <PrinterIcon className="size-5" /> Picking List
        </a>
      )}
      {actions.shipping_label && (
        <a href={actions.shipping_label} target="_blank" rel="noreferrer" className="btn-secondary">
          <PrinterIcon className="size-5" /> Cetak Resi
        </a>
      )}
      {actions.shipment && (
        <a href={actions.shipment.url} className={clsx(actions.shipment.primary ? "btn-primary" : "btn-secondary")}>
          <TruckIcon className="size-5" /> {actions.shipment.label}
        </a>
      )}
      {next?.kind === "picking" && (
        <a href={next.url} className="btn-primary">
          <HandRaisedIcon className="size-5" /> {next.label}
        </a>
      )}
      {next?.kind === "qc" && (
        <a href={next.url} className="btn-primary">
          <ViewfinderCircleIcon className="size-5" /> {next.label}
        </a>
      )}
      {next?.kind === "handover" && (
        <a href={next.url} className="btn-primary">
          <PaperAirplaneIcon className="size-5" /> {next.label}
        </a>
      )}
      {next?.kind === "hand_to_customer" && (
        <button type="button" className="btn-primary" onClick={() => onCommand("hand_to_customer")} disabled={busy}>
          <HandRaisedIcon className="size-5" /> {next.label}
        </button>
      )}
      {actions.return_create && (
        <a href={actions.return_create} className="btn-secondary">
          <ArrowUturnLeftIcon className="size-5" /> Buat Retur
        </a>
      )}
    </div>
  );
}
