import Link from "next/link";
import { ArrowUturnLeftIcon } from "@heroicons/react/24/outline";

export default function NotFound() {
  return (
    <div className="card mx-auto mt-10 max-w-md p-8 text-center">
      <ArrowUturnLeftIcon className="mx-auto size-10 text-slate-300" />
      <h1 className="mt-3 text-lg font-semibold text-slate-900">Retur tidak ditemukan</h1>
      <p className="mt-1 text-sm text-slate-500">Dokumen ini tidak ada atau di luar gudang yang bisa Anda akses.</p>
      <Link href="/retur" className="btn-primary mt-5 inline-flex">
        Ke Retur Penjualan
      </Link>
    </div>
  );
}
