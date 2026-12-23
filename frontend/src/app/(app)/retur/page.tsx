import type { Metadata } from "next";
import Link from "next/link";
import { ArrowUturnLeftIcon, QrCodeIcon, UserIcon } from "@heroicons/react/24/outline";
import type { ReturnList } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { SalesPageHead } from "@/components/sales/sales-page";
import { ReturnsView } from "@/components/sales/returns/returns-view";

export const metadata: Metadata = { title: "Retur Penjualan" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/retur">) {
  const data = await apiFetch<ReturnList>(`/sales/returns${toQuery(await searchParams)}`);

  return (
    <>
      <SalesPageHead
        title="Retur Penjualan"
        description="Paket kembali dari pembeli: scan resi, cek kondisi barang, lalu barang layak jual masuk lagi ke stok."
        icon={ArrowUturnLeftIcon}
        exportUrl={data.urls.export}
      >
        {data.can.create && (
          <>
            <Link href="/retur/baru?source=manual" className="btn-secondary">
              <UserIcon className="size-5" /> Retur Tanpa Pesanan
            </Link>
            <Link href="/retur/baru" className="btn-primary" data-testid="create-return">
              <QrCodeIcon className="size-5" /> Scan Retur
            </Link>
          </>
        )}
      </SalesPageHead>
      <ReturnsView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
