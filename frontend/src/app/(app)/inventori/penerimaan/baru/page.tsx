import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { InboxArrowDownIcon } from "@heroicons/react/24/outline";
import type { ReceiptForm } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { appHref } from "@/components/ui/app-link";
import { InventoryPageHead } from "@/components/inventory/inventory-page";
import { ReceiptFormView } from "@/components/inventory/receipts/receipt-form";

export const metadata: Metadata = { title: "Catat Penerimaan" };
export const dynamic = "force-dynamic";

export default async function Page() {
  const data = await apiFetch<ReceiptForm>("/inventory/receipts/form");
  if (data.locked) redirect((data.redirect && appHref(data.redirect)) || "/inventori/penerimaan");

  return (
    <>
      <InventoryPageHead
        title="Catat Penerimaan"
        description="Barang dari supplier masuk ke gudang. Simpan sebagai draft dulu, atau langsung terima bila barang sudah dicek."
        icon={InboxArrowDownIcon}
        crumb={{ label: "Penerimaan Barang", href: "/inventori/penerimaan" }}
      />
      <ReceiptFormView data={data} />
    </>
  );
}
