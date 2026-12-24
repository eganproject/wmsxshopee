"use client";

import { useState } from "react";
import { PaperAirplaneIcon, QrCodeIcon, TruckIcon } from "@heroicons/react/24/outline";
import type { OrderDetail } from "@/lib/types";
import { SelectInput } from "@/components/ui/select-input";

export type ShipPayload = { courier_id: string; courier_service: string; tracking_number: string };

type Props = {
  form: NonNullable<OrderDetail["ship_form"]>;
  errors: Record<string, string[]>;
  busy: boolean;
  onSubmit: (payload: ShipPayload) => void;
};

/** Form "Kirim tanpa Serah Terima": cadangan bila scan resi tidak bisa dipakai. */
export function ShipForm({ form, errors, busy, onSubmit }: Props) {
  const [courierId, setCourierId] = useState(form.courier_id ? String(form.courier_id) : "");
  const [service, setService] = useState(form.courier_service ?? "");
  const [tracking, setTracking] = useState(form.tracking_number ?? "");

  const error = (field: string) => errors[field]?.[0];

  return (
    <form
      className="card mb-6"
      data-testid="ship-form"
      onSubmit={(e) => {
        e.preventDefault();
        onSubmit({ courier_id: courierId, courier_service: service, tracking_number: tracking });
      }}
    >
      <div className="border-b border-slate-100 px-5 py-3">
        <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
          <TruckIcon className="size-5 text-slate-400" /> Kirim tanpa Serah Terima
        </h2>
        <p className="mt-0.5 text-sm text-slate-500">Cadangan bila scan tidak bisa dipakai. Isi kurir dan nomor resi; stok keluar dari bin hasil picking.</p>
      </div>
      <div className="grid gap-x-6 gap-y-4 p-5 sm:grid-cols-4">
        <div>
          <label htmlFor="ship-courier" className="form-label">
            Kurir <span className="text-rose-500">*</span>
          </label>
          <SelectInput id="ship-courier" className="form-input" value={courierId} onChange={(e) => setCourierId(e.target.value)} required>
            <option value="">Pilih kurir</option>
            {form.couriers.map((courier) => (
              <option key={courier.id} value={courier.id}>
                {courier.name}
              </option>
            ))}
          </SelectInput>
          {error("courier_id") && <p className="mt-1 text-xs text-rose-600">{error("courier_id")}</p>}
        </div>
        <div>
          <label htmlFor="ship-service" className="form-label">
            Layanan
          </label>
          <input id="ship-service" className="form-input" value={service} onChange={(e) => setService(e.target.value)} placeholder="cth. REG" maxLength={50} />
          {error("courier_service") && <p className="mt-1 text-xs text-rose-600">{error("courier_service")}</p>}
        </div>
        <div>
          <label htmlFor="ship-tracking" className="form-label">
            Nomor Resi <span className="text-rose-500">*</span>
          </label>
          <div className="relative">
            <QrCodeIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
            <input
              id="ship-tracking"
              className="form-input pl-8"
              value={tracking}
              onChange={(e) => setTracking(e.target.value)}
              placeholder="Scan atau ketik resi"
              title="Nomor resi dari kurir. Scan barcode di label atau ketik manual."
              maxLength={100}
              required
            />
          </div>
          {error("tracking_number") && <p className="mt-1 text-xs text-rose-600">{error("tracking_number")}</p>}
        </div>
        <div className="flex items-end">
          <button type="submit" className="btn-primary w-full justify-center" disabled={busy}>
            <PaperAirplaneIcon className="size-5" /> Kirim
          </button>
        </div>
      </div>
    </form>
  );
}
