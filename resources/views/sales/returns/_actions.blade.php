<div class="sticky bottom-0 mt-6 flex items-center justify-between gap-3 border-t border-slate-200 bg-white/90 py-3 backdrop-blur">
    <p class="hidden items-center gap-1.5 text-xs text-slate-500 sm:flex">
        <x-heroicon-o-information-circle class="size-4" /> Stok baru berubah setelah retur difinalisasi.
    </p>
    <div class="flex gap-2">
        <a href="{{ route('sales.returns.index') }}" class="btn-secondary">Batal</a>
        <button type="submit" name="action" value="draft" class="btn-secondary"><x-heroicon-o-document class="size-5" /> Simpan Draft</button>
        @can('returns.finalize')
            <button type="submit" name="action" value="receive" class="btn-primary"><x-heroicon-o-check class="size-5" /> Simpan & Finalisasi</button>
        @endcan
    </div>
</div>
