import type { Metadata } from "next";
import { ArrowUturnLeftIcon } from "@heroicons/react/24/outline";
import type { ReturnForm } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { SalesPageHead } from "@/components/sales/sales-page";
import { ReturnFormView } from "@/components/sales/returns/return-form";

export const metadata: Metadata = { title: "Retur Penjualan Baru" };
export const dynamic = "force-dynamic";

/** ?order= dari tombol "Buat Retur" di pesanan, ?source=manual untuk retur tanpa pesanan. */
export default async function Page({ searchParams }: PageProps<"/retur/baru">) {
  const params = await searchParams;
  const data = await apiFetch<ReturnForm>(`/sales/returns/form${toQuery(params)}`);

  return (
    <>
      <SalesPageHead
        title="Retur Penjualan Baru"
        description="Tahap 1: scan resi paket retur dan hitung barang yang datang. Kondisi diisi saat inspeksi."
        icon={ArrowUturnLeftIcon}
        crumbs={[{ label: "Retur Penjualan", href: "/retur" }]}
        current="Baru"
      />
      <ReturnFormView key={JSON.stringify(params)} data={data} />
    </>
  );
}
