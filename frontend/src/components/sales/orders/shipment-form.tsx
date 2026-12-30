"use client";

import { useState } from "react";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import { ArrowLeftIcon, ArrowPathIcon, BuildingStorefrontIcon, CheckIcon, ExclamationTriangleIcon, MapPinIcon, QrCodeIcon, TruckIcon } from "@heroicons/react/24/outline";
import type { MasterResult, ShipmentForm } from "@/lib/types";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { useToast } from "@/components/ui/toast";
import { AppLink, appHref } from "@/components/ui/app-link";
import { Hint } from "@/components/ui/hint";
import { SalesPageHead } from "@/components/sales/sales-page";
import { SelectInput } from "@/components/ui/select-input";
import { DateInput } from "@/components/ui/date-input";

const ICONS = { "heroicon-o-truck": TruckIcon, "heroicon-o-building-storefront": BuildingStorefrontIcon, "heroicon-o-qr-code": QrCodeIcon } as const;

function FieldError({ message }: { message?: string }) {
  return message ? <p className="mt-1 text-xs text-rose-600">{message}</p> : null;
}

function Section({ title, description, children, hidden }: { title: string; description?: string; children: React.ReactNode; hidden?: boolean }) {
  return (
    <div className={clsx("card", hidden && "hidden")}>
      <div className="border-b border-slate-100 px-5 py-3">
        <h2 className="text-base font-semibold text-slate-900">{title}</h2>
        {description && <p className="mt-0.5 text-sm text-slate-500">{description}</p>}
      </div>
      {children}
    </div>
  );
}

/**
 * Atur Pengiriman (port sales/orders/shipment.blade.php): pickup / drop off. Pesanan Shopee & TikTok
 * diatur lewat API logistik platform (alamat, jadwal, cabang, resi sendiri); pesanan manual cukup dicatat.
 */
