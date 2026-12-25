import type { Metadata } from "next";
import Link from "next/link";
import { ClipboardDocumentListIcon, PlusIcon } from "@heroicons/react/24/outline";
import type { StockRequestList } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { InventoryPageHead } from "@/components/inventory/inventory-page";
import { StockRequestsView } from "@/components/inventory/requests/requests-view";
import { RequestsViewTabs } from "@/components/inventory/requests/requests-view-tabs";

export const metadata: Metadata = { title: "Permintaan Barang" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/inventori/permintaan">) {
  const data = await apiFetch<StockRequestList>(`/inventory/requests${toQuery(await searchParams)}`);

  return (
    <>
      <InventoryPageHead
        title="Permintaan Barang"
        description="Gudang peminta mencatat barang yang dibutuhkan dari gudang pemasok. Pengiriman (boleh sebagian, boleh gabung beberapa permintaan) memakai Transfer Antar Gudang beserta surat jalannya."
        icon={ClipboardDocumentListIcon}
      >
        {data.can.create && (
          <Link href="/inventori/permintaan/baru" className="btn-primary">
            <PlusIcon className="size-5" /> Buat Permintaan
          </Link>
        )}
      </InventoryPageHead>
      <RequestsViewTabs active="documents" />
      <StockRequestsView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
