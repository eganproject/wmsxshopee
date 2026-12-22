import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { ExclamationTriangleIcon } from "@heroicons/react/24/outline";
import type { DamagedDocumentForm } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { appHref } from "@/components/ui/app-link";
import { InventoryPageHead } from "@/components/inventory/inventory-page";
import { DamagedDocumentFormView } from "@/components/inventory/damaged/document-form";

export const dynamic = "force-dynamic";

const load = (id: string) => loadDoc<DamagedDocumentForm>(`/inventory/damaged/documents/${id}/form`, id);

export async function generateMetadata({ params }: PageProps<"/inventori/stok-rusak/dokumen/[id]/edit">): Promise<Metadata> {
  const data = await load((await params).id);

  return { title: data.locked ? "Dokumen Barang Rusak" : `Edit ${data.record.number}` };
}

export default async function Page({ params }: PageProps<"/inventori/stok-rusak/dokumen/[id]/edit">) {
  const data = await load((await params).id);
  // Dokumen yang sudah disetujui tidak bisa diubah: kembali ke detail.
  if (data.locked) redirect((data.redirect && appHref(data.redirect)) || "/inventori/stok-rusak/dokumen");

  return (
    <>
      <InventoryPageHead
        title={`Edit ${data.record.number}`}
        description={data.meta.hint}
        icon={ExclamationTriangleIcon}
        crumb={{ label: "Dokumen Barang Rusak", href: "/inventori/stok-rusak/dokumen" }}
      />
      <DamagedDocumentFormView data={data} />
    </>
  );
}
