<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\DeliveryAvailability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class CartController extends Controller
{
    public function index(): View
    {
        $cart = session('cart', []);
        $products = Product::with('category')->whereIn('id', array_keys($cart))->get()->keyBy('id');

        return view('user.cart.index', compact('cart', 'products'));
    }

    public function store(Request $request, DeliveryAvailability $deliveryAvailability): RedirectResponse
    {
        if ($deliveryAvailability->isOnHoliday()) {
            return back()->with('error', 'Pengiriman sedang libur. Produk sementara tidak tersedia untuk dipesan.');
        }

        $validatedProduct = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
        ]);
        $product = Product::with('category')->findOrFail($validatedProduct['product_id']);
        $quantityRules = ['required', 'integer', 'min:1'];
        $validated = $request->validate(['quantity' => $quantityRules]);

        try {
            if ($product->stock < $validated['quantity']) {
                return back()->with('error', 'Stok produk tidak mencukupi.');
            }

            $cart = session('cart', []);
            $newQuantity = ($cart[$product->id] ?? 0) + $validated['quantity'];

            if ($newQuantity < $product->minimumOrderQuantity()) {
                return back()->with('error', "Minimal pemesanan {$product->minimumOrderQuantity()} {$product->unit} untuk {$product->name}.");
            }

            if ($product->stock < $newQuantity) {
                return back()->with('error', 'Jumlah produk melebihi stok yang tersedia.');
            }

            $cart[$product->id] = $newQuantity;
            session(['cart' => $cart]);

            return back()->with('success', 'Produk berhasil ditambahkan ke keranjang.');
        } catch (\Throwable $e) {
            Log::error('Gagal menambah item ke cart: '.$e->getMessage());

            return back()->with('error', 'Terjadi kesalahan, silakan coba lagi.');
        }
    }

    public function update(Request $request, DeliveryAvailability $deliveryAvailability, int $productId): JsonResponse|RedirectResponse
    {
        if ($deliveryAvailability->isOnHoliday()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Pengiriman sedang libur. Produk sementara tidak tersedia untuk dipesan.',
                ], 422);
            }

            return back()->with('error', 'Pengiriman sedang libur. Produk sementara tidak tersedia untuk dipesan.');
        }

        $cart = session('cart', []);

        if (! isset($cart[$productId])) {
            return back()->with('error', 'Item tidak ditemukan di keranjang.');
        }

        $product = Product::with('category')->find($productId);

        if (! $product) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Jumlah produk melebihi stok yang tersedia.'], 422);
            }

            return back()->with('error', 'Jumlah produk melebihi stok yang tersedia.');
        }

        $quantityRules = ['required', 'integer', 'min:1'];
        $validated = $request->validate(['quantity' => $quantityRules]);

        if ($validated['quantity'] < $product->minimumOrderQuantity()) {
            $message = "Minimal pemesanan {$product->minimumOrderQuantity()} {$product->unit} untuk {$product->name}.";
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 422);
            }

            return back()->with('error', $message);
        }

        if (! $product || $product->stock < $validated['quantity']) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Jumlah produk melebihi stok yang tersedia.',
                ], 422);
            }

            return back()->with('error', 'Jumlah produk melebihi stok yang tersedia.');
        }

        $cart[$productId] = $validated['quantity'];
        session(['cart' => $cart]);

        if ($request->expectsJson()) {
            return response()->json([
                'quantity' => $validated['quantity'],
                'cart_count' => array_sum($cart),
                'unit_price' => $product->unitPriceForQuantity($validated['quantity']),
                'pricing_tier' => $product->pricingTierForQuantity($validated['quantity']),
                'subtotal' => Product::query()
                    ->with('category')
                    ->whereIn('id', array_keys($cart))
                    ->get(['id', 'category_id', 'price'])
                    ->sum(fn (Product $item): int => $item->unitPriceForQuantity((int) $cart[$item->id]) * (int) $cart[$item->id]),
            ]);
        }

        return back()->with('success', 'Keranjang diperbarui.');
    }

    public function destroy(int $productId): RedirectResponse
    {
        $cart = session('cart', []);
        unset($cart[$productId]);
        session(['cart' => $cart]);

        return back()->with('success', 'Item dihapus dari keranjang.');
    }
}
