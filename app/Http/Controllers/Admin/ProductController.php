<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockMovement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $products = Product::query()
            ->with('category')
            ->withCount('orderItems')
            ->withCount('stockReceiptItems')
            ->withCount('stockMovements')
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = trim((string) $request->string('search'));
                $query->where(function ($products) use ($search): void {
                    $products->where('name', 'like', "%{$search}%")
                        ->orWhereHas('category', fn ($categories) => $categories->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($request->filled('category'), fn ($query) => $query->where('category_id', $request->integer('category')))
            ->when($request->input('status') === 'active', fn ($query) => $query->where('is_active', true))
            ->when($request->input('status') === 'inactive', fn ($query) => $query->where('is_active', false))
            ->latest()
            ->paginate(15)
            ->withQueryString();
        $categories = Category::orderBy('name')->get();

        return view('admin.products.index', compact('products', 'categories'));
    }

    public function create(): View
    {
        $categories = Category::orderBy('name')->get();
        $units = $this->availableUnits();

        return view('admin.products.create', compact('categories', 'units'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validated($request, true);

        try {
            DB::transaction(function () use ($validated, $request): void {
                $validated['slug'] = Str::slug($validated['name']).'-'.uniqid();
                $validated['image_path'] = $this->storeImage($request);
                $product = Product::create($validated);
                $stock = $product->stock;

                StockMovement::create([
                    'product_id' => $product->id,
                    'recorded_by' => $request->user()->id,
                    'movement_type' => 'initial_stock',
                    'quantity' => $stock,
                    'stock_before' => 0,
                    'stock_after' => $stock,
                    'reference_type' => 'product',
                    'reference_id' => $product->id,
                    'reference_label' => 'Stok awal produk',
                    'notes' => 'Stok awal saat produk dibuat.',
                ]);
            });

            return redirect()->route('admin.products.index')->with('success', 'Produk berhasil ditambahkan.');
        } catch (\Throwable $e) {
            Log::error('Gagal membuat produk: '.$e->getMessage());

            return back()->withInput()->with('error', 'Gagal menyimpan produk.');
        }
    }

    public function edit(Product $product): View
    {
        $categories = Category::orderBy('name')->get();
        $units = $this->availableUnits($product);

        return view('admin.products.edit', compact('product', 'categories', 'units'));
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $validated = $this->validated($request, product: $product);

        try {
            $oldImage = $product->image_path;
            if ($request->hasFile('image')) {
                $validated['image_path'] = $this->storeImage($request);
            }

            $product->update($validated);
            if (isset($validated['image_path']) && $oldImage && Str::startsWith($oldImage, 'products/')) {
                Storage::disk('public')->delete($oldImage);
            }

            return redirect()->route('admin.products.index')->with('success', 'Produk berhasil diperbarui.');
        } catch (\Throwable $e) {
            Log::error('Gagal update produk #'.$product->id.': '.$e->getMessage());

            return back()->withInput()->with('error', 'Gagal memperbarui produk.');
        }
    }

    public function destroy(Product $product): RedirectResponse
    {
        try {
            if ($product->orderItems()->exists()) {
                return back()->with('error', 'Produk tidak bisa dihapus karena sudah memiliki riwayat pesanan.');
            }
            if ($product->stockReceiptItems()->exists()) {
                return back()->with('error', 'Produk tidak bisa dihapus karena sudah memiliki riwayat barang masuk.');
            }
            if ($product->stockMovements()->exists()) {
                return back()->with('error', 'Produk tidak bisa dihapus karena sudah memiliki riwayat stok.');
            }

            $imagePath = $product->image_path;
            $product->delete();
            if ($imagePath && Str::startsWith($imagePath, 'products/')) {
                Storage::disk('public')->delete($imagePath);
            }

            return back()->with('success', 'Produk berhasil dihapus.');
        } catch (\Throwable $e) {
            Log::error('Gagal hapus produk #'.$product->id.': '.$e->getMessage());

            return back()->with('error', 'Gagal menghapus produk.');
        }
    }

    public function toggleActive(Product $product): RedirectResponse
    {
        $product->update(['is_active' => ! $product->is_active]);

        return back()->with('success', $product->is_active ? 'Produk berhasil diaktifkan.' : 'Produk berhasil dinonaktifkan.');
    }

    private function storeImage(Request $request): ?string
    {
        if (! $request->hasFile('image')) {
            return null;
        }

        $path = $request->file('image')->store('products', 'public');
        if ($path === false) {
            throw new \RuntimeException('Gambar produk gagal disimpan.');
        }

        return $path;
    }

    private function availableUnits(?Product $product = null): Collection
    {
        return ProductUnit::query()
            ->where(function ($query) use ($product): void {
                $query->where('is_active', true);
                if ($product) {
                    $query->orWhere('name', $product->unit);
                }
            })
            ->orderBy('name')
            ->get();
    }

    private function validated(Request $request, bool $creating = false, ?Product $product = null): array
    {
        $categoryId = $request->input('category_id', $product?->category_id);
        $categorySlug = Category::query()->whereKey($categoryId)->value('slug');
        $unit = trim((string) $request->input('unit', $product?->unit));
        $minimumOrder = $categorySlug === 'air-galon' || $unit === 'dus'
            ? Product::CASE_MINIMUM_ORDER
            : 1;
        $rules = [
            'category_id' => ['required', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'integer', 'min:0'],
            'min_order' => ['sometimes', 'required', 'integer', 'min:'.$minimumOrder, 'max:100'],
            'unit' => ['required', 'string', 'max:50', function (string $attribute, mixed $value, \Closure $fail) use ($product): void {
                $unit = ProductUnit::query()->where('name', $value)->first();
                if (! $unit || (! $unit->is_active && $unit->name !== $product?->unit)) {
                    $fail('Pilih satuan yang aktif.');
                }
            }],
            'poin_muatan' => ['sometimes', 'numeric', 'min:0.01', 'max:99.99'],
            'length_cm' => ['nullable', 'numeric', 'gt:0', 'max:999999.99', 'required_with:width_cm,height_cm'],
            'width_cm' => ['nullable', 'numeric', 'gt:0', 'max:999999.99', 'required_with:length_cm,height_cm'],
            'height_cm' => ['nullable', 'numeric', 'gt:0', 'max:999999.99', 'required_with:length_cm,width_cm'],
            'weight_grams' => ['nullable', 'numeric', 'gt:0', 'max:99999999.99'],
            'image' => ['nullable', 'image', 'max:2048'],
            'is_active' => ['nullable', 'boolean'],
        ];
        if ($creating) {
            $rules['stock'] = ['required', 'integer', 'min:0'];
        }

        $validated = $request->validate($rules);
        if ($creating) {
            $validated['poin_muatan'] = (float) ($validated['poin_muatan'] ?? 1);
        }

        $validated['is_active'] = $request->boolean('is_active');

        return $validated;
    }
}
