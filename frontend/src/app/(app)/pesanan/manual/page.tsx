import { redirect } from "next/navigation";

/**
 * Tautan lama menu Penjualan Manual: sekarang saklar Sumber "Manual" di halaman Pesanan.
 * Parameter lain (tab status, pencarian) ikut dibawa.
 */
export default async function ManualOrdersPage({ searchParams }: PageProps<"/pesanan/manual">) {
  const params = await searchParams;
  const query = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (typeof value === "string" && value !== "") query.set(key, value);
  }
  query.set("platform", "manual");
  if (!query.has("kind")) query.set("kind", "sale");

  redirect(`/pesanan?${query}`);
}