export function ShipmentFormView({ data }: { data: ShipmentForm }) {
  const router = useRouter();
  const toast = useToast();
  const { order, record, shopee, tiktok } = data;
  const marketplace = order.platform !== null;
  const addresses = shopee?.pickup?.addresses ?? [];
  const firstAddress = addresses[0];
  const firstSlot = firstAddress?.slots.find((s) => s.recommended) ?? firstAddress?.slots[0];
  const needs = (method: "pickup" | "dropoff", field: string) => (shopee?.[method]?.needs ?? []).includes(field);
  const hasShopeeSlots = addresses.some((a) => a.slots.length > 0);

  const [method, setMethod] = useState(data.default_method ?? "");
  const [addressId, setAddressId] = useState(firstAddress?.address_id ?? "");
  const [slotId, setSlotId] = useState(firstSlot?.pickup_time_id ?? "");
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [busy, setBusy] = useState(false);
  const err = (key: string) => errors[key]?.[0];
  const slots = addresses.find((a) => a.address_id === addressId)?.slots ?? [];

  const pickAddress = (id: string) => {
    setAddressId(id);
    const list = addresses.find((a) => a.address_id === id)?.slots ?? [];
    const slot = list.find((s) => s.recommended) ?? list[0];
    setSlotId(slot?.pickup_time_id ?? "");
  };

  const submit = async (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    setBusy(true);
    setErrors({});
    try {
      // Kolom yang tidak berlaku untuk cara kirim terpilih dinonaktifkan, jadi tidak ikut terkirim (seperti Blade).
      const result = await clientApi<MasterResult>(data.urls.save, { method: "POST", body: new FormData(e.currentTarget) });
      toast.push(result.type, result.message);
      if (result.type === "error") return;
      if (result.redirect) router.push(appHref(result.redirect) ?? result.redirect);
    } catch (e) {
      if (e instanceof ClientApiError && e.status === 422) setErrors(e.errors);
      else toast.push("error", e instanceof Error ? e.message : "Gagal mengatur pengiriman.");
    } finally {
      setBusy(false);
    }
  };

  const messages = [...new Set(Object.values(errors).flat())];
  const methodName = marketplace ? "method" : "shipping_method";

  return (
    <>
      <SalesPageHead
        title={`Atur Pengiriman ${order.number}`}
        description={
          marketplace
            ? `Pilih pickup atau drop off. Pengiriman diatur langsung di ${order.platform_name} dan resi terisi otomatis.`
            : "Catat apakah paket dijemput kurir atau diantar ke cabang / agen kurir."
        }
        icon={TruckIcon}
        crumbs={[
          { label: "Pesanan", href: "/pesanan" },
          { label: order.number, href: order.url },
        ]}
        current="Atur Pengiriman"
      >
        <AppLink href={order.url} className="btn-secondary">
          <ArrowLeftIcon className="size-5" /> Kembali
        </AppLink>
      </SalesPageHead>

      <div className="card mb-6 grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4" data-testid="shipment-summary">
        <div>
          <p className="text-xs text-slate-500">Pembeli</p>
          <p className="mt-1 text-sm font-medium text-slate-900">{order.customer_name}</p>
          {order.customer_phone && <p className="text-xs text-slate-500">{order.customer_phone}</p>}
        </div>
        <div className="lg:col-span-2">
          <p className="text-xs text-slate-500">Alamat Kirim</p>
          <p className="mt-1 text-sm whitespace-pre-line text-slate-700">{order.shipping_address ?? "—"}</p>
        </div>
        <div>
          <p className="text-xs text-slate-500">Kurir</p>
          <p className="mt-1 text-sm font-medium text-slate-900">{order.courier ?? "—"}</p>
          {order.ship_by && <p className={clsx("text-xs", order.ship_by.urgent ? "font-medium text-rose-600" : "text-slate-500")}>{order.ship_by.label}</p>}
        </div>
      </div>

      {marketplace && data.error ? (
        <div className="mb-6 flex items-start gap-3 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700" data-testid="platform-error">
          <ExclamationTriangleIcon className="mt-0.5 size-5 shrink-0" />
          <div>
            <p className="font-medium">Pilihan pengiriman tidak bisa diambil dari {order.platform_name}.</p>
            <p className="mt-0.5">{data.error}</p>
            <button type="button" onClick={() => router.refresh()} className="mt-2 inline-flex items-center gap-1 font-medium underline">
              <ArrowPathIcon className="size-4" /> Coba lagi
            </button>
          </div>
        </div>
      ) : data.methods.length === 0 ? (
        <div className="card p-8 text-center text-sm text-slate-500">{order.platform_name} tidak menyediakan pilihan pengiriman untuk pesanan ini.</div>
      ) : (
        <form onSubmit={submit} className="max-w-4xl space-y-6" noValidate data-testid="shipment-form">
          {messages.length > 0 && (
            <div role="alert" className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
              <p className="flex items-center gap-1.5 font-medium">
                <ExclamationTriangleIcon className="size-4" /> Periksa lagi isian berikut:
              </p>
              <ul className="mt-1 list-inside list-disc space-y-0.5">
                {messages.map((m) => (
                  <li key={m}>{m}</li>
                ))}
              </ul>
            </div>
          )}

          <div className="card">
            <div className="border-b border-slate-100 px-5 py-3">
              <h2 className="text-base font-semibold text-slate-900">
                Cara{" "}
                <span className="whitespace-nowrap">
                  Kirim <Hint text="Pickup: kurir menjemput paket di gudang. Drop Off: paket diantar ke cabang / agen kurir. Pilihan untuk Shopee / TikTok mengikuti yang tersedia di toko." />
                </span>
              </h2>
            </div>
            <div className={clsx("grid gap-3 p-5", data.methods.length === 2 && "sm:grid-cols-2", data.methods.length > 2 && "sm:grid-cols-3")}>
              {data.methods.map((meta) => {
                const Icon = ICONS[meta.icon as keyof typeof ICONS] ?? TruckIcon;
                const active = method === meta.value;
                return (
                  <label
                    key={meta.value}
                    className={clsx("flex cursor-pointer items-start gap-3 rounded-lg border p-3", active ? "border-slate-900 bg-slate-50" : "border-slate-200 hover:bg-slate-50")}
                    data-testid={`method-${meta.value}`}
                  >
                    <input type="radio" name={methodName} value={meta.value} checked={active} onChange={() => setMethod(meta.value)} className="mt-1" />
                    <Icon className="mt-0.5 size-5 shrink-0 text-slate-400" />
                    <span>
                      <span className="block font-medium text-slate-900">{meta.label}</span>
                      <span className="block text-xs text-slate-500">{meta.description}</span>
                    </span>
                  </label>
                );
              })}
            </div>
            <FieldError message={err(methodName)} />
          </div>

          {tiktok && (
            <>
              {tiktok.pickup && (
                <Section title="Jadwal Pickup" description="Kurir TikTok menjemput di alamat pickup toko (diatur di TikTok Shop Seller Center)." hidden={method !== "pickup"}>
                  <div className="p-5">
                    {tiktok.pickup.slots.length > 0 ? (
                      <>
                        <label htmlFor="pickup_slot" className="form-label">
                          Jadwal Pickup <span className="text-rose-500">*</span> <Hint text="Slot waktu jemput yang disediakan marketplace untuk toko ini. Siapkan paket sebelum jam tersebut." />
                        </label>
                        <SelectInput id="pickup_slot" name="pickup_slot" className="form-input sm:max-w-md" defaultValue={tiktok.pickup.slots[0]?.value} disabled={method !== "pickup"}>
                          {tiktok.pickup.slots.map((slot) => (
                            <option key={slot.value} value={slot.value}>
                              {slot.label}
                            </option>
                          ))}
                        </SelectInput>
                        <FieldError message={err("pickup_slot")} />
                      </>
                    ) : (
                      <p className="text-sm text-slate-600">TikTok tidak mengirim pilihan jam pickup untuk paket ini; kurir menjemput sesuai jadwal dari TikTok.</p>
                    )}
                  </div>
                </Section>
              )}
              {tiktok.dropoff && (
                <Section title="Drop Off" description="Setelah diatur, antar paket ke titik drop off kurir dan tunjukkan label resi." hidden={method !== "dropoff"}>
                  <div className="p-5 text-sm text-slate-600">
                    {tiktok.dropoff.url ? (
                      <a href={tiktok.dropoff.url} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 font-medium text-brand-600 hover:underline">
                        <MapPinIcon className="size-4" /> Lihat titik drop off terdekat
                      </a>
                    ) : (
                      "Tidak perlu isian tambahan."
                    )}
                  </div>
                </Section>
              )}
            </>
          )}

          {shopee && (
            <>
              {shopee.pickup && (
                <Section title="Alamat & Jadwal Pickup" description="Alamat diambil dari pengaturan alamat toko di Shopee Seller Centre." hidden={method !== "pickup"}>
                  <div className="space-y-5 p-5">
                    <div className="space-y-2" data-testid="pickup-addresses">
                      {addresses.length === 0 && <p className="text-sm text-slate-500">Belum ada alamat pickup. Tambahkan alamat di Shopee Seller Centre › Pengaturan Alamat.</p>}
                      {addresses.map((address) => (
                        <label
                          key={address.address_id}
                          className={clsx(
                            "flex cursor-pointer items-start gap-3 rounded-lg border p-3",
                            addressId === address.address_id ? "border-slate-900 bg-slate-50" : "border-slate-200 hover:bg-slate-50",
                          )}
                        >
                          <input
                            type="radio"
                            name="address_id"
                            value={address.address_id}
                            checked={addressId === address.address_id}
                            onChange={() => pickAddress(address.address_id)}
                            className="mt-1"
                            disabled={method !== "pickup"}
                          />
                          <span className="text-sm text-slate-700">
                            {address.label}
                            {address.flags.includes("pickup_address") && <span className="ml-1 rounded-full bg-sky-50 px-2 py-0.5 text-[11px] font-medium text-sky-700">Alamat pickup</span>}
                            {address.flags.includes("default_address") && <span className="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600">Default</span>}
                          </span>
                        </label>
                      ))}
                      <FieldError message={err("address_id")} />
                    </div>

                    {needs("pickup", "pickup_time_id") || hasShopeeSlots ? (
                      slots.length > 0 ? (
                        <div>
                          <label htmlFor="pickup_time_id" className="form-label">
                            Jadwal Pickup {needs("pickup", "pickup_time_id") && <span className="text-rose-500">*</span>}{" "}
                            <Hint text="Slot waktu jemput yang disediakan Shopee untuk alamat pickup toko. Siapkan paket sebelum jam tersebut." />
                          </label>
                          <SelectInput
                            id="pickup_time_id"
                            name="pickup_time_id"
                            className="form-input sm:max-w-md"
                            value={slotId}
                            onChange={(e) => setSlotId(e.target.value)}
                            disabled={method !== "pickup"}
                          >
                            {!needs("pickup", "pickup_time_id") && <option value="">Ikuti jadwal Shopee</option>}
                            {slots.map((slot) => (
                              <option key={slot.pickup_time_id} value={slot.pickup_time_id}>
                                {slot.label}
                                {slot.recommended ? " (disarankan)" : ""}
                              </option>
                            ))}
                          </SelectInput>
                          <FieldError message={err("pickup_time_id")} />
                        </div>
                      ) : (
                        <p className="text-sm text-slate-600">
                          Shopee tidak mengirim pilihan jam pickup untuk alamat ini. Coba pilih alamat yang bertanda &quot;Alamat pickup&quot;, atau kurir menjemput sesuai jadwal Shopee.
                        </p>
                      )
                    ) : (
                      <p className="text-sm text-slate-600">Shopee tidak meminta jadwal pickup untuk kurir ini; kurir menjemput sesuai jadwal dari Shopee.</p>
                    )}

                    {needs("pickup", "tracking_number") && (
                      <div className="sm:max-w-md">
                        <label htmlFor="tracking_pickup" className="form-label">
                          Nomor Resi <span className="text-rose-500">*</span>{" "}
                          <Hint text="Nomor resi dari kurir. Scan barcode di label kurir atau ketik manual. Resi ini yang nanti di-scan saat serah terima." />
                        </label>
                        <input id="tracking_pickup" name="tracking_number" className="form-input" maxLength={100} disabled={method !== "pickup"} />
                        <FieldError message={err("tracking_number")} />
                      </div>
                    )}
                  </div>
                </Section>
              )}

              {shopee.dropoff && (
                <Section title="Drop Off" description="Setelah diatur, antar paket ke cabang / agen kurir dan tunjukkan label resi." hidden={method !== "dropoff"}>
                  <div className="grid gap-x-6 gap-y-4 p-5 sm:grid-cols-2">
                    {needs("dropoff", "branch_id") && (
                      <div className="sm:col-span-2">
                        <label htmlFor="branch_id" className="form-label">
                          Cabang Drop Off <span className="text-rose-500">*</span> <Hint text="Cabang / agen kurir tempat paket akan diantar." />
                        </label>
                        <SelectInput id="branch_id" name="branch_id" className="form-input" defaultValue="" disabled={method !== "dropoff"}>
                          <option value="">Pilih cabang</option>
                          {shopee.dropoff.branches.map((b) => (
                            <option key={b.value} value={b.value}>
                              {b.label}
                            </option>
                          ))}
                        </SelectInput>
                        <FieldError message={err("branch_id")} />
                      </div>
                    )}
                    {needs("dropoff", "slug") && (
                      <div>
                        <label htmlFor="slug" className="form-label">
                          Kurir <span className="text-rose-500">*</span>
                        </label>
                        <SelectInput id="slug" name="slug" className="form-input" defaultValue="" disabled={method !== "dropoff"}>
                          <option value="">Pilih kurir</option>
                          {shopee.dropoff.slugs.map((s) => (
                            <option key={s.value} value={s.value}>
                              {s.label}
                            </option>
                          ))}
                        </SelectInput>
                        <FieldError message={err("slug")} />
                      </div>
                    )}
                    {needs("dropoff", "sender_real_name") && (
                      <div>
                        <label htmlFor="sender_real_name" className="form-label">
                          Nama Pengantar <span className="text-rose-500">*</span> <Hint text="Nama orang yang mengantar paket ke cabang. Diminta oleh kurir sebagai data pengirim." />
                        </label>
                        <input id="sender_real_name" name="sender_real_name" className="form-input" maxLength={100} defaultValue={record.sender_real_name ?? ""} disabled={method !== "dropoff"} />
                        <FieldError message={err("sender_real_name")} />
                      </div>
                    )}
                    {needs("dropoff", "tracking_number") && (
                      <div>
                        <label htmlFor="tracking_dropoff" className="form-label">
                          Nomor Resi <span className="text-rose-500">*</span>{" "}
                          <Hint text="Nomor resi dari kurir. Scan barcode di label kurir atau ketik manual. Resi ini yang nanti di-scan saat serah terima." />
                        </label>
                        <input id="tracking_dropoff" name="tracking_number" className="form-input" maxLength={100} disabled={method !== "dropoff"} />
                        <FieldError message={err("tracking_number")} />
                      </div>
                    )}
                    {!["branch_id", "slug", "sender_real_name", "tracking_number"].some((f) => needs("dropoff", f)) && (
                      <p className="text-sm text-slate-600 sm:col-span-2">Tidak perlu isian tambahan. Paket bisa diantar ke cabang / agen kurir mana saja.</p>
                    )}
                  </div>
                </Section>
              )}

              {shopee.non_integrated && (
                <div className={clsx("card", method !== "non_integrated" && "hidden")}>
                  <div className="grid gap-x-6 gap-y-4 p-5 sm:grid-cols-2">
                    <div>
                      <label htmlFor="tracking_manual" className="form-label">
                        Nomor Resi <span className="text-rose-500">*</span> <Hint text="Kurir di luar integrasi marketplace: isi resi dari kurir supaya marketplace bisa melacak paket." />
                      </label>
                      <input id="tracking_manual" name="tracking_number" className="form-input" maxLength={100} disabled={method !== "non_integrated"} />
                      <FieldError message={err("tracking_number")} />
                    </div>
                  </div>
                </div>
              )}
            </>
          )}

          {!marketplace && (
            <Section title={method === "pickup" ? "Jadwal Pickup" : "Lokasi Drop Off"}>
              <div className="grid gap-x-6 gap-y-4 p-5 sm:grid-cols-2">
                <div className={clsx("space-y-4 sm:col-span-2", method !== "pickup" && "hidden")}>
                  <div className="sm:max-w-xs">
                    <label htmlFor="pickup_at" className="form-label">
                      Jadwal Jemput <span className="text-rose-500">*</span> <Hint text="Perkiraan waktu kurir datang menjemput. Tampil di daftar pesanan sebagai pengingat." />
                    </label>
                    <DateInput
                      id="pickup_at"
                      name="pickup_at"
                      type="datetime-local"
                      className={clsx("form-input", err("pickup_at") && "form-input-error")}
                      defaultValue={record.pickup_at}
                      disabled={method !== "pickup"}
                    />
                    <FieldError message={err("pickup_at")} />
                  </div>
                  <div>
                    <label htmlFor="pickup_address" className="form-label">
                      Alamat Pickup
                    </label>
                    <textarea id="pickup_address" name="pickup_address" rows={2} className="form-input" defaultValue={record.pickup_address} disabled={method !== "pickup"} />
                    {err("pickup_address") ? <FieldError message={err("pickup_address")} /> : <p className="mt-1 text-xs text-slate-400">Default: alamat gudang pengirim.</p>}
                  </div>
                </div>
                <div className={clsx("sm:col-span-2", method !== "dropoff" && "hidden")}>
                  <label htmlFor="dropoff_point" className="form-label">
                    Cabang / Agen Kurir <span className="text-rose-500">*</span> <Hint text="Nama atau alamat cabang / agen tempat paket diantar." />
                  </label>
                  <input
                    id="dropoff_point"
                    name="dropoff_point"
                    className={clsx("form-input", err("dropoff_point") && "form-input-error")}
                    maxLength={255}
                    defaultValue={record.dropoff_point ?? ""}
                    placeholder="cth. Agen JNE Jl. Merdeka"
                    disabled={method !== "dropoff"}
                  />
                  <FieldError message={err("dropoff_point")} />
                </div>
                <div>
                  <label htmlFor="courier_id" className="form-label">
                    Kurir
                  </label>
                  <SelectInput id="courier_id" name="courier_id" className="form-input" defaultValue={record.courier_id ?? ""}>
                    <option value="">Pilih kurir</option>
                    {data.couriers.map((c) => (
                      <option key={c.id} value={c.id}>
                        {c.name}
                      </option>
                    ))}
                  </SelectInput>
                  <FieldError message={err("courier_id")} />
                </div>
                <div>
                  <label htmlFor="courier_service" className="form-label">
                    Layanan
                  </label>
                  <input id="courier_service" name="courier_service" className="form-input" defaultValue={record.courier_service ?? ""} placeholder="cth. REG" maxLength={50} />
                  <FieldError message={err("courier_service")} />
                </div>
                <div>
                  <label htmlFor="tracking_number" className="form-label">
                    Nomor Resi <Hint text="Nomor resi dari kurir. Boleh dikosongkan dulu dan diisi saat kirim." />
                  </label>
                  <div className="relative">
                    <QrCodeIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
                    <input
                      id="tracking_number"
                      name="tracking_number"
                      className={clsx("form-input pl-8", err("tracking_number") && "form-input-error")}
                      defaultValue={record.tracking_number ?? ""}
                      maxLength={100}
                    />
                  </div>
                  {err("tracking_number") ? <FieldError message={err("tracking_number")} /> : <p className="mt-1 text-xs text-slate-400">Boleh diisi nanti saat kirim.</p>}
                </div>
              </div>
            </Section>
          )}

          <div className="flex justify-end gap-2">
            <AppLink href={order.url} className="btn-secondary">
              Batal
            </AppLink>
            <button type="submit" className="btn-primary" disabled={busy}>
              <CheckIcon className="size-5" /> {busy ? "Menyimpan..." : marketplace ? `Atur di ${order.platform_name}` : "Simpan"}
            </button>
          </div>
        </form>
      )}

      {data.raw != null && (
        <details className="card mt-6 max-w-4xl">
          <summary className="cursor-pointer px-5 py-3 text-sm font-medium text-slate-700">Data pengiriman dari {order.platform_name} (diagnosa)</summary>
          <div className="border-t border-slate-100 p-5">
            <p className="mb-2 text-xs text-slate-500">
              Isi asli yang dikirim {order.platform_name} untuk pesanan ini. Bila daftar jam pickup kosong di sini, {order.platform_name} memang tidak mengirim pilihan jam.
            </p>
            <pre className="max-h-96 overflow-auto rounded bg-slate-50 p-3 text-xs text-slate-700">{JSON.stringify(data.raw, null, 2)}</pre>
          </div>
        </details>
      )}
    </>
  );
}
