import type { Metadata } from "next";
import { ClipboardDocumentCheckIcon } from "@heroicons/react/24/outline";
import type { CountNewForm } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { InventoryPageHead } from "@/components/inventory/inventory-page";
import { CountNewForm as CountNewFormView } from "@/components/inventory/counts/count-new-form";

export const metadata: Metadata = { title: "Stock Opname Baru" };
export const dynamic = "force-dynamic";

export default async function Page() {
  const data = await apiFetch<CountNewForm>("/inventory/counts/form");

  return (
    <>
      <InventoryPageHead
        title="Stock Opname Baru"
        description="Lembar hitung dibuat dari saldo stok saat ini di cakupan yang dipilih."
        icon={ClipboardDocumentCheckIcon}
        crumb={{ label: "Stock Opname", href: "/inventori/opname" }}
      />
      <CountNewFormView data={data} />
    </>
  );
}
