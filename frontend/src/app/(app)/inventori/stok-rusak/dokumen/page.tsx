import type { Metadata } from "next";
import { ExclamationTriangleIcon } from "@heroicons/react/24/outline";
import type { DamagedDocumentList } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { InventoryPageHead } from "@/components/inventory/inventory-page";
import { DamagedCreateMenu, DamagedTabs } from "@/components/inventory/damaged/damaged-shared";
import { DocumentsView } from "@/components/inventory/damaged/documents-view";

export const metadata: Metadata = { title: "Dokumen Barang Rusak" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/inventori/stok-rusak/dokumen">) {
  const data = await apiFetch<DamagedDocumentList>(`/inventory/damaged/documents${toQuery(await searchParams)}`);

  return (
    <>
      <InventoryPageHead
        title="Dokumen Barang Rusak"
        description="Pindah ke Rusak, Retur ke Supplier, Pemusnahan, Perbaikan, dan Rakit / Campur. Stok berubah saat dokumen disetujui."
        icon={ExclamationTriangleIcon}
        crumb={{ label: "Stok Rusak", href: "/inventori/stok-rusak" }}
        exportUrl={data.urls.export}
      >
        <DamagedCreateMenu items={data.create_menu} />
      </InventoryPageHead>
      <DamagedTabs active="documents" warehouse={data.query.warehouse} />
      <DocumentsView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
