import Link from "next/link";
import { ChartBarIcon } from "@heroicons/react/24/outline";

export default function NotFound() {
  return (
    <div className="card mx-auto mt-10 max-w-md p-8 text-center">
      <ChartBarIcon className="mx-auto size-10 text-slate-300" />
      <h1 className="mt-3 text-lg font-semibold text-slate-900">Laporan tidak ditemukan</h1>
      <p className="mt-1 text-sm text-slate-500">Laporan ini tidak ada. Pilih dari daftar laporan.</p>
      <Link href="/laporan" className="btn-primary mt-5 inline-flex">
        Ke Laporan
      </Link>
    </div>
  );
}
