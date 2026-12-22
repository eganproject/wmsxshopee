import Link from "next/link";

export default function NotFound() {
  return (
    <div className="card p-10 text-center">
      <p className="text-lg font-semibold text-slate-900">Data tidak ditemukan</p>
      <p className="mt-1 text-sm text-slate-500">Data mungkin sudah dihapus atau tautannya salah.</p>
      <Link href="/master/produk" className="btn-secondary mt-4 inline-flex">
        Ke Master Data
      </Link>
    </div>
  );
}
