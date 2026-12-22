import type { Metadata } from "next";
import Link from "next/link";
import { AdjustmentsHorizontalIcon, PlusIcon } from "@heroicons/react/24/outline";
import type { AdjustmentList } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { InventoryPageHead } from "@/components/inventory/inventory-page";
import { AdjustmentsView } from "@/components/inventory/adjustments/adjustments-view";

export const metadata: Metadata = { title: "Penyesuaian Stok" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/inventori/penyesuaian">) {
  const data = await apiFetch<AdjustmentList>(`/inventory/adjustments${toQuery(await searchParams)}`);

  return (
    <>
      <InventoryPageHead
        title="Penyesuaian Stok"
        description="Koreksi jumlah stok (plus / minus) dengan alasan dan approval. Stok baru berubah setelah disetujui."
        icon={AdjustmentsHorizontalIcon}
        exportUrl={data.urls.export}
      >
        {data.can.create && (
          <Link href="/inventori/penyesuaian/baru" className="btn-primary">
            <PlusIcon className="size-5" /> Buat Penyesuaian
          </Link>
        )}
      </InventoryPageHead>
      <AdjustmentsView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
