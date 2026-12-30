@extends('layouts.admin')

@section('title', 'Master Pemasok')

@section('content')
    @php($isEditing = $editingSupplier !== null)
    <div class="mb-6">
        <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#4162a5]">Master data</p>
        <h1 class="mt-1 text-2xl font-extrabold tracking-tight sm:text-3xl">Master Pemasok</h1>
        <p class="mt-1 text-sm text-slate-500">Kelola pemasok resmi dan hubungkan penerimaan stok dengan sumber barangnya.</p>
    </div>

    <section class="mb-6 rounded-xl border border-[#e6ebf5] bg-white p-4 shadow-sm sm:p-6">
        <h2 class="text-base font-bold text-[#202a3b]">{{ $isEditing ? 'Ubah data pemasok' : 'Tambah pemasok' }}</h2>
        <form method="POST" action="{{ $isEditing ? route('admin.suppliers.update', $editingSupplier) : route('admin.suppliers.store') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
            @csrf
            @if ($isEditing)
                @method('PUT')
            @endif
            <div>
                <label for="supplier-name" class="mb-1.5 block text-xs font-semibold text-slate-700">Nama pemasok <span class="text-rose-600">*</span></label>
                <input id="supplier-name" name="name" type="text" maxlength="255" value="{{ old('name', $editingSupplier?->name) }}" required class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]">
                @error('name')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="supplier-contact" class="mb-1.5 block text-xs font-semibold text-slate-700">Nama kontak</label>
                <input id="supplier-contact" name="contact_name" type="text" maxlength="255" value="{{ old('contact_name', $editingSupplier?->contact_name) }}" class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]">
                @error('contact_name')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="supplier-phone" class="mb-1.5 block text-xs font-semibold text-slate-700">Nomor telepon</label>
                <input id="supplier-phone" name="phone" type="tel" maxlength="30" value="{{ old('phone', $editingSupplier?->phone) }}" class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]">
                @error('phone')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="supplier-email" class="mb-1.5 block text-xs font-semibold text-slate-700">Email</label>
                <input id="supplier-email" name="email" type="email" maxlength="255" value="{{ old('email', $editingSupplier?->email) }}" class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]">
                @error('email')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-2">
                <label for="supplier-address" class="mb-1.5 block text-xs font-semibold text-slate-700">Alamat</label>
                <textarea id="supplier-address" name="address" rows="2" maxlength="5000" class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]">{{ old('address', $editingSupplier?->address) }}</textarea>
                @error('address')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-2">
                <label for="supplier-notes" class="mb-1.5 block text-xs font-semibold text-slate-700">Catatan</label>
                <textarea id="supplier-notes" name="notes" rows="2" maxlength="5000" class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]">{{ old('notes', $editingSupplier?->notes) }}</textarea>
                @error('notes')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3 sm:col-span-2">
                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $editingSupplier?->is_active ?? true)) class="rounded border-slate-300 text-[#12377f] focus:ring-[#31569e]">
                    Aktif (dapat dipilih untuk barang masuk)
                </label>
                <div class="flex gap-2">
                    @if ($isEditing)
                        <a href="{{ route('admin.suppliers.index') }}" class="inline-flex min-h-10 items-center justify-center rounded-lg border border-[#dce4f5] px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50">Batal</a>
                    @endif
                    <button class="min-h-10 rounded-lg bg-[#12377f] px-4 py-2 text-xs font-bold text-white hover:bg-[#09296d]">{{ $isEditing ? 'Simpan perubahan' : 'Tambah pemasok' }}</button>
                </div>
            </div>
        </form>
    </section>

    <section class="rounded-xl border border-[#e6ebf5] bg-white p-4 shadow-sm sm:p-6">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-bold text-[#202a3b]">Daftar pemasok</h2>
                <p class="mt-1 text-xs text-slate-500">{{ $suppliers->total() }} pemasok terdaftar</p>
            </div>
            <form method="GET" action="{{ route('admin.suppliers.index') }}" class="flex gap-2">
                <label for="supplier-search" class="sr-only">Cari pemasok</label>
                <input id="supplier-search" name="search" type="search" value="{{ request('search') }}" placeholder="Cari nama, kontak, telepon" class="w-56 rounded-lg border-[#dce4f5] text-xs focus:border-[#31569e] focus:ring-[#31569e]">
                <button class="rounded-lg border border-[#dce4f5] px-3 text-xs font-bold text-[#31569e] hover:bg-slate-50">Cari</button>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[700px] text-left text-xs">
                <thead class="bg-[#eef3ff] text-[10px] font-bold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th scope="col" class="px-3 py-3">Pemasok</th>
                        <th scope="col" class="px-3 py-3">Kontak</th>
                        <th scope="col" class="px-3 py-3">Riwayat nota</th>
                        <th scope="col" class="px-3 py-3">Status</th>
                        <th scope="col" class="px-3 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#edf0f7]">
                    @forelse ($suppliers as $supplier)
                        <tr>
                            <td class="px-3 py-3">
                                <p class="font-bold text-[#202a3b]">{{ $supplier->name }}</p>
                                @if ($supplier->email)<p class="mt-1 text-[10px] text-slate-500">{{ $supplier->email }}</p>@endif
                            </td>
                            <td class="px-3 py-3 text-slate-600">
                                {{ $supplier->contact_name ?: '—' }}
                                @if ($supplier->phone)<p class="mt-1 text-[10px]">{{ $supplier->phone }}</p>@endif
                            </td>
                            <td class="px-3 py-3 text-slate-600">{{ $supplier->stock_receipts_count }} nota</td>
                            <td class="px-3 py-3">
                                <span class="rounded-full px-2.5 py-1 text-[10px] font-bold {{ $supplier->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ $supplier->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                            </td>
                            <td class="px-3 py-3 text-right">
                                <a href="{{ route('admin.suppliers.edit', $supplier) }}" class="font-bold text-[#31569e] hover:underline">Edit</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-8 text-center text-slate-500">Belum ada pemasok. Tambahkan pemasok melalui formulir di atas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $suppliers->links() }}</div>
    </section>
@endsection
