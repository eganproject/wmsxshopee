import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { ClipboardDocumentCheckIcon } from "@heroicons/react/24/outline";
import type { ReturnForm } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { appHref } from "@/components/ui/app-link";
import { SalesPageHead } from "@/components/sales/sales-page";
import { ReturnFormView } from "@/components/sales/returns/return-form";

export const dynamic = "force-dynamic";

const load = (id: string) => loadDoc<ReturnForm>(`/sales/returns/${id}/form?stage=inspection`, id);

export async function generateMetadata({ params }: PageProps<"/retur/[id]/inspeksi">): Promise<Metadata> {
  const data = await load((await params).id);

  return { title: data.locked ? "Retur Penjualan" : `Inspeksi ${data.record.number}` };
}

/** Tahap 2: isi kondisi barang retur yang sudah datang. Retur final tidak bisa diinspeksi lagi. */
export default async function Page({ params }: PageProps<"/retur/[id]/inspeksi">) {
  const { id } = await params;
  const data = await load(id);
  if (data.locked) redirect((data.redirect && appHref(data.redirect)) || "/retur");

  return (
    <>
      <SalesPageHead
        title={`Inspeksi ${data.record.number}`}
        description="Isi kondisi fisik tiap barang. Hasil inspeksi bisa diubah sampai retur difinalisasi."
        icon={ClipboardDocumentCheckIcon}
        crumbs={[
          { label: "Retur Penjualan", href: "/retur" },
          { label: data.record.number ?? "", href: `/retur/${id}` },
        ]}
        current="Inspeksi"
      />
      <ReturnFormView key={JSON.stringify(data.record)} data={data} />
    </>
  );
}
