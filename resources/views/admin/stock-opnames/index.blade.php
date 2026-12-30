@extends('layouts.admin')

@section('title', 'Stock Opname')

@section('content')
    <div class="mb-6">
        <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#4162a5]">Persediaan</p>
        <h1 class="mt-1 text-2xl font-extrabold tracking-tight sm:text-3xl">Stock Opname</h1>
        <p class="mt-1 text-sm text-slate-500">Bandingkan jumlah fisik dengan stok sistem. Selisih akan dicatat sebagai penyesuaian kartu stok.</p>
    </div>

    @if (session('success'))
        <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ session('error') }}</div>
    @endif

    <section class="mb-8 rounded-xl border border-[#e6ebf5] bg-white p-4 shadow-sm sm:p-6">
        <h2 class="text-base font-bold text-[#202a3b]">Hitung stok fisik</h2>
        <p class="mt-1 text-xs leading-5 text-slate-500">Isi hanya produk yang dihitung. Kosongkan produk lain; angka 0 berarti stok fisik benar-benar kosong. Produk nonaktif tetap ditampilkan jika masih memiliki stok.</p>
        @error('counts')<p class="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs text-rose-700">{{ $message }}</p>@enderror

        @if ($products->isEmpty())
            <p class="mt-4 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">Belum ada produk untuk dihitung.</p>
        @else
            <form method="POST" action="{{ route('admin.stock-opnames.store') }}" class="mt-4 space-y-4">
                @csrf
                <div class="overflow-x-auto rounded-lg border border-[#e6ebf5]">
                    <table class="w-full min-w-[620px] text-left text-xs">
                        <thead class="bg-[#eef3ff] text-[10px] font-bold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th scope="col" class="px-4 py-3">Produk</th>
                                <th scope="col" class="px-4 py-3 text-right">Stok sistem</th>
                                <th scope="col" class="px-4 py-3">Hitung fisik</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#edf0f7]">
                            @foreach ($products as $product)
                                <tr>
                                    <td class="px-4 py-3 font-semibold text-[#202a3b]">
                                        {{ $product->name }}
                                        @unless ($product->is_active)<span class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-[9px] font-bold text-slate-500">Nonaktif</span>@endunless
                                    </td>
                                    <td class="px-4 py-3 text-right text-slate-600">{{ number_format($product->stock, 0, ',', '.') }} {{ $product->unit }}</td>
                                    <td class="px-4 py-3">
                                        <label for="count-{{ $product->id }}" class="sr-only">Jumlah fisik {{ $product->name }}</label>
                                        <input id="count-{{ $product->id }}" name="counts[{{ $product->id }}]" type="number" min="0" max="4294967295" step="1" value="{{ old('counts.'.$product->id) }}" placeholder="Lewati" class="w-40 rounded-lg border-[#dce4f5] text-xs focus:border-[#31569e] focus:ring-[#31569e]">
                                        @error('counts.'.$product->id)<p class="mt-1 text-[10px] text-rose-700">{{ $message }}</p>@enderror
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div>
                    <label for="opname-notes" class="mb-1.5 block text-xs font-semibold text-slate-700">Catatan stock opname <span class="font-normal text-slate-500">(opsional)</span></label>
                    <textarea id="opname-notes" name="notes" rows="2" maxlength="1000" class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]" placeholder="Contoh: Penghitungan stok akhir bulan">{{ old('notes') }}</textarea>
                    @error('notes')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                </div>
                <button class="min-h-10 rounded-lg bg-[#12377f] px-4 py-2 text-xs font-bold text-white hover:bg-[#09296d]">Simpan hasil opname</button>
            </form>
        @endif
    </section>

    <section>
        <div class="mb-3 flex items-center justify-between gap-3">
            <h2 class="text-base font-bold text-[#202a3b]">Riwayat stock opname</h2>
            <span class="text-xs text-slate-500">{{ $opnames->total() }} pencatatan</span>
        </div>
        @forelse ($opnames as $opname)
            <article class="mb-3 rounded-xl border border-[#e6ebf5] bg-white p-4 shadow-sm sm:p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="font-bold text-[#202a3b]">Stock Opname #{{ $opname->id }}</h3>
                        <p class="mt-1 text-[11px] text-slate-500">
                            {{ $opname->created_at->format('d M Y, H:i') }}
                            · Dicatat oleh {{ $opname->recordedBy?->name ?? 'Sistem' }}
                            · {{ $opname->items->count() }} produk dihitung
                        </p>
                        @if ($opname->notes)<p class="mt-1 text-xs text-slate-600">{{ $opname->notes }}</p>@endif
                    </div>
                    <span class="rounded-full bg-[#eef3ff] px-3 py-1 text-[10px] font-bold text-[#31569e]">{{ $opname->items->where('stock_difference', '!=', 0)->count() }} selisih</span>
                </div>
                <div class="mt-3 overflow-x-auto border-t border-[#edf0f7] pt-3">
                    <table class="w-full min-w-[520px] text-left text-xs">
                        <thead class="text-[9px] font-bold uppercase tracking-wider text-slate-400">
                            <tr>
                                <th scope="col" class="py-2 pr-3">Produk</th>
                                <th scope="col" class="px-3 py-2 text-right">Sistem</th>
                                <th scope="col" class="px-3 py-2 text-right">Fisik</th>
                                <th scope="col" class="py-2 pl-3 text-right">Selisih</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#f1f3f8]">
                            @foreach ($opname->items as $item)
                                <tr>
                                    <td class="py-2 pr-3 font-medium text-slate-700">{{ $item->product->name }}</td>
                                    <td class="px-3 py-2 text-right text-slate-600">{{ number_format($item->system_stock, 0, ',', '.') }}</td>
                                    <td class="px-3 py-2 text-right text-slate-600">{{ number_format($item->counted_stock, 0, ',', '.') }}</td>
                                    <td class="py-2 pl-3 text-right font-bold {{ $item->stock_difference > 0 ? 'text-emerald-700' : ($item->stock_difference < 0 ? 'text-rose-700' : 'text-slate-500') }}">
                                        {{ $item->stock_difference > 0 ? '+' : '' }}{{ number_format($item->stock_difference, 0, ',', '.') }} {{ $item->product->unit }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </article>
        @empty
            <div class="rounded-xl border border-dashed border-[#dce4f5] bg-white px-5 py-10 text-center text-sm text-slate-500">Belum ada pencatatan stock opname.</div>
        @endforelse
        <div class="mt-4">{{ $opnames->links() }}</div>
    </section>
@endsection
