<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockReceipt;
use App\Models\Supplier;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StockReceiptController extends Controller
{
    public function index(): View
    {
        $products = Product::query()->orderBy('name')->get();
        $suppliers = Supplier::query()->where('is_active', true)->orderBy('name')->get();
        $receipts = StockReceipt::query()
            ->with(['items.product', 'recordedBy', 'supplier'])
            ->withSum('items', 'quantity')
            ->latest()
            ->paginate(10);

        return view('admin.stock-receipts.index', compact('products', 'receipts', 'suppliers'));
    }

    public function store(Request $request): RedirectResponse
    {
        $receiptNumber = $request->input('receipt_number');
        if (is_string($receiptNumber)) {
            $request->merge(['receipt_number' => trim($receiptNumber)]);
        }

        $validated = $request->validate([
            'receipt_number' => ['required', 'string', 'max:100', 'unique:stock_receipts,receipt_number'],
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id,is_active,1'],
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ]);

        $quantities = collect($validated['quantities'])
            ->mapWithKeys(fn ($quantity, $productId): array => [(string) $productId => (int) ($quantity ?? 0)])
            ->filter(fn (int $quantity): bool => $quantity > 0);

        if ($quantities->isEmpty()) {
            throw ValidationException::withMessages([
                'quantities' => 'Masukkan jumlah barang untuk setidaknya satu produk.',
            ]);
        }

        try {
            DB::transaction(function () use ($request, $validated, $quantities): void {
                $products = Product::query()
                    ->whereIn('id', $quantities->keys())
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy(fn (Product $product): string => (string) $product->id);

                if ($products->count() !== $quantities->count()) {
                    throw ValidationException::withMessages([
                        'quantities' => 'Satu atau beberapa produk tidak ditemukan. Muat ulang halaman lalu coba kembali.',
                    ]);
                }

                $receipt = StockReceipt::create([
                    'receipt_number' => $validated['receipt_number'],
                    'supplier_id' => $validated['supplier_id'],
                    'recorded_by' => $request->user()->id,
                ]);

                foreach ($quantities as $productId => $quantity) {
                    $product = $products->get((string) $productId);
                    $receiptItem = $receipt->items()->create([
                        'product_id' => $product->id,
                        'quantity' => $quantity,
                    ]);
                    $stockBefore = $product->stock;
                    $stockAfter = $stockBefore + $quantity;
                    $product->increment('stock', $quantity);
                    StockMovement::create([
                        'product_id' => $product->id,
                        'supplier_id' => $receipt->supplier_id,
                        'recorded_by' => $request->user()->id,
                        'movement_type' => 'stock_in',
                        'quantity' => $quantity,
                        'stock_before' => $stockBefore,
                        'stock_after' => $stockAfter,
                        'reference_type' => 'stock_receipt_item',
                        'reference_id' => $receiptItem->id,
                        'reference_label' => $receipt->receipt_number,
                        'notes' => 'Barang masuk berdasarkan invoice/surat jalan pemasok.',
                    ]);
                }
            });
        } catch (QueryException $exception) {
            Log::error('Gagal mencatat barang masuk.', [
                'receipt_number' => $validated['receipt_number'],
                'exception' => $exception::class,
            ]);

            return back()
                ->withInput()
                ->with('error', 'Barang masuk gagal disimpan. Periksa nomor nota dan coba kembali.');
        }

        return redirect()
            ->route('admin.stock-receipts.index')
            ->with('success', 'Barang masuk dan penambahan stok berhasil dicatat.');
    }
}
