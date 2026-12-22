import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { AdjustmentsHorizontalIcon } from "@heroicons/react/24/outline";
import type { AdjustmentForm } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { appHref } from "@/components/ui/app-link";
import { InventoryPageHead } from "@/components/inventory/inventory-page";
import { AdjustmentFormView } from "@/components/inventory/adjustments/adjustment-form";

export const dynamic = "force-dynamic";

const load = (id: string) => loadDoc<AdjustmentForm>(`/inventory/adjustments/${id}/form`, id);

export async function generateMetadata({ params }: PageProps<"/inventori/penyesuaian/[id]/edit">): Promise<Metadata> {
  const data = await load((await params).id);

  return { title: data.locked ? "Penyesuaian Stok" : `Edit ${data.record.number}` };
}

export default async function Page({ params }: PageProps<"/inventori/penyesuaian/[id]/edit">) {
  const data = await load((await params).id);
  // Dokumen yang bukan draft tidak bisa diubah: kembali ke detail.
  if (data.locked) redirect((data.redirect && appHref(data.redirect)) || "/inventori/penyesuaian");

  return (
    <>
      <InventoryPageHead
        title={`Edit ${data.record.number}`}
        description="Isi angka positif untuk menambah stok, negatif untuk mengurangi. Stok baru berubah setelah penyesuaian disetujui."
        icon={AdjustmentsHorizontalIcon}
        crumb={{ label: "Penyesuaian Stok", href: "/inventori/penyesuaian" }}
      />
      <AdjustmentFormView data={data} />
    </>
  );
}
