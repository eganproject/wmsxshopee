import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { PencilSquareIcon } from "@heroicons/react/24/outline";
import type { ReturnForm } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { appHref } from "@/components/ui/app-link";
import { SalesPageHead } from "@/components/sales/sales-page";
import { ReturnFormView } from "@/components/sales/returns/return-form";

export const dynamic = "force-dynamic";

const load = (id: string) => loadDoc<ReturnForm>(`/sales/returns/${id}/form`, id);

export async function generateMetadata({ params }: PageProps<"/retur/[id]/edit">): Promise<Metadata> {
  const data = await load((await params).id);

  return { title: data.locked ? "Retur Penjualan" : `Edit ${data.record.number}` };
}

export default async function Page({ params }: PageProps<"/retur/[id]/edit">) {
  const { id } = await params;
  const data = await load(id);
  // Retur yang sudah dicek / final tidak bisa diubah di sini: ke halaman Inspeksi atau detail.
  if (data.locked) redirect((data.redirect && appHref(data.redirect)) || "/retur");

  return (
    <>
      <SalesPageHead
        title={`Edit ${data.record.number}`}
        description="Tahap 1: barang yang datang. Bisa diubah selama belum diinspeksi."
        icon={PencilSquareIcon}
        crumbs={[
          { label: "Retur Penjualan", href: "/retur" },
          { label: data.record.number ?? "", href: `/retur/${id}` },
        ]}
        current="Edit"
      />
      <ReturnFormView key={JSON.stringify(data.record)} data={data} />
    </>
  );
}
