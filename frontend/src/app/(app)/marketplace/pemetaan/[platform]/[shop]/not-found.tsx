import Link from "next/link";

export default function NotFound() {
  return (
    <div className="card p-10 text-center">
      <p className="text-lg font-semibold text-slate-900">Toko tidak ditemukan</p>
      <p className="mt-1 text-sm text-slate-500">Toko marketplace ini tidak ada atau bukan bagian dari akses Anda.</p>
      <Link href="/marketplace/toko" className="btn-secondary mt-4">
        Kembali ke Toko Marketplace
      </Link>
    </div>
  );
}
