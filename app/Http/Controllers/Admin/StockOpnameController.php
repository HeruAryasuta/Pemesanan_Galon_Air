<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockOpname;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StockOpnameController extends Controller
{
    public function index(): View
    {
        $products = Product::query()->orderBy('name')->get();
        $opnames = StockOpname::query()
            ->with(['items.product', 'recordedBy'])
            ->latest('id')
            ->paginate(10);

        return view('admin.stock-opnames.index', compact('products', 'opnames'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
            'counts' => ['required', 'array'],
            'counts.*' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
        ]);
        $counts = collect($validated['counts'])
            ->filter(fn ($count): bool => $count !== null && $count !== '')
            ->all();

        if ($counts === []) {
            throw ValidationException::withMessages([
                'counts' => 'Masukkan hasil hitung untuk setidaknya satu produk.',
            ]);
        }

        $adjustedProducts = DB::transaction(function () use ($request, $validated, $counts): int {
            $products = Product::query()
                ->whereIn('id', array_keys($counts))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== count($counts)) {
                throw ValidationException::withMessages([
                    'counts' => 'Satu atau beberapa produk tidak ditemukan. Muat ulang halaman lalu coba kembali.',
                ]);
            }

            $opname = StockOpname::create([
                'recorded_by' => $request->user()->id,
                'notes' => $validated['notes'] ?? null,
            ]);
            $adjusted = 0;

            foreach ($counts as $productId => $countedStock) {
                $product = $products->get((int) $productId);
                $stockBefore = $product->stock;
                $stockAfter = (int) $countedStock;
                $difference = $stockAfter - $stockBefore;
                $item = $opname->items()->create([
                    'product_id' => $product->id,
                    'system_stock' => $stockBefore,
                    'counted_stock' => $stockAfter,
                    'stock_difference' => $difference,
                ]);

                if ($difference === 0) {
                    continue;
                }

                $product->update(['stock' => $stockAfter]);
                StockMovement::create([
                    'product_id' => $product->id,
                    'recorded_by' => $request->user()->id,
                    'movement_type' => 'stock_opname',
                    'quantity' => $difference,
                    'stock_before' => $stockBefore,
                    'stock_after' => $stockAfter,
                    'reference_type' => 'stock_opname_item',
                    'reference_id' => $item->id,
                    'reference_label' => 'Stock Opname #'.$opname->id,
                    'notes' => $validated['notes'] ?? 'Penyesuaian hasil perhitungan fisik.',
                ]);
                $adjusted++;
            }

            return $adjusted;
        });

        $message = $adjustedProducts === 0
            ? 'Stock opname berhasil dicatat. Tidak ada selisih stok.'
            : "Stock opname berhasil dicatat. {$adjustedProducts} produk disesuaikan.";

        return redirect()->route('admin.stock-opnames.index')->with('success', $message);
    }
}
