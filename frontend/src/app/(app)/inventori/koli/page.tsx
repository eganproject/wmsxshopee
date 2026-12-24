import type { Metadata } from "next";
import { ArrowUpTrayIcon, QrCodeIcon } from "@heroicons/react/24/outline";
import type { CartonList } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { InventoryPageHead } from "@/components/inventory/inventory-page";
import { CartonsView } from "@/components/inventory/cartons/cartons-view";

export const metadata: Metadata = { title: "Koli" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/inventori/koli">) {
  const data = await apiFetch<CartonList>(`/inventory/cartons${toQuery(await searchParams)}`);

  return (
    <>
      <InventoryPageHead
        title="Koli"
        description="Koli berlabel QR: isi tiap koli, rak tempatnya, dan riwayatnya. Stok tetap dihitung pcs; koli hanya menunjukkan isi mana yang masih utuh."
        icon={QrCodeIcon}
      >
        {data.urls.labels && (
          <a href={data.urls.labels} target="_blank" rel="noreferrer" className="btn-secondary" title="Cetak label QR semua koli di daftar ini (maks. 200)">
            <QrCodeIcon className="size-5" /> Cetak Label
          </a>
        )}
        {data.urls.import && (
          <a href={data.urls.import} className="btn-secondary">
            <ArrowUpTrayIcon className="size-5" /> Impor koli lama
          </a>
        )}
      </InventoryPageHead>
      <CartonsView data={data} />
    </>
  );
}
