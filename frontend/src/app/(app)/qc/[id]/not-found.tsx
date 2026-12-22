import Link from "next/link";
import { ViewfinderCircleIcon } from "@heroicons/react/24/outline";

export default function NotFound() {
  return (
    <div className="card mx-auto mt-10 max-w-md p-8 text-center">
      <ViewfinderCircleIcon className="mx-auto size-10 text-slate-300" />
      <h1 className="mt-3 text-lg font-semibold text-slate-900">Pesanan tidak ditemukan</h1>
      <p className="mt-1 text-sm text-slate-500">Pesanan ini tidak ada, sudah dihapus, atau di luar gudang yang bisa Anda akses.</p>
      <Link href="/qc" className="btn-primary mt-5 inline-flex">
        Ke Antrean QC
      </Link>
    </div>
  );
}
