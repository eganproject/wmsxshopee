import type { Metadata } from "next";
import { ArrowLeftIcon, ArrowUpTrayIcon, ShoppingCartIcon } from "@heroicons/react/24/outline";
import type { OrderForm } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { AppLink } from "@/components/ui/app-link";
import { SalesPageHead } from "@/components/sales/sales-page";
import { OrderFormView, OrderKindSwitch } from "@/components/sales/orders/order-form";

export const dynamic = "force-dynamic";

/** ?kind=outbound untuk Barang Keluar Manual (sampel, endorse, kirim ke kantor, hadiah). */
export async function generateMetadata({ searchParams }: PageProps<"/pesanan/baru">): Promise<Metadata> {
  const { kind } = await searchParams;

  return { title: kind === "outbound" ? "Barang Keluar Manual Baru" : "Pesanan Baru" };
}

export default async function Page({ searchParams }: PageProps<"/pesanan/baru">) {
  const params = await searchParams;
  const outbound = params.kind === "outbound";
  const data = await apiFetch<OrderForm>(`/sales/orders/form${toQuery(params)}`);

  return (
    <>
      <SalesPageHead
        title={outbound ? "Barang Keluar Manual Baru" : "Pesanan Baru"}
        description={
          outbound
            ? "Barang keluar tanpa penjualan: sampel, endorse, kirim ke kantor, hadiah. Tetap lewat picking, QC Kemas, lalu serah terima sebelum stok berkurang."
            : "Penjualan di luar marketplace: WhatsApp, toko offline, reseller. Pesanan Shopee masuk otomatis."
        }
        icon={outbound ? ArrowUpTrayIcon : ShoppingCartIcon}
        crumbs={[{ label: "Pesanan", href: data.urls.list }]}
        current="Baru"
      >
        <AppLink href={data.urls.list} className="btn-secondary">
          <ArrowLeftIcon className="size-5" /> Kembali
        </AppLink>
      </SalesPageHead>
      <OrderKindSwitch outbound={outbound} urls={data.urls} />
      <OrderFormView key={String(outbound)} data={data} />
    </>
  );
}
