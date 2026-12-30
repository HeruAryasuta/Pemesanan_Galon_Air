<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StockDispositionController extends Controller
{
    public function create(): View
    {
        $products = Product::query()->orderBy('name')->get();
        $suppliers = Supplier::query()->where('is_active', true)->orderBy('name')->get();

        return view('admin.stock-dispositions.create', compact('products', 'suppliers'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'disposition_type' => ['required', Rule::in(['damaged_goods', 'supplier_return'])],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'supplier_id' => [
                'nullable',
                'required_if:disposition_type,supplier_return',
                'integer',
                Rule::exists('suppliers', 'id')->where('is_active', true),
            ],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $movement = DB::transaction(function () use ($request, $validated): StockMovement {
            $product = Product::query()
                ->whereKey($validated['product_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $supplier = null;

            if ($validated['disposition_type'] === 'supplier_return') {
                $supplier = Supplier::query()
                    ->whereKey($validated['supplier_id'])
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();

                if (! $supplier) {
                    throw ValidationException::withMessages([
                        'supplier_id' => 'Pilih pemasok aktif untuk mencatat retur.',
                    ]);
                }
            }

            $quantity = (int) $validated['quantity'];
            $stockBefore = (int) $product->stock;

            if ($quantity > $stockBefore) {
                throw ValidationException::withMessages([
                    'quantity' => "Jumlah melebihi stok layak jual saat ini ({$stockBefore} {$product->unit}).",
                ]);
            }

            $stockAfter = $stockBefore - $quantity;
            $product->update(['stock' => $stockAfter]);

            $isSupplierReturn = $validated['disposition_type'] === 'supplier_return';
            $reason = $isSupplierReturn
                ? 'Retur ke pemasok'
                : 'Barang rusak';

            return StockMovement::create([
                'product_id' => $product->id,
                'supplier_id' => $supplier?->id,
                'recorded_by' => $request->user()->id,
                'movement_type' => $validated['disposition_type'],
                'quantity' => -$quantity,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'reference_type' => 'stock_disposition',
                'reference_label' => $reason,
                'notes' => filled($validated['notes'] ?? null)
                    ? $validated['notes']
                    : $reason.'; dikeluarkan dari stok layak jual, bukan penjualan.',
            ]);
        });

        return redirect()
            ->route('admin.stock-movements.index', ['product_id' => $movement->product_id])
            ->with('success', $movement->movement_type === 'supplier_return'
                ? 'Retur ke pemasok berhasil dicatat dan stok layak jual dikurangi.'
                : 'Barang rusak berhasil dicatat dan stok layak jual dikurangi.');
    }
}
