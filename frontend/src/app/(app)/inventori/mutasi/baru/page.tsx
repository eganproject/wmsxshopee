import type { Metadata } from "next";
import { ArrowsRightLeftIcon } from "@heroicons/react/24/outline";
import type { ManualMovementForm } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { InventoryPageHead } from "@/components/inventory/inventory-page";
import { ManualMovementFormView } from "@/components/inventory/manual-movement-form";

export const metadata: Metadata = { title: "Catat Transfer Lokasi" };
export const dynamic = "force-dynamic";

/** ?type= memilih jenis mutasi manual (saat ini hanya transfer). */
export default async function Page({ searchParams }: PageProps<"/inventori/mutasi/baru">) {
  const params = await searchParams;
  const data = await apiFetch<ManualMovementForm>(`/inventory/movements/form${toQuery(params)}`);

  return (
    <>
      <InventoryPageHead title={`Catat ${data.meta.label}`} description={data.meta.hint} icon={ArrowsRightLeftIcon} crumb={{ label: "Mutasi Stok", href: "/inventori/mutasi" }} />
      <ManualMovementFormView key={JSON.stringify(params)} data={data} />
    </>
  );
}
