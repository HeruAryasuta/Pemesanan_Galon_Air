@extends('layouts.admin')

@section('title', 'Barang Rusak / Retur')

@section('content')
    <div class="mb-6">
        <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#4162a5]">Persediaan</p>
        <h1 class="mt-1 text-2xl font-extrabold tracking-tight sm:text-3xl">Barang Rusak / Retur ke Pemasok</h1>
        <p class="mt-1 text-sm text-slate-500">Catat unit yang tidak lagi layak jual. Catatan ini mengurangi stok dan tidak menambah transaksi penjualan atau pendapatan.</p>
    </div>

    <section class="max-w-3xl rounded-xl border border-[#e6ebf5] bg-white p-4 shadow-sm sm:p-6">
        <div class="mb-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-xs leading-5 text-amber-900">
            Jumlah mengikuti satuan penjualan produk. Jika satu botol dalam satu dus rusak, catat satu dus sebagai rusak.
        </div>

        <form method="POST" action="{{ route('admin.stock-dispositions.store') }}" class="space-y-5">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="disposition-type" class="mb-1.5 block text-xs font-semibold text-slate-700">Jenis pencatatan <span class="text-rose-600">*</span></label>
                    <select id="disposition-type" name="disposition_type" required class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]">
                        <option value="damaged_goods" @selected(old('disposition_type', 'damaged_goods') === 'damaged_goods')>Barang rusak</option>
                        <option value="supplier_return" @selected(old('disposition_type') === 'supplier_return')>Retur ke pemasok</option>
                    </select>
                    @error('disposition_type')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="supplier-id" class="mb-1.5 block text-xs font-semibold text-slate-700">Pemasok <span class="text-slate-400">(wajib untuk retur)</span></label>
                    <select id="supplier-id" name="supplier_id" class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]">
                        <option value="">Pilih pemasok</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected(old('supplier_id') == $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                    @if ($suppliers->isEmpty())
                        <p class="mt-1 text-[11px] text-slate-500">Belum ada pemasok aktif. <a href="{{ route('admin.suppliers.index') }}" class="font-bold text-[#31569e] hover:underline">Kelola pemasok</a></p>
                    @endif
                    @error('supplier_id')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                </div>
            </div>

            <div>
                <label for="product-id" class="mb-1.5 block text-xs font-semibold text-slate-700">Produk <span class="text-rose-600">*</span></label>
                <select id="product-id" name="product_id" required class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]">
                    <option value="">Pilih produk</option>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}" @selected(old('product_id') == $product->id)>{{ $product->name }} — stok {{ $product->stock }} {{ $product->unit }}</option>
                    @endforeach
                </select>
                @error('product_id')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                @if ($products->isEmpty())
                    <p class="mt-1 text-[11px] text-slate-500">Belum ada produk yang dapat dicatat.</p>
                @endif
            </div>

            <div>
                <label for="quantity" class="mb-1.5 block text-xs font-semibold text-slate-700">Jumlah dus/galon <span class="text-rose-600">*</span></label>
                <input id="quantity" name="quantity" type="number" min="1" step="1" value="{{ old('quantity') }}" required class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]" placeholder="Contoh: 1">
                @error('quantity')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                <p class="mt-1 text-[10px] leading-4 text-slate-500">Untuk retur, catat sesuai jumlah dus/galon yang dikembalikan ke pemasok.</p>
            </div>

            <div>
                <label for="notes" class="mb-1.5 block text-xs font-semibold text-slate-700">Catatan <span class="text-slate-400">(opsional)</span></label>
                <textarea id="notes" name="notes" rows="3" maxlength="1000" class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]" placeholder="Contoh: kemasan bocor saat pemeriksaan">{{ old('notes') }}</textarea>
                @error('notes')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
            </div>

            <div class="flex flex-wrap gap-2 border-t border-[#edf0f7] pt-4">
                <button @disabled($products->isEmpty()) class="min-h-10 rounded-lg bg-rose-700 px-4 py-2 text-xs font-bold text-white hover:bg-rose-800 disabled:cursor-not-allowed disabled:opacity-50">Simpan pengurangan stok</button>
                <a href="{{ route('admin.stock-movements.index') }}" class="inline-flex min-h-10 items-center justify-center rounded-lg border border-[#dce4f5] px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50">Kembali ke kartu stok</a>
            </div>
        </form>
    </section>
@endsection
