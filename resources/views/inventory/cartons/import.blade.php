@php($result = session('import_result'))

<x-layouts.app title="Impor Koli Lama">
    <x-slot:breadcrumb>
        <x-heroicon-o-home class="size-4" />
        <x-heroicon-o-chevron-right class="size-3.5" />
        <a href="{{ \App\Support\Frontend::url('inventory.cartons.index') }}" class="hover:text-slate-700">Koli</a>
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span class="font-medium text-slate-700">Impor koli lama</span>
    </x-slot:breadcrumb>

    <x-page-header title="Impor Koli Lama" description="Daftarkan koli dari sistem lama sekali saja (kode QR lama, SKU, isi, rak) supaya label yang sudah menempel langsung bisa discan di Optima. Stok tidak diubah; stok awal diimpor terpisah." icon="heroicon-o-arrow-up-tray">
        <a href="{{ \App\Support\Frontend::url('inventory.cartons.index') }}" class="btn-secondary"><x-heroicon-o-arrow-left class="size-5" /> Koli</a>
    </x-page-header>

    <div class="mx-auto max-w-4xl space-y-6">
        @if ($result)
            <div class="card flex flex-col gap-3 border-emerald-200 p-5 sm:flex-row sm:items-center">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-emerald-50 text-emerald-600"><x-heroicon-o-check-circle class="size-6" /></span>
                <div class="min-w-0 flex-1 text-sm">
                    <p class="font-semibold text-slate-900">{{ number_format($result['count'], 0, ',', '.') }} koli didaftarkan di gudang {{ $result['warehouse'] }}</p>
                    <p class="text-slate-500">Scan QR lama di aplikasi Android atau buka halaman Koli untuk memeriksanya.</p>
                </div>
                <a href="{{ $result['list_url'] }}" class="btn-secondary">Lihat koli</a>
            </div>
        @endif

        @if ($errors->has('file'))
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
                <p class="font-semibold">File belum bisa diimpor. Perbaiki dulu lalu unggah ulang (tidak ada koli yang disimpan):</p>
                <ul class="mt-2 list-disc space-y-0.5 pl-5">
                    @foreach ($errors->get('file') as $message)<li>{{ $message }}</li>@endforeach
                </ul>
            </div>
        @endif

        <section class="card">
            <div class="flex items-start gap-3 border-b border-slate-100 px-5 py-4">
                <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-slate-900 text-xs font-semibold text-white">1</span>
                <div><h2 class="font-semibold text-slate-900">Siapkan file</h2><p class="text-sm text-slate-500">Kolom: <b>Kode</b> (QR lama), <b>SKU</b>, <b>Isi</b> (pcs), <b>Rak</b> (kode bin, boleh kosong), Catatan. Satu baris per koli, maksimal 3.000 baris.</p></div>
            </div>
            <div class="flex flex-wrap items-center gap-2 p-5">
                <a href="{{ route('inventory.cartons.import.template', 'xlsx') }}" class="btn-secondary"><x-heroicon-o-arrow-down-tray class="size-5" /> Template Excel</a>
                <a href="{{ route('inventory.cartons.import.template', 'csv') }}" class="btn-secondary"><x-heroicon-o-arrow-down-tray class="size-5" /> CSV</a>
            </div>
        </section>

        <section class="card">
            <div class="flex items-start gap-3 border-b border-slate-100 px-5 py-4">
                <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-slate-900 text-xs font-semibold text-white">2</span>
                <div><h2 class="font-semibold text-slate-900">Unggah</h2><p class="text-sm text-slate-500">Semua baris dicek dulu: kode belum terdaftar, SKU ada, rak ada di gudang yang dipilih. Ada satu kesalahan saja, tidak ada yang disimpan.</p></div>
            </div>
            <form method="POST" action="{{ route('inventory.cartons.import.store') }}" enctype="multipart/form-data" class="space-y-4 p-5">
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-select name="warehouse_id" label="Gudang" required>
                        @foreach ($warehouses as $option)
                            <option value="{{ $option->id }}" @selected(old('warehouse_id', $warehouse?->id) == $option->id)>{{ $option->code }} · {{ $option->name }}</option>
                        @endforeach
                    </x-select>
                    <x-input name="file" type="file" label="File Excel / CSV" accept=".xlsx,.csv" required />
                </div>
                <button class="btn-primary"><x-heroicon-o-arrow-up-tray class="size-5" /> Impor koli</button>
            </form>
        </section>
    </div>
</x-layouts.app>
