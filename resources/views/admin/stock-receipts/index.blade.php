@extends('layouts.admin')

@section('title', 'Barang Masuk')

@section('content')
    <div class="mb-6">
        <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#4162a5]">Persediaan</p>
        <h1 class="mt-1 text-2xl font-extrabold tracking-tight sm:text-3xl">Barang Masuk</h1>
        <p class="mt-1 text-sm text-slate-500">Catat pemasok, nomor invoice/surat jalan, dan jumlah produk yang diterima untuk memperbarui stok.</p>
    </div>

    @if (session('success'))
        <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ session('error') }}</div>
    @endif

    <section class="mb-8 rounded-xl border border-[#e6ebf5] bg-white p-4 shadow-sm sm:p-6">
        <h2 class="text-base font-bold text-[#202a3b]">Catat penerimaan baru</h2>
        <form method="POST" action="{{ route('admin.stock-receipts.store') }}" class="mt-4 space-y-5">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="supplier-id" class="mb-1.5 block text-xs font-semibold text-slate-700">Pemasok <span class="text-rose-600">*</span></label>
                    @if ($suppliers->isNotEmpty())
                        <select id="supplier-id" name="supplier_id" required class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]">
                            <option value="">Pilih pemasok</option>
                            @foreach ($suppliers as $supplier)
                                <option value="{{ $supplier->id }}" @selected(old('supplier_id') == $supplier->id)>{{ $supplier->name }}</option>
                            @endforeach
                        </select>
                    @else
                        <p class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">Tambahkan pemasok aktif sebelum mencatat barang masuk.</p>
                        <a href="{{ route('admin.suppliers.index') }}" class="mt-2 inline-flex text-xs font-bold text-[#31569e] hover:underline">Kelola pemasok</a>
                    @endif
                    @error('supplier_id')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="receipt-number" class="mb-1.5 block text-xs font-semibold text-slate-700">Nomor invoice / surat jalan pemasok</label>
                    <input id="receipt-number" name="receipt_number" type="text" value="{{ old('receipt_number') }}" maxlength="100" required class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]" placeholder="Contoh: INV-2026-001 atau SJ-PASOK-001">
                    <p class="mt-1 text-[10px] leading-4 text-slate-500">Masukkan nomor dokumen pembelian dari pemasok. Nomor ini dipakai pada Kartu Stok dan proses retur.</p>
                    @error('receipt_number')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                </div>
            </div>

            @error('quantities')<p class="text-xs text-rose-700">{{ $message }}</p>@enderror
            @if ($products->isEmpty())
                <p class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">Belum ada produk untuk dicatat.</p>
            @else
                <div class="overflow-x-auto rounded-lg border border-[#e6ebf5]">
                    <table class="w-full min-w-[560px] text-left text-xs">
                        <thead class="bg-[#eef3ff] text-[10px] font-bold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th scope="col" class="px-4 py-3">Produk</th>
                                <th scope="col" class="px-4 py-3 text-right">Stok saat ini</th>
                                <th scope="col" class="px-4 py-3">Jumlah diterima</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#edf0f7]">
                            @foreach ($products as $product)
                                <tr>
                                    <td class="px-4 py-3 font-semibold text-[#202a3b]">{{ $product->name }}</td>
                                    <td class="px-4 py-3 text-right text-slate-600">{{ $product->stock }} {{ $product->unit }}</td>
                                    <td class="px-4 py-3">
                                        <label for="quantity-{{ $product->id }}" class="sr-only">Jumlah {{ $product->name }} yang diterima</label>
                                        <input id="quantity-{{ $product->id }}" name="quantities[{{ $product->id }}]" type="number" min="0" max="1000000" step="1" value="{{ old('quantities.'.$product->id, 0) }}" class="w-36 rounded-lg border-[#dce4f5] text-xs focus:border-[#31569e] focus:ring-[#31569e]" aria-describedby="quantity-error-{{ $product->id }}">
                                        @error('quantities.'.$product->id)<p id="quantity-error-{{ $product->id }}" class="mt-1 text-[10px] text-rose-700">{{ $message }}</p>@enderror
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button @disabled($suppliers->isEmpty()) class="min-h-10 rounded-lg bg-[#12377f] px-4 py-2 text-xs font-bold text-white hover:bg-[#09296d] disabled:cursor-not-allowed disabled:opacity-50">Simpan barang masuk</button>
                    <a href="{{ route('admin.products.index') }}" class="inline-flex min-h-10 items-center justify-center rounded-lg border border-[#dce4f5] px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50">Kembali ke produk</a>
                </div>
            @endif
        </form>
    </section>

    <section>
        <div class="mb-3 flex items-center justify-between gap-3">
            <h2 class="text-base font-bold text-[#202a3b]">Riwayat barang masuk</h2>
            <span class="text-xs text-slate-500">{{ $receipts->total() }} nota</span>
        </div>
        @forelse ($receipts as $receipt)
            <article class="mb-3 rounded-xl border border-[#e6ebf5] bg-white p-4 shadow-sm sm:p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="font-bold text-[#202a3b]">Dokumen pemasok {{ $receipt->receipt_number }}</h3>
                        <p class="mt-1 text-[11px] text-slate-500">
                            {{ $receipt->created_at->format('d M Y, H:i') }}
                            · Pemasok: {{ $receipt->supplier?->name ?? 'Belum dicatat (nota lama)' }}
                            @if ($receipt->recordedBy)
                                · Dicatat oleh {{ $receipt->recordedBy->name }}
                            @endif
                        </p>
                    </div>
                    <span class="rounded-full bg-[#eef3ff] px-3 py-1 text-[10px] font-bold text-[#31569e]">{{ $receipt->items_sum_quantity }} dus/galon diterima</span>
                </div>
                <ul class="mt-3 space-y-1 border-t border-[#edf0f7] pt-3 text-xs text-slate-600">
                    @foreach ($receipt->items as $item)
                        <li class="flex justify-between gap-4"><span>{{ $item->product->name }}</span><span class="font-semibold">{{ $item->quantity }} {{ $item->product->unit }}</span></li>
                    @endforeach
                </ul>
            </article>
        @empty
            <div class="rounded-xl border border-dashed border-[#dce4f5] bg-white px-5 py-10 text-center text-sm text-slate-500">Belum ada riwayat barang masuk.</div>
        @endforelse
        <div class="mt-4">{{ $receipts->links() }}</div>
    </section>
@endsection
