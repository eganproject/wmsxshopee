import Link from "next/link";

export default function NotFound() {
  return (
    <div className="card p-10 text-center">
      <p className="text-lg font-semibold text-slate-900">Batch tidak ditemukan</p>
      <p className="mt-1 text-sm text-slate-500">Batch salin produk ini tidak ada atau toko sumbernya di luar akses Anda.</p>
      <Link href="/marketplace/salin-produk" className="btn-secondary mt-4">
        Kembali ke Salin Produk
      </Link>
    </div>
  );
}
