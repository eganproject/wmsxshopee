import type { Metadata } from "next";
import { ClipboardDocumentListIcon } from "@heroicons/react/24/outline";
import type { StockRequestForm } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { InventoryPageHead } from "@/components/inventory/inventory-page";
import { StockRequestFormView } from "@/components/inventory/requests/request-form";

export const metadata: Metadata = { title: "Buat Permintaan Barang" };
export const dynamic = "force-dynamic";

/** Parameter to (gudang peminta) & from (gudang pemasok) mengisi form dari server. */
export default async function Page({ searchParams }: PageProps<"/inventori/permintaan/baru">) {
  const params = await searchParams;
  const data = await apiFetch<StockRequestForm>(`/inventory/requests/form${toQuery(params)}`);

  return (
    <>
      <InventoryPageHead
        title="Buat Permintaan Barang"
        description="Catat barang yang dibutuhkan gudang peminta. Stok belum berubah; gudang pemasok mengirimnya lewat Transfer Antar Gudang."
        icon={ClipboardDocumentListIcon}
        crumb={{ label: "Permintaan Barang", href: "/inventori/permintaan" }}
      />
      <StockRequestFormView key={JSON.stringify(params)} data={data} />
    </>
  );
}
