import { MagnifyingGlassIcon } from "@heroicons/react/24/outline";

export default function NotFound() {
  return (
    <div className="card mx-auto mt-10 max-w-lg p-6 text-center">
      <MagnifyingGlassIcon className="mx-auto size-8 text-slate-400" />
      <h1 className="mt-3 text-base font-semibold text-slate-900">Pesanan tidak ditemukan</h1>
      <p className="mt-1 text-sm text-slate-500">Pesanan sudah dihapus, atau Anda tidak punya akses ke gudang / tokonya.</p>
      <a href="/app/pesanan" className="btn-secondary mt-4">
        Ke daftar pesanan
      </a>
    </div>
  );
}
