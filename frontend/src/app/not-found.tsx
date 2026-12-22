import Link from "next/link";

export default function NotFound() {
  return (
    <div className="flex min-h-full flex-col items-center justify-center gap-3 p-10 text-center">
      <p className="text-5xl font-semibold text-slate-300">404</p>
      <h1 className="text-base font-semibold text-slate-900">Halaman tidak ditemukan</h1>
      <p className="text-sm text-slate-500">Halaman ini belum ada di tampilan baru.</p>
      <Link href="/" className="btn-primary">
        Ke Dashboard
      </Link>
    </div>
  );
}
