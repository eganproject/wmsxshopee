import type { Metadata } from "next";
import { ExclamationTriangleIcon } from "@heroicons/react/24/outline";
import type { DamagedDocumentForm } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { InventoryPageHead } from "@/components/inventory/inventory-page";
import { DamagedDocumentFormView } from "@/components/inventory/damaged/document-form";

export const metadata: Metadata = { title: "Buat Dokumen Barang Rusak" };
export const dynamic = "force-dynamic";

/** ?type= memilih jenis dokumen; ?warehouse=&variant= (dari Saldo Rusak) mengisi awal form. */
export default async function Page({ searchParams }: PageProps<"/inventori/stok-rusak/dokumen/baru">) {
  const params = await searchParams;
  const data = await apiFetch<DamagedDocumentForm>(`/inventory/damaged/documents/form${toQuery(params)}`);

  return (
    <>
      <InventoryPageHead
        title={`Buat ${data.meta.label}`}
        description={data.meta.hint}
        icon={ExclamationTriangleIcon}
        crumb={{ label: "Dokumen Barang Rusak", href: "/inventori/stok-rusak/dokumen" }}
      />
      <DamagedDocumentFormView key={JSON.stringify(params)} data={data} />
    </>
  );
}
