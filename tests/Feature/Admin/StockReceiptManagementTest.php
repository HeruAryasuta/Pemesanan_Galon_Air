<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockReceipt;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockReceiptManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_record_a_receipt_with_multiple_products_and_increase_stock(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $category = $this->createCategory();
        $firstProduct = $this->createProduct($category, ['name' => 'Galon A', 'slug' => 'galon-a']);
        $secondProduct = $this->createProduct($category, ['name' => 'Galon B', 'slug' => 'galon-b', 'stock' => 3]);
        $supplier = $this->createSupplier();

        $this->actingAs($admin)
            ->post(route('admin.stock-receipts.store'), [
                'receipt_number' => ' INV-2026-001 ',
                'supplier_id' => $supplier->id,
                'quantities' => [
                    $firstProduct->id => 5,
                    $secondProduct->id => 2,
                ],
            ])
            ->assertRedirect(route('admin.stock-receipts.index'))
            ->assertSessionHas('success', 'Barang masuk dan penambahan stok berhasil dicatat.');

        $this->assertSame(15, $firstProduct->fresh()->stock);
        $this->assertSame(5, $secondProduct->fresh()->stock);
        $this->assertDatabaseHas('stock_receipts', [
            'receipt_number' => 'INV-2026-001',
            'supplier_id' => $supplier->id,
            'recorded_by' => $admin->id,
        ]);
        $receipt = StockReceipt::sole();
        $this->assertDatabaseHas('stock_receipt_items', [
            'stock_receipt_id' => $receipt->id,
            'product_id' => $firstProduct->id,
            'quantity' => 5,
        ]);
        $this->assertDatabaseHas('stock_receipt_items', [
            'stock_receipt_id' => $receipt->id,
            'product_id' => $secondProduct->id,
            'quantity' => 2,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $firstProduct->id,
            'supplier_id' => $supplier->id,
            'movement_type' => 'stock_in',
            'quantity' => 5,
            'stock_before' => 10,
            'stock_after' => 15,
            'reference_type' => 'stock_receipt_item',
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $secondProduct->id,
            'movement_type' => 'stock_in',
            'quantity' => 2,
            'stock_before' => 3,
            'stock_after' => 5,
            'reference_type' => 'stock_receipt_item',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.stock-receipts.index'))
            ->assertOk()
            ->assertSee('Riwayat barang masuk')
            ->assertSee('Dokumen pemasok INV-2026-001')
            ->assertSee('Pemasok: Pemasok Uji')
            ->assertSee('Galon A')
            ->assertSee('Galon B');
    }

    public function test_receipt_requires_at_least_one_positive_product_quantity(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->createProduct($this->createCategory());
        $supplier = $this->createSupplier();

        $this->actingAs($admin)
            ->from(route('admin.stock-receipts.index'))
            ->post(route('admin.stock-receipts.store'), [
                'receipt_number' => 'INV-EMPTY',
                'supplier_id' => $supplier->id,
                'quantities' => [$product->id => 0],
            ])
            ->assertRedirect(route('admin.stock-receipts.index'))
            ->assertSessionHasErrors('quantities');

        $this->assertDatabaseCount('stock_receipts', 0);
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_duplicate_receipt_number_does_not_increase_stock_twice(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->createProduct($this->createCategory());
        $supplier = $this->createSupplier();
        $payload = [
            'receipt_number' => 'INV-DUPLICATE',
            'supplier_id' => $supplier->id,
            'quantities' => [$product->id => 4],
        ];

        $this->actingAs($admin)->post(route('admin.stock-receipts.store'), $payload)->assertRedirect();
        $this->post(route('admin.stock-receipts.store'), $payload)
            ->assertSessionHasErrors('receipt_number');

        $this->assertSame(14, $product->fresh()->stock);
        $this->assertDatabaseCount('stock_receipts', 1);
    }

    public function test_non_admin_cannot_view_or_create_stock_receipts(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->get(route('admin.stock-receipts.index'))
            ->assertForbidden();

        $this->post(route('admin.stock-receipts.store'), [
            'receipt_number' => 'INV-CUSTOMER',
            'quantities' => [1 => 3],
        ])->assertForbidden();
    }

    private function createCategory(): Category
    {
        return Category::create([
            'name' => 'Air Galon',
            'slug' => 'air-galon',
        ]);
    }

    private function createSupplier(array $attributes = []): Supplier
    {
        return Supplier::create(array_merge([
            'name' => 'Pemasok Uji',
            'is_active' => true,
        ], $attributes));
    }

    private function createProduct(Category $category, array $attributes = []): Product
    {
        return Product::create(array_merge([
            'category_id' => $category->id,
            'name' => 'Galon Aqua',
            'description' => 'Air minum untuk kebutuhan keluarga.',
            'slug' => 'galon-aqua',
            'price' => 21000,
            'stock' => 10,
            'unit' => 'galon',
            'is_active' => true,
        ], $attributes));
    }
}
