import type { Metadata } from "next";
import Link from "next/link";
import { ChevronRightIcon, HomeIcon } from "@heroicons/react/24/outline";
import type { CartonDetail } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { CartonDetailView } from "@/components/inventory/cartons/carton-detail";

export const dynamic = "force-dynamic";

// Kode koli bukan angka (mis. GR-2026-0001-K01), jadi jangan dilewatkan sebagai id ke loadDoc:
// pemeriksaan id numerik di sana akan selalu menjadikan halaman 404. Parameter rute bisa masih
// ter-encode (%2F dst.), maka di-decode dulu lalu di-encode ulang untuk path API.
const load = (raw: string) => loadDoc<CartonDetail>(`/inventory/cartons/${encodeURIComponent(decodeURIComponent(raw))}`);

export async function generateMetadata({ params }: PageProps<"/inventori/koli/[code]">): Promise<Metadata> {
  return { title: `Koli ${(await load((await params).code)).carton.code}` };
}

/** Halaman tujuan QR koli (/k/KODE): isi, rak, riwayat, ambil sebagian, pindah rak. */
export default async function Page({ params }: PageProps<"/inventori/koli/[code]">) {
  const data = await load((await params).code);

  return (
    <>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        <ChevronRightIcon className="size-3.5" />
        <Link href="/inventori/koli" className="hover:text-slate-700">
          Koli
        </Link>
        <ChevronRightIcon className="size-3.5" />
        <span className="font-mono font-medium text-slate-700">{data.carton.code}</span>
      </div>
      <CartonDetailView data={data} />
    </>
  );
}
