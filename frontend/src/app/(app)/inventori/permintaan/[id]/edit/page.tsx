import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { ClipboardDocumentListIcon } from "@heroicons/react/24/outline";
import type { StockRequestForm } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { appHref } from "@/components/ui/app-link";
import { InventoryPageHead } from "@/components/inventory/inventory-page";
import { StockRequestFormView } from "@/components/inventory/requests/request-form";

export const dynamic = "force-dynamic";

const load = (id: string) => loadDoc<StockRequestForm>(`/inventory/requests/${id}/form`, id);

export async function generateMetadata({ params }: PageProps<"/inventori/permintaan/[id]/edit">): Promise<Metadata> {
  const data = await load((await params).id);

  return { title: data.locked ? "Permintaan Barang" : `Ubah ${data.record.number}` };
}

export default async function Page({ params }: PageProps<"/inventori/permintaan/[id]/edit">) {
  const data = await load((await params).id);
  // Permintaan yang sudah dikirimi barang tidak bisa diubah: kembali ke detail.
  if (data.locked) redirect((data.redirect && appHref(data.redirect)) || "/inventori/permintaan");

  return (
    <>
      <InventoryPageHead
        title={`Ubah ${data.record.number}`}
        description="Isi permintaan masih bisa diubah selama belum ada barang yang dikirim."
        icon={ClipboardDocumentListIcon}
        crumb={{ label: "Permintaan Barang", href: "/inventori/permintaan" }}
      />
      <StockRequestFormView data={data} />
    </>
  );
}
