@extends('layouts.admin')

@section('title', 'Master Satuan')

@section('content')
    <div class="mb-6">
        <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#4162a5]">Master data</p>
        <h1 class="mt-1 text-2xl font-extrabold tracking-tight sm:text-3xl">Master Satuan</h1>
        <p class="mt-1 text-sm text-slate-500">Satuan digunakan pada harga, stok, barang masuk, dan jumlah produk.</p>
    </div>

    @if (session('success'))
        <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ session('error') }}</div>
    @endif

    <section class="mb-6 rounded-xl border border-[#e6ebf5] bg-white p-4 shadow-sm sm:p-6">
        <h2 class="text-base font-bold text-[#202a3b]">Tambah satuan</h2>
        <form method="POST" action="{{ route('admin.product-units.store') }}" class="mt-4 flex flex-wrap items-end gap-3">
            @csrf
            <div class="min-w-[220px] flex-1">
                <label for="unit-name" class="mb-1.5 block text-xs font-semibold text-slate-700">Nama satuan <span class="text-rose-600">*</span></label>
                <input id="unit-name" name="name" type="text" maxlength="50" value="{{ old('name') }}" required class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]" placeholder="Contoh: krat">
                @error('name')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
            </div>
            <button class="min-h-10 rounded-lg bg-[#12377f] px-4 py-2 text-xs font-bold text-white hover:bg-[#09296d]">Tambah satuan</button>
        </form>
        <p class="mt-3 text-[10px] leading-4 text-slate-500">Satuan bawaan dan satuan produk yang sudah ada telah dimasukkan otomatis. Menonaktifkan satuan tidak mengubah produk atau riwayat lama.</p>
    </section>

    <section class="rounded-xl border border-[#e6ebf5] bg-white p-4 shadow-sm sm:p-6">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-base font-bold text-[#202a3b]">Daftar satuan</h2>
                <p class="mt-1 text-xs text-slate-500">
                    {{ $units->total() }} satuan ditampilkan
                    {{ $showInactive ? '(termasuk nonaktif)' : '(satuan nonaktif disembunyikan)' }}
                </p>
            </div>
            @if ($showInactive)
                <a href="{{ route('admin.product-units.index') }}" class="text-xs font-bold text-[#31569e] hover:underline">Sembunyikan satuan nonaktif</a>
            @else
                <a href="{{ route('admin.product-units.index', ['include_inactive' => 1]) }}" class="text-xs font-bold text-[#31569e] hover:underline">Tampilkan satuan nonaktif</a>
            @endif
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[560px] text-left text-xs">
                <thead class="bg-[#eef3ff] text-[10px] font-bold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th scope="col" class="px-3 py-3">Nama satuan</th>
                        <th scope="col" class="px-3 py-3">Produk terkait</th>
                        <th scope="col" class="px-3 py-3">Status</th>
                        <th scope="col" class="px-3 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#edf0f7]">
                    @forelse ($units as $unit)
                        <tr>
                            <td class="px-3 py-3 font-bold text-[#202a3b]">{{ $unit->name }}</td>
                            <td class="px-3 py-3 text-slate-600">{{ $unit->products_count }}</td>
                            <td class="px-3 py-3">
                                <span class="rounded-full px-2.5 py-1 text-[10px] font-bold {{ $unit->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ $unit->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                            </td>
                            <td class="px-3 py-3 text-right">
                                <form method="POST" action="{{ route('admin.product-units.toggle-active', $unit) }}" onsubmit="return confirm('{{ $unit->is_active ? 'Nonaktifkan' : 'Aktifkan' }} satuan {{ addslashes($unit->name) }}?')">
                                    @csrf
                                    @method('PATCH')
                                    <button class="font-bold {{ $unit->is_active ? 'text-amber-700 hover:underline' : 'text-emerald-700 hover:underline' }}">{{ $unit->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-3 py-8 text-center text-slate-500">Tidak ada satuan pada filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $units->links() }}</div>
    </section>
@endsection
