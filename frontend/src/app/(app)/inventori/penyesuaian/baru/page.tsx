import type { Metadata } from "next";
import { AdjustmentsHorizontalIcon } from "@heroicons/react/24/outline";
import type { AdjustmentForm } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { InventoryPageHead } from "@/components/inventory/inventory-page";
import { AdjustmentFormView } from "@/components/inventory/adjustments/adjustment-form";

export const metadata: Metadata = { title: "Buat Penyesuaian Stok" };
export const dynamic = "force-dynamic";

/** Parameter warehouse & variant (dari halaman stok) mengisi awal form. */
export default async function Page({ searchParams }: PageProps<"/inventori/penyesuaian/baru">) {
  const params = await searchParams;
  const data = await apiFetch<AdjustmentForm>(`/inventory/adjustments/form${toQuery(params)}`);

  return (
    <>
      <InventoryPageHead
        title="Buat Penyesuaian Stok"
        description="Isi angka positif untuk menambah stok, negatif untuk mengurangi. Stok baru berubah setelah penyesuaian disetujui."
        icon={AdjustmentsHorizontalIcon}
        crumb={{ label: "Penyesuaian Stok", href: "/inventori/penyesuaian" }}
      />
      <AdjustmentFormView key={JSON.stringify(params)} data={data} />
    </>
  );
}
