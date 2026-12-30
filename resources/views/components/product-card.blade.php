@props(['product'])

@php($minimumOrder = $product->minimumOrderQuantity())
<article data-stock-product-card data-stock-product-id="{{ $product->id }}" data-stock-minimum="{{ $minimumOrder }}" data-stock-live-url="{{ route('user.products.stock') }}" data-delivery-holiday="{{ $deliveryHoliday ? 'true' : 'false' }}" class="group flex h-full flex-col overflow-hidden rounded-2xl border border-[#edf0f7] bg-white shadow-[0_4px_13px_rgba(29,48,99,0.05)] transition duration-200 hover:-translate-y-0.5 hover:shadow-md">
    <div class="relative">
        <a href="{{ route('user.products.show', $product) }}" class="block focus:outline-none focus:ring-2 focus:ring-inset focus:ring-[#31569e]" aria-label="Lihat detail {{ $product->name }}">
            <x-product-image :product="$product" class="transition duration-300 group-hover:brightness-[0.98]" />
        </a>
        <div class="absolute right-2 top-2 flex flex-col items-end gap-1">
            <span data-live-stock data-stock-product-id="{{ $product->id }}" data-stock-unit="{{ $product->unit }}" data-stock-live-url="{{ route('user.products.stock') }}" class="inline-flex items-center gap-1 rounded-full bg-white/90 px-2 py-1 text-[8px] font-bold text-[#12377f] shadow-sm" role="status" aria-label="Stok {{ $product->name }}: {{ $product->stock }} {{ $product->unit }}">
                <span data-stock-indicator="badge" class="h-1.5 w-1.5 rounded-full {{ $product->stock > 0 ? 'bg-[#12377f]' : 'bg-rose-500' }}"></span>
                Stok: {{ number_format($product->stock, 0, ',', '.') }} {{ $product->unit }}
            </span>
            @if ($deliveryHoliday)
                <span class="rounded-full bg-white/90 px-2 py-1 text-[8px] font-bold text-amber-800 shadow-sm">Pengiriman Libur</span>
            @endif
        </div>
    </div>

    <div class="flex flex-1 flex-col px-2.5 pb-2.5 pt-2">
        <p class="truncate text-[8px] font-semibold uppercase tracking-[0.08em] text-slate-500">{{ $product->category->name }}</p>
        <h3 class="mt-0.5 line-clamp-2 min-h-7 text-[9px] font-semibold leading-3.5 text-[#202a3b]">
            <a href="{{ route('user.products.show', $product) }}" class="rounded-sm hover:text-[#12377f] focus:outline-none focus:ring-2 focus:ring-[#31569e]">{{ $product->name }}</a>
        </h3>
        <p data-stock-min-label class="mt-0.5 text-[8px] text-slate-500">Minimal {{ $minimumOrder }} {{ $product->unit }}</p>
        <div class="mt-1.5 flex items-center justify-between gap-2">
            @if ($product->usesGallonPricing())
                <div class="min-w-0 text-[8px] leading-3.5">
                    <p class="font-semibold text-[#09296d]">50–99 {{ $product->unit }}: Rp{{ number_format($product->price, 0, ',', '.') }}</p>
                    <p class="font-bold text-emerald-700">100+ {{ $product->unit }}: Rp{{ number_format($product->wholesaleUnitPrice(), 0, ',', '.') }} · hemat 10%</p>
                </div>
            @else
                <p class="text-sm font-bold tracking-tight text-[#09296d] sm:text-base">Rp{{ number_format($product->price, 0, ',', '.') }}</p>
            @endif
            <form data-stock-cart-form method="POST" action="{{ route('user.cart.store') }}">
                @csrf
                <input type="hidden" name="product_id" value="{{ $product->id }}">
                <input data-stock-add-quantity type="hidden" name="quantity" value="{{ $minimumOrder }}">
                <button data-stock-add-button type="submit" @disabled($product->stock < $minimumOrder || $deliveryHoliday) class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[#12377f] text-white transition hover:bg-[#09296d] focus:outline-none focus:ring-2 focus:ring-[#31569e] focus:ring-offset-1 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400" aria-label="Tambah minimum {{ $minimumOrder }} {{ $product->unit }} {{ $product->name }} ke keranjang" title="{{ $deliveryHoliday ? 'Pengiriman sedang libur' : ($product->stock < $minimumOrder ? 'Stok kurang dari minimum pemesanan' : 'Tambah minimum '.$minimumOrder.' '.$product->unit) }}">
                    <svg class="h-3 w-3" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M10 4v12m-6-6h12" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </form>
        </div>
    </div>
</article>