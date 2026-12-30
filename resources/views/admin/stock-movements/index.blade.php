@extends('layouts.admin')

@section('title', 'Kartu Stok')

@section('content')
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#4162a5]">Persediaan</p>
            <h1 class="mt-1 text-2xl font-extrabold tracking-tight sm:text-3xl">Kartu Stok</h1>
            <p class="mt-1 text-sm text-slate-500">Riwayat perubahan stok, saldo sebelum, dan saldo sesudah setiap transaksi.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.stock-dispositions.create') }}" class="inline-flex min-h-10 items-center justify-center rounded-lg border border-rose-200 bg-white px-4 py-2 text-xs font-bold text-rose-700 hover:bg-rose-50">Catat barang rusak/retur</a>
            <a href="{{ route('admin.stock-opnames.index') }}" class="inline-flex min-h-10 items-center justify-center rounded-lg bg-[#12377f] px-4 py-2 text-xs font-bold text-white hover:bg-[#09296d]">Catat stock opname</a>
        </div>
    </div>

    <div class="mb-5 rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-xs leading-5 text-sky-900">
        Riwayat sebelum kartu stok diaktifkan diringkas sebagai <strong>Saldo awal migrasi</strong>. Pergerakan setelah itu dicatat dari barang masuk, checkout, pembatalan, barang rusak/retur, stok awal produk, dan stock opname.
    </div>

    <form method="GET" action="{{ route('admin.stock-movements.index') }}" class="mb-5 grid gap-3 rounded-xl border border-[#e6ebf5] bg-white p-4 shadow-sm sm:grid-cols-[minmax(0,1fr)_220px_auto]">
        <div>
            <label for="movement-product" class="sr-only">Filter produk</label>
            <select id="movement-product" name="product_id" class="w-full rounded-lg border-[#dce4f5] text-xs focus:border-[#31569e] focus:ring-[#31569e]">
                <option value="">Semua produk</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}" @selected((string) request('product_id') === (string) $product->id)>{{ $product->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="movement-type" class="sr-only">Filter jenis pergerakan</label>
            <select id="movement-type" name="movement_type" class="w-full rounded-lg border-[#dce4f5] text-xs focus:border-[#31569e] focus:ring-[#31569e]">
                <option value="">Semua jenis pergerakan</option>
                @foreach ($movementTypes as $type => $label)
                    <option value="{{ $type }}" @selected(request('movement_type') === $type)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex gap-2">
            <button class="min-h-9 rounded-lg bg-[#12377f] px-4 text-xs font-bold text-white hover:bg-[#09296d]">Filter</button>
            @if (request()->hasAny(['product_id', 'movement_type']))
                <a href="{{ route('admin.stock-movements.index') }}" class="inline-flex min-h-9 items-center rounded-lg border border-[#dce4f5] px-3 text-xs font-semibold text-slate-600 hover:bg-slate-50">Reset</a>
            @endif
        </div>
    </form>

    @if ($movements->isEmpty())
        <div class="rounded-xl border border-dashed border-[#dce4f5] bg-white px-5 py-10 text-center text-sm text-slate-500">Belum ada riwayat stok untuk filter ini.</div>
    @else
        <section class="overflow-hidden rounded-xl border border-[#e6ebf5] bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[1080px] text-left text-xs">
                    <thead class="bg-[#eef3ff] text-[10px] font-bold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th scope="col" class="px-3 py-3">Waktu</th>
                            <th scope="col" class="px-3 py-3">Produk</th>
                            <th scope="col" class="px-3 py-3">Jenis</th>
                            <th scope="col" class="px-3 py-3">Invoice / Surat Jalan Pemasok</th>
                            <th scope="col" class="px-3 py-3">Pemasok</th>
                            <th scope="col" class="px-3 py-3 text-right">Perubahan</th>
                            <th scope="col" class="px-3 py-3 text-right">Saldo</th>
                            <th scope="col" class="px-3 py-3">Dicatat oleh</th>
                            <th scope="col" class="px-3 py-3">Catatan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#edf0f7]">
                        @foreach ($movements as $movement)
                            <tr>
                                <td class="whitespace-nowrap px-3 py-3 text-slate-500">{{ $movement->created_at->format('d M Y, H:i') }}</td>
                                <td class="px-3 py-3 font-semibold text-[#202a3b]">{{ $movement->product->name }}</td>
                                <td class="px-3 py-3 text-slate-600">{{ $movementTypes[$movement->movement_type] ?? $movement->movement_type }}</td>
                                <td class="px-3 py-3 text-slate-600">{{ $movement->reference_label ?: '—' }}</td>
                                <td class="px-3 py-3 text-slate-600">{{ $movement->supplier?->name ?? '—' }}</td>
                                <td class="whitespace-nowrap px-3 py-3 text-right font-bold {{ $movement->quantity > 0 ? 'text-emerald-700' : ($movement->quantity < 0 ? 'text-rose-700' : 'text-slate-500') }}">
                                    {{ $movement->quantity > 0 ? '+' : '' }}{{ number_format($movement->quantity, 0, ',', '.') }} {{ $movement->product->unit }}
                                </td>
                                <td class="whitespace-nowrap px-3 py-3 text-right text-slate-600">{{ number_format($movement->stock_before, 0, ',', '.') }} → {{ number_format($movement->stock_after, 0, ',', '.') }} {{ $movement->product->unit }}</td>
                                <td class="px-3 py-3 text-slate-600">{{ $movement->recordedBy?->name ?? 'Sistem' }}</td>
                                <td class="max-w-[220px] px-3 py-3 text-slate-500">{{ $movement->notes ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-[#edf0f7] px-4 py-3 sm:px-5">{{ $movements->links() }}</div>
        </section>
    @endif
@endsection
