import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { InboxArrowDownIcon } from "@heroicons/react/24/outline";
import type { ReceiptForm } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { appHref } from "@/components/ui/app-link";
import { InventoryPageHead } from "@/components/inventory/inventory-page";
import { ReceiptFormView } from "@/components/inventory/receipts/receipt-form";

export const dynamic = "force-dynamic";

const load = (id: string) => loadDoc<ReceiptForm>(`/inventory/receipts/${id}/form`, id);

export async function generateMetadata({ params }: PageProps<"/inventori/penerimaan/[id]/edit">): Promise<Metadata> {
  const data = await load((await params).id);

  return { title: data.locked ? "Penerimaan Barang" : `Edit ${data.record.number}` };
}

export default async function Page({ params }: PageProps<"/inventori/penerimaan/[id]/edit">) {
  const data = await load((await params).id);
  // Dokumen yang sudah diterima tidak bisa diubah: kembali ke detail dengan pesan dari server.
  if (data.locked) redirect((data.redirect && appHref(data.redirect)) || "/inventori/penerimaan");

  return (
    <>
      <InventoryPageHead
        title="Edit Penerimaan"
        description={`Draft ${data.record.number}. Perubahan hanya tersimpan setelah klik Simpan.`}
        icon={InboxArrowDownIcon}
        crumb={{ label: "Penerimaan Barang", href: "/inventori/penerimaan" }}
      />
      <ReceiptFormView data={data} />
    </>
  );
}
