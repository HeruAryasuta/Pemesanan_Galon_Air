@php($selectedCategory = $categories->firstWhere('id', (int) old('category_id', $product?->category_id)))
@php($isGallonCategory = $selectedCategory?->slug === 'air-galon')
<div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_300px]">
    <div class="space-y-4">
        <section class="space-y-4 rounded-xl border border-[#e6ebf5] bg-white p-4 shadow-sm sm:p-5">
            <div>
                <label for="product-name" class="mb-1.5 block text-xs font-semibold text-slate-700">Nama produk</label>
                <input id="product-name" name="name" type="text" value="{{ old('name', $product?->name) }}" maxlength="255" required class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]" placeholder="Contoh: Air Galon 19 Liter">
                @error('name')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="product-category" class="mb-1.5 block text-xs font-semibold text-slate-700">Kategori</label>
                <select id="product-category" name="category_id" required class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]">
                    <option value="">Pilih kategori</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) old('category_id', $product?->category_id) === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
                @error('category_id')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                @if ($categories->isEmpty())<p class="mt-2 text-xs text-amber-700">Belum ada kategori. Tambahkan kategori terlebih dahulu sebelum membuat produk.</p>@endif
            </div>
            <div>
                <label for="product-description" class="mb-1.5 block text-xs font-semibold text-slate-700">Deskripsi <span class="font-normal text-slate-500">(opsional)</span></label>
                <textarea id="product-description" name="description" rows="5" class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]" placeholder="Informasi singkat tentang produk">{{ old('description', $product?->description) }}</textarea>
                @error('description')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
            </div>
        </section>

        <section class="rounded-xl border border-[#e6ebf5] bg-white p-4 shadow-sm sm:p-5">
            <h2 class="text-sm font-bold text-[#202a3b]">Foto produk</h2>
            @if ($product?->image_path)
                <div class="mt-3 flex items-center gap-4">
                    <x-product-image :product="$product" class="h-24 w-28 rounded-xl border border-[#edf0f7]" />
                    <p class="text-xs leading-5 text-slate-500">Foto saat ini. Unggah gambar baru jika ingin menggantinya.</p>
                </div>
            @endif
            <label for="product-image" class="mt-4 block text-xs font-semibold text-slate-700">Unggah gambar (JPEG, PNG, WebP; maks. 2 MB)</label>
            <input id="product-image" name="image" type="file" accept="image/jpeg,image/png,image/webp" data-product-image-input class="mt-2 block w-full rounded-lg border border-[#dce4f5] bg-white text-xs text-slate-600 file:mr-4 file:border-0 file:bg-[#edf2ff] file:px-4 file:py-2.5 file:text-xs file:font-bold file:text-[#31569e]">
            <p class="mt-1 text-[10px] leading-4 text-slate-500">Untuk gambar dari browser, unduh/simpan gambarnya ke perangkat terlebih dahulu, lalu pilih file di sini.</p>
            <div data-product-image-preview-container class="mt-3 hidden items-center gap-3 rounded-lg bg-slate-50 p-2.5">
                <img data-product-image-preview alt="Pratinjau gambar produk baru" class="h-16 w-20 rounded-md border border-[#e6ebf5] bg-white object-contain p-1">
                <p data-product-image-preview-name class="text-xs font-semibold text-emerald-700" role="status" aria-live="polite"></p>
            </div>
            @error('image')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
        </section>
    </div>

    <aside class="space-y-4">
        <section class="space-y-4 rounded-xl border border-[#e6ebf5] bg-white p-4 shadow-sm sm:p-5">
            <h2 class="text-sm font-bold text-[#202a3b]">Harga & stok</h2>
            <div>
                <label for="product-price" class="mb-1.5 block text-xs font-semibold text-slate-700">Harga satuan (Rp)</label>
                <input id="product-price" name="price" type="number" min="0" step="1" value="{{ old('price', $product?->price) }}" required class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]" placeholder="21000">
                <p class="mt-1 text-[10px] leading-4 text-slate-500">Untuk kategori Air Galon, harga ini adalah harga eceran 50–99; jumlah 100+ otomatis mendapat potongan grosir 10%.</p>
                @error('price')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
            </div>
            <div>
                @if ($product)
                    <p class="mb-1.5 text-xs font-semibold text-slate-700">Stok saat ini</p>
                    <p class="rounded-lg border border-[#dce4f5] bg-slate-50 px-3 py-2 text-sm font-bold text-slate-700">{{ $product->stock }} {{ $product->unit }}</p>
                    <a href="{{ route('admin.stock-receipts.index') }}" class="mt-2 inline-flex text-xs font-semibold text-[#31569e] hover:underline">Catat barang masuk</a>
                @else
                    <label for="product-stock" class="mb-1.5 block text-xs font-semibold text-slate-700">Stok awal</label>
                    <input id="product-stock" name="stock" type="number" min="0" step="1" value="{{ old('stock', 0) }}" required class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]">
                    @error('stock')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                @endif
            </div>
            <div>
                <label for="product-unit" class="mb-1.5 block text-xs font-semibold text-slate-700">Satuan</label>
                @if ($units->isNotEmpty())
                    <select id="product-unit" name="unit" required class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]">
                        <option value="">Pilih satuan</option>
                        @foreach ($units as $unit)
                            <option value="{{ $unit->name }}" @selected(old('unit', $product?->unit ?? 'pcs') === $unit->name)>{{ $unit->name }}{{ $unit->is_active ? '' : ' (Nonaktif - produk ini)' }}</option>
                        @endforeach
                    </select>
                @else
                    <p class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">Belum ada satuan aktif.</p>
                @endif
                @error('unit')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                <a href="{{ route('admin.product-units.index') }}" class="mt-2 inline-flex text-xs font-semibold text-[#31569e] hover:underline">Kelola satuan</a>
            </div>
            <div>
                <label for="product-load-point" class="mb-1.5 block text-xs font-semibold text-slate-700">Poin muatan</label>
                <input id="product-load-point" name="poin_muatan" type="number" min="0.01" max="99.99" step="0.01" value="{{ old('poin_muatan', $product?->poin_muatan ?? 1) }}" required class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]">
                <p class="mt-1 text-[10px] leading-4 text-slate-500">Nilai muatan satu item untuk perhitungan kapasitas kendaraan. Galon/dus 1.5L: 1.00; dus botol kecil/gelas: 0.50; LPG sesuai master produk.</p>
                @error('poin_muatan')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="product-min-order" class="mb-1.5 block text-xs font-semibold text-slate-700">Minimal pemesanan</label>
                <input id="product-min-order" name="min_order" type="number" min="{{ $isGallonCategory || old('unit', $product?->unit) === 'dus' ? 50 : 1 }}" max="100" step="1" value="{{ old('min_order', $product?->minimumOrderQuantity() ?? (in_array(old('unit', $product?->unit), ['dus'], true) || $isGallonCategory ? 50 : 10)) }}" required class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]">
                <p class="mt-1 text-[10px] leading-4 text-slate-500">Minimal kategori Air Galon dan satuan dus adalah 50 per produk. Produk lain tetap mengikuti minimum yang ditetapkan (1–100 unit).</p>
                @error('min_order')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
            </div>
        </section>

        <section class="space-y-4 rounded-xl border border-[#e6ebf5] bg-white p-4 shadow-sm sm:p-5">
            <div>
                <h2 class="text-sm font-bold text-[#202a3b]">Dimensi produk <span class="font-normal text-slate-500">(opsional)</span></h2>
                <p class="mt-1 text-[10px] leading-4 text-slate-500">Masukkan panjang, lebar, dan tinggi dalam cm. Jika mengisi salah satunya, ketiganya wajib dilengkapi. Berat dalam gram.</p>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="product-length" class="mb-1.5 block text-xs font-semibold text-slate-700">Panjang (cm)</label>
                    <input id="product-length" name="length_cm" type="number" min="0.01" max="999999.99" step="0.01" value="{{ old('length_cm', $product?->length_cm) }}" class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]">
                    @error('length_cm')<p class="mt-1 text-[10px] text-rose-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="product-width" class="mb-1.5 block text-xs font-semibold text-slate-700">Lebar (cm)</label>
                    <input id="product-width" name="width_cm" type="number" min="0.01" max="999999.99" step="0.01" value="{{ old('width_cm', $product?->width_cm) }}" class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]">
                    @error('width_cm')<p class="mt-1 text-[10px] text-rose-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="product-height" class="mb-1.5 block text-xs font-semibold text-slate-700">Tinggi (cm)</label>
                    <input id="product-height" name="height_cm" type="number" min="0.01" max="999999.99" step="0.01" value="{{ old('height_cm', $product?->height_cm) }}" class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]">
                    @error('height_cm')<p class="mt-1 text-[10px] text-rose-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="product-weight" class="mb-1.5 block text-xs font-semibold text-slate-700">Berat (gram)</label>
                    <input id="product-weight" name="weight_grams" type="number" min="0.01" max="99999999.99" step="0.01" value="{{ old('weight_grams', $product?->weight_grams) }}" class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]">
                    @error('weight_grams')<p class="mt-1 text-[10px] text-rose-700">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <section class="rounded-xl border border-[#e6ebf5] bg-white p-4 shadow-sm sm:p-5">
            <label class="flex cursor-pointer items-start gap-3">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $product?->is_active ?? true)) class="mt-0.5 h-4 w-4 rounded border-slate-300 text-[#12377f] focus:ring-[#31569e]">
                <span>
                    <span class="block text-xs font-bold text-[#202a3b]">Produk aktif</span>
                    <span class="mt-1 block text-[10px] leading-4 text-slate-500">Produk aktif dapat dilihat dan dipesan pelanggan jika stok tersedia.</span>
                </span>
            </label>
        </section>

        <div class="flex flex-col gap-2">
            <button @disabled($categories->isEmpty() || $units->isEmpty()) class="min-h-10 rounded-lg bg-[#12377f] px-4 py-2 text-xs font-bold text-white hover:bg-[#09296d] disabled:cursor-not-allowed disabled:opacity-50">{{ $submitLabel }}</button>
            <a href="{{ route('admin.products.index') }}" class="inline-flex min-h-10 items-center justify-center rounded-lg border border-[#dce4f5] px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50">Batal</a>
        </div>
    </aside>
</div>
