<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockMovementController extends Controller
{
    private const MOVEMENT_TYPES = [
        'opening_balance' => 'Saldo awal migrasi',
        'initial_stock' => 'Stok awal produk',
        'stock_in' => 'Barang masuk',
        'sale' => 'Penjualan',
        'cancellation_return' => 'Pengembalian pembatalan',
        'damaged_goods' => 'Barang rusak',
        'supplier_return' => 'Retur ke pemasok',
        'stock_opname' => 'Penyesuaian stock opname',
    ];

    public function index(Request $request): View
    {
        $validated = $request->validate([
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'movement_type' => ['nullable', 'string', 'in:'.implode(',', array_keys(self::MOVEMENT_TYPES))],
        ]);

        $movements = StockMovement::query()
            ->with(['product', 'recordedBy', 'supplier'])
            ->when($validated['product_id'] ?? null, fn ($query, $productId) => $query->where('product_id', $productId))
            ->when($validated['movement_type'] ?? null, fn ($query, $type) => $query->where('movement_type', $type))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();
        $products = Product::query()->orderBy('name')->get();
        $movementTypes = self::MOVEMENT_TYPES;

        return view('admin.stock-movements.index', compact('movements', 'products', 'movementTypes'));
    }
}
