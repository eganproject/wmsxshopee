"use client";

import { useState } from "react";
import { ArrowUpTrayIcon, BoltIcon, HandRaisedIcon, TruckIcon } from "@heroicons/react/24/outline";
import { BoltIcon as BoltSolidIcon } from "@heroicons/react/24/solid";
import type { OrderList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { useOrdersScope } from "./scope";
import { num } from "@/lib/format";
import { MarketplaceLogo } from "@/components/ui/marketplace-logo";
import { Chip, ChipRow } from "./chip";
import { SavedFilters } from "./saved-filters";

const SHOP_LIMIT = 12;
/** Urutan chip ekspedisi (SalesOrder::EXPEDITION_FILTERS); `speed=fast` (nilai lama) = tiga layanan cepat. */
const EXPEDITIONS = ["same_day", "instant", "instant_priority", "regular"];

/** Kunci ekspedisi yang sedang dipilih dari param `speed` (dipisah koma), urut seperti chip. */
export function speedFilters(speed: string | undefined): string[] {
  const keys = (speed ?? "").split(",").flatMap((key) => (key === "fast" ? ["same_day", "instant", "instant_priority"] : [key]));

  return EXPEDITIONS.filter((key) => keys.includes(key));
}

/** Nilai param `speed` untuk pilihan berikutnya: kosong = Semua; semua chip terpilih juga = Semua. */
function toggledSpeed(next: string[]): string | null {
  const ordered = EXPEDITIONS.filter((key) => next.includes(key));

  return ordered.length === 0 || ordered.length === EXPEDITIONS.length ? null : ordered.join(",");
}

/** Filter ala Ginee: jenis, tujuan, platform, toko, kurir, ekspedisi dan pencarian tersimpan. */
export function FilterChips({ data }: { data: OrderList }) {
  const { base } = useOrdersScope();
  const { query, chips } = data;
  const [moreShops, setMoreShops] = useState(false);
  const kind = query.kind ?? "";
  const platform = query.platform ?? "";
  const marketplace = ["marketplace", "shopee", "tiktok"].includes(platform);
  const channel = query.channel ?? "";
  const courier = query.courier ?? "";
  const speeds = speedFilters(query.speed);
  const purpose = query.purpose ?? "";

  return (
    <div className="space-y-2 border-b border-slate-100 px-4 pt-4 pb-3 text-sm">
      <ChipRow label="Jenis" testId="kind-chips">
        {chips.kinds.map((item) => (
          <Chip
            key={item.value}
            href={`${base}${withQuery(query, { kind: item.value || null, purpose: null })}`}
            active={kind === item.value}
            title={
              item.value === "outbound"
                ? "Barang keluar tanpa penjualan (sampel, endorse, kirim ke kantor, hadiah). Alurnya sama dengan pesanan: konfirmasi, picking, QC Kemas, lalu serah terima. Stok baru berkurang saat diserahkan."
                : undefined
            }
          >
            {item.value === "outbound" && <ArrowUpTrayIcon className="size-3.5" />}
            {item.label}
          </Chip>
        ))}
      </ChipRow>

      {chips.purposes && (
        <ChipRow label="Tujuan" testId="purpose-chips">
          {chips.purposes.map((item) => (
            <Chip key={item.value} href={`${base}${withQuery(query, { purpose: item.value || null })}`} active={purpose === item.value}>
              {item.label}
            </Chip>
          ))}
        </ChipRow>
      )}

      {/* Saklar Sumber = Marketplace: persempit ke Shopee atau TikTok saja. */}
      {marketplace && (
        <ChipRow label="Platform">
          {chips.platforms.map((item) => (
            <Chip key={item.value} href={`${base}${withQuery(query, { platform: item.value, channel: null })}`} active={platform === item.value}>
              {(item.value === "shopee" || item.value === "tiktok") && <MarketplaceLogo platform={item.value} className="size-3.5" />}
              {item.label}
            </Chip>
          ))}
        </ChipRow>
      )}

      {chips.shops.length > 0 && (
        <ChipRow label="Toko" testId="shop-chips">
          <Chip href={`${base}${withQuery(query, { channel: null })}`} active={!channel}>
            Semua
          </Chip>
          {chips.shops.map((shop, index) => (
            <Chip
              key={shop.name}
              href={`${base}${withQuery(query, { channel: shop.name })}`}
              active={channel === shop.name}
              title={shop.name}
              hidden={index >= SHOP_LIMIT && channel !== shop.name && !moreShops}
            >
              <MarketplaceLogo platform={shop.platform} className="size-3.5" />
              <span className="truncate">{shop.name}</span>
            </Chip>
          ))}
          {chips.shops.length > SHOP_LIMIT && (
            <button type="button" className="px-1.5 py-1 text-xs font-medium text-brand-600 hover:underline" onClick={() => setMoreShops((v) => !v)}>
              {moreShops ? "Lebih sedikit" : `Lainnya (${chips.shops.length - SHOP_LIMIT})`}
            </button>
          )}
        </ChipRow>
      )}

      {chips.couriers.length > 0 && (
        <ChipRow label="Kurir" testId="courier-chips">
          <Chip href={`${base}${withQuery(query, { courier: null })}`} active={courier === ""}>
            Semua
          </Chip>
          {chips.couriers.map((item) => (
            <Chip key={item.value} href={`${base}${withQuery(query, { courier: item.value })}`} active={courier === item.value} title={item.name}>
              {item.value === "none" ? <HandRaisedIcon className="size-3.5" /> : <TruckIcon className="size-3.5" />}
              <span className="truncate">{item.name}</span>
              <span className="opacity-60">{num(item.count)}</span>
            </Chip>
          ))}
        </ChipRow>
      )}

      {/* Chip ekspedisi bisa dipilih lebih dari satu (klik untuk menambah / melepas); param speed dipisah koma. */}
      <ChipRow label="Ekspedisi" testId="expedition-chips">
        <Chip href={`${base}${withQuery(query, { speed: null })}`} active={speeds.length === 0}>
          Semua
        </Chip>
        {chips.expeditions.map((item) => {
          const active = speeds.includes(item.value);
          const next = active ? speeds.filter((v) => v !== item.value) : [...speeds, item.value];

          return (
            <Chip
              key={item.value}
              href={`${base}${withQuery(query, { speed: toggledSpeed(next) })}`}
              active={active}
              title={`${item.hint} Klik lagi untuk melepas; bisa dipilih bersama ekspedisi lain.`}
            >
              {item.value === "regular" ? (
                <TruckIcon className="size-3.5" />
              ) : item.value === "instant_priority" ? (
                <BoltSolidIcon className="size-3.5 text-rose-600" />
              ) : (
                <BoltIcon className="size-3.5 text-rose-500" />
              )}
              <span>{item.label}</span>
              <span className="opacity-60" data-count={item.value}>
                {num(item.count)}
              </span>
            </Chip>
          );
        })}
      </ChipRow>

      <SavedFilters data={data} />
    </div>
  );
}
