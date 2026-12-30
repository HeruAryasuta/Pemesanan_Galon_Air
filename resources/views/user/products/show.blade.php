@extends('layouts.user')

@section('title', $product->name . ' | Padmatirta Wisesa Depo')

@section('content')
    @php($cartCount = array_sum(session('cart', [])))
    <div class="min-h-screen bg-[#f8f9ff]">
        <header class="bg-[#f8f9ff]">
            <nav class="mx-auto flex min-h-[53px] max-w-7xl flex-wrap items-center justify-between gap-x-4 px-3 py-1 sm:px-5 lg:flex-nowrap lg:px-8 lg:py-0" aria-label="Navigasi utama">
                <a href="{{ route('user.home') }}" class="order-1 shrink-0 text-[13px] font-extrabold tracking-tight text-[#09296d] sm:text-sm">Padmatirta Wisesa Depo</a>
                <div class="order-3 flex w-full justify-start overflow-x-auto sm:justify-center lg:order-2 lg:w-auto">
                    <x-user-navigation />
                </div>
                <div class="order-2 ml-auto flex shrink-0 items-center gap-1.5 lg:order-3">
                    <a href="{{ route('user.cart.index') }}" class="inline-flex items-center gap-1 rounded-md bg-[#edf2ff] px-2 py-1.5 text-[9px] font-bold text-[#09296d] transition hover:bg-[#dfe8ff]" aria-label="Keranjang, {{ $cartCount }} item">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 4h2l2.1 10.1a2 2 0 0 0 2 1.6h8.6a2 2 0 0 0 1.95-1.55L21 8H6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><circle cx="10" cy="19" r="1.4" fill="currentColor"/><circle cx="18" cy="19" r="1.4" fill="currentColor"/></svg>
                        Keranjang @if ($cartCount > 0)<span class="rounded-full bg-white px-1.5 py-0.5 text-[10px]">{{ $cartCount }}</span>@endif
                    </a>
                    @guest
                        <a href="{{ route('login') }}" class="rounded-md bg-[#09296d] px-2.5 py-1.5 text-[9px] font-bold text-white transition hover:bg-[#123a8e]">Login</a>
                    @else
                        <a href="{{ route('profile.edit') }}" class="rounded-md bg-[#09296d] px-2.5 py-1.5 text-[9px] font-bold text-white transition hover:bg-[#123a8e]">Akun</a>
                    @endguest
                </div>
            </nav>
        </header>

        <main class="mx-auto max-w-6xl px-4 py-5 sm:px-6 sm:py-8 lg:px-8">
            <nav class="mb-4 flex items-center gap-2 text-[10px] font-semibold text-slate-500" aria-label="Breadcrumb">
                <a href="{{ route('user.home') }}" class="hover:text-[#12377f]">Beranda</a>
                <span aria-hidden="true">/</span>
                <a href="{{ route('user.products.index') }}" class="hover:text-[#12377f]">Produk</a>
                <span aria-hidden="true">/</span>
                <span class="truncate text-slate-700" aria-current="page">{{ $product->name }}</span>
            </nav>

            @if (session('success') || session('error') || $errors->any())
                <div class="mb-4" role="status" aria-live="polite">
                    @if (session('success'))
                        <p class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">{{ session('success') }}</p>
                    @elseif (session('error'))
                        <p class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-800">{{ session('error') }}</p>
                    @else
                        <p class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-800">{{ $errors->first() }}</p>
                    @endif
                </div>
            @endif

            @php($minimumOrder = $product->minimumOrderQuantity())
            @php($maximumQuantity = max($minimumOrder, $product->stock))
            <section data-stock-product-card data-stock-product-id="{{ $product->id }}" data-stock-minimum="{{ $minimumOrder }}" data-stock-live-url="{{ route('user.products.stock') }}" data-delivery-holiday="{{ $deliveryHoliday ? 'true' : 'false' }}" class="grid gap-5 rounded-2xl border border-[#edf0f7] bg-white p-3 shadow-[0_5px_18px_rgba(29,48,99,0.05)] sm:p-5 md:grid-cols-2 md:gap-8" aria-labelledby="product-name">
                <div class="relative self-start overflow-hidden rounded-xl">
                    <x-product-image :product="$product" class="aspect-square rounded-xl" />
                    <span data-live-stock data-stock-product-id="{{ $product->id }}" data-stock-unit="{{ $product->unit }}" data-stock-live-url="{{ route('user.products.stock') }}" class="absolute right-3 top-3 rounded-full bg-white/90 px-3 py-1.5 text-[10px] font-bold text-[#12377f] shadow-sm" role="status" aria-label="Stok {{ $product->name }}: {{ $product->stock }} {{ $product->unit }}">
                        Stok: {{ number_format($product->stock, 0, ',', '.') }} {{ $product->unit }}
                    </span>
                </div>

                <div class="flex flex-col py-1 sm:py-2">
                    <a href="{{ route('user.products.index', ['category' => $product->category_id]) }}" class="w-fit rounded-full bg-[#edf2ff] px-3 py-1.5 text-[10px] font-bold text-[#214b9a] hover:bg-[#dfe8ff]">{{ $product->category->name }}</a>
                    <h1 id="product-name" class="mt-3 text-xl font-bold leading-tight tracking-tight text-[#172033] sm:text-2xl">{{ $product->name }}</h1>
                    <p class="mt-1 text-xs text-slate-500">Dijual per {{ $product->unit }}</p>
                    <p data-stock-min-label class="mt-1 text-xs text-slate-600">Minimal pemesanan: {{ $minimumOrder }} {{ $product->unit }}</p>

                    @if ($product->usesGallonPricing())
                        <div class="mt-5 space-y-1">
                            <p class="text-sm font-semibold text-slate-700">Harga eceran (50–99): Rp{{ number_format($product->price, 0, ',', '.') }} / {{ $product->unit }}</p>
                            <p class="text-2xl font-extrabold tracking-tight text-[#09296d]">Harga grosir (100+): Rp{{ number_format($product->wholesaleUnitPrice(), 0, ',', '.') }} / {{ $product->unit }}</p>
                            <p class="text-[10px] font-semibold text-emerald-700">Harga grosir 10% lebih rendah. Jumlah dihitung per produk.</p>
                        </div>
                    @else
                        <p class="mt-5 text-2xl font-extrabold tracking-tight text-[#09296d]">Rp{{ number_format($product->price, 0, ',', '.') }}</p>
                    @endif

                    <div class="mt-5 border-t border-[#edf0f7] pt-4">
                        <h2 class="text-xs font-bold text-[#253047]">Deskripsi Produk</h2>
                        <p class="mt-2 whitespace-pre-line text-xs leading-5 text-slate-600">{{ $product->description ?: 'Informasi produk akan segera diperbarui.' }}</p>
                    </div>

                    <div class="mt-4 flex items-center gap-2 text-[10px] text-slate-600">
                        <span data-stock-indicator="detail" class="h-2 w-2 rounded-full {{ $product->stock > 0 ? 'bg-emerald-500' : 'bg-rose-500' }}"></span>
                        <span data-stock-availability>Stok tersedia: {{ number_format($product->stock, 0, ',', '.') }} {{ $product->unit }}.</span>
                        @if ($deliveryHoliday)
                            <span>Produk sementara tidak tersedia karena pengiriman sedang libur.</span>
                        @endif
                    </div>

                    <p data-stock-live-status class="mt-2 text-[10px] text-slate-500" role="status" aria-live="polite"></p>

                    <form method="POST" action="{{ route('user.cart.store') }}" class="mt-5 flex flex-wrap items-end gap-3">
                        @csrf
                        <input type="hidden" name="product_id" value="{{ $product->id }}">
                        <div>
                            <label for="quantity" class="mb-1.5 block text-[10px] font-bold text-slate-700">Jumlah</label>
                            <input data-stock-quantity id="quantity" name="quantity" type="number" min="{{ $minimumOrder }}" max="{{ $maximumQuantity }}" value="{{ old('quantity', $minimumOrder) }}" data-current-stock="{{ $product->stock }}" data-current-min-order="{{ $minimumOrder }}" @disabled($product->stock < $minimumOrder || $deliveryHoliday) required class="w-24 rounded-lg border-[#e0e6f3] px-3 py-2 text-sm focus:border-[#31569e] focus:ring-[#31569e] disabled:bg-slate-100">
                        </div>
                        <button data-stock-add-button type="submit" @disabled($product->stock < $minimumOrder || $deliveryHoliday) class="inline-flex min-h-[40px] flex-1 items-center justify-center gap-2 rounded-lg bg-[#12377f] px-4 py-2 text-xs font-bold text-white transition hover:bg-[#09296d] disabled:cursor-not-allowed disabled:bg-slate-200 disabled:text-slate-500 sm:flex-none">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 4h2l2.1 10.1a2 2 0 0 0 2 1.6h8.6a2 2 0 0 0 1.95-1.55L21 8H6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><circle cx="10" cy="19" r="1.4" fill="currentColor"/><circle cx="18" cy="19" r="1.4" fill="currentColor"/></svg>
                            <span data-stock-button-label>{{ $deliveryHoliday ? 'Pengiriman Sedang Libur' : ($product->stock < 1 ? 'Stok Habis' : 'Tambah ke Keranjang') }}</span>
                        </button>
                    </form>

                    <a href="{{ route('user.products.index') }}" class="mt-4 w-fit text-[10px] font-semibold text-[#31569e] hover:underline">← Kembali ke katalog</a>
                </div>
            </section>

            @if ($relatedProducts->isNotEmpty())
                <section class="mt-8" aria-labelledby="related-products">
                    <div class="flex items-end justify-between gap-3">
                        <div>
                            <p class="text-[9px] font-bold uppercase tracking-[0.12em] text-[#4162a5]">Pilihan lainnya</p>
                            <h2 id="related-products" class="mt-1 text-lg font-bold text-[#1a2437]">Produk serupa</h2>
                        </div>
                        <a href="{{ route('user.products.index', ['category' => $product->category_id]) }}" class="text-[10px] font-bold text-[#31569e] hover:underline">Lihat semua</a>
                    </div>
                    <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
                        @foreach ($relatedProducts as $relatedProduct)
                            <x-product-card :product="$relatedProduct" />
                        @endforeach
                    </div>
                </section>
            @endif
        </main>

        <footer class="border-t border-[#dbe4f7] bg-[#e6edff]">
            <div class="mx-auto flex max-w-7xl flex-col gap-2 px-5 py-4 text-[9px] text-slate-600 sm:flex-row sm:items-center sm:justify-between sm:px-8 lg:px-8">
                <a href="{{ route('user.home') }}" class="font-bold text-[#09296d]">Padmatirta Wisesa Depo</a>
                <p>&copy; {{ now()->year }} Padmatirta Wisesa Depo. All rights reserved.</p>
                <a href="{{ route('user.home') }}#tentang-kami" class="font-semibold hover:text-[#09296d]">Area pengiriman</a>
            </div>
        </footer>
    </div>
@endsection
