<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockDispositionManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_record_damaged_goods_and_reduce_sellable_stock(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->createProduct();

        $this->actingAs($admin)
            ->get(route('admin.stock-dispositions.create'))
            ->assertOk()
            ->assertSee('Barang Rusak / Retur ke Pemasok')
            ->assertSee('Pilih produk');

        $this->post(route('admin.stock-dispositions.store'), [
            'disposition_type' => 'damaged_goods',
            'product_id' => $product->id,
            'quantity' => 2,
        ])
            ->assertRedirect(route('admin.stock-movements.index', ['product_id' => $product->id]))
            ->assertSessionHas('success', 'Barang rusak berhasil dicatat dan stok layak jual dikurangi.');

        $this->assertSame(8, $product->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'supplier_id' => null,
            'recorded_by' => $admin->id,
            'movement_type' => 'damaged_goods',
            'quantity' => -2,
            'stock_before' => 10,
            'stock_after' => 8,
            'reference_type' => 'stock_disposition',
        ]);
        $this->assertStringContainsString('bukan penjualan', StockMovement::sole()->notes);
    }

    public function test_admin_can_record_supplier_return_with_active_supplier(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->createProduct();
        $supplier = $this->createSupplier();

        $this->actingAs($admin)
            ->post(route('admin.stock-dispositions.store'), [
                'disposition_type' => 'supplier_return',
                'product_id' => $product->id,
                'quantity' => 3,
                'supplier_id' => $supplier->id,
                'notes' => 'Kemasan bocor',
            ])
            ->assertRedirect(route('admin.stock-movements.index', ['product_id' => $product->id]))
            ->assertSessionHas('success', 'Retur ke pemasok berhasil dicatat dan stok layak jual dikurangi.');

        $this->assertSame(7, $product->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'movement_type' => 'supplier_return',
            'quantity' => -3,
            'stock_before' => 10,
            'stock_after' => 7,
            'reference_label' => 'Retur ke pemasok',
            'notes' => 'Kemasan bocor',
        ]);

        $this->get(route('admin.stock-movements.index', [
            'product_id' => $product->id,
            'movement_type' => 'supplier_return',
        ]))
            ->assertOk()
            ->assertSee('Retur ke pemasok')
            ->assertSee('Pemasok Uji');
    }

    public function test_disposition_rejects_quantity_above_stock_without_changing_stock(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->createProduct(['stock' => 2]);

        $this->actingAs($admin)
            ->from(route('admin.stock-dispositions.create'))
            ->post(route('admin.stock-dispositions.store'), [
                'disposition_type' => 'damaged_goods',
                'product_id' => $product->id,
                'quantity' => 3,
            ])
            ->assertRedirect(route('admin.stock-dispositions.create'))
            ->assertSessionHasErrors('quantity');

        $this->assertSame(2, $product->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_supplier_return_requires_an_active_supplier(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->createProduct();
        $inactiveSupplier = $this->createSupplier(['name' => 'Pemasok Nonaktif', 'is_active' => false]);

        $this->actingAs($admin)
            ->from(route('admin.stock-dispositions.create'))
            ->post(route('admin.stock-dispositions.store'), [
                'disposition_type' => 'supplier_return',
                'product_id' => $product->id,
                'quantity' => 1,
                'supplier_id' => $inactiveSupplier->id,
            ])
            ->assertRedirect(route('admin.stock-dispositions.create'))
            ->assertSessionHasErrors('supplier_id');

        $this->assertSame(10, $product->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_supplier_return_requires_a_supplier_selection(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->createProduct();

        $this->actingAs($admin)
            ->from(route('admin.stock-dispositions.create'))
            ->post(route('admin.stock-dispositions.store'), [
                'disposition_type' => 'supplier_return',
                'product_id' => $product->id,
                'quantity' => 1,
            ])
            ->assertRedirect(route('admin.stock-dispositions.create'))
            ->assertSessionHasErrors('supplier_id');

        $this->assertSame(10, $product->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_non_admin_cannot_view_or_create_stock_dispositions(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->get(route('admin.stock-dispositions.create'))
            ->assertForbidden();

        $this->post(route('admin.stock-dispositions.store'), [
            'disposition_type' => 'damaged_goods',
            'product_id' => 1,
            'quantity' => 1,
        ])->assertForbidden();
    }

    private function createProduct(array $attributes = []): Product
    {
        $category = Category::create(['name' => 'Air Galon', 'slug' => 'air-galon']);

        return Product::create(array_merge([
            'category_id' => $category->id,
            'name' => 'Galon Aqua',
            'description' => 'Air minum untuk kebutuhan keluarga.',
            'slug' => 'galon-aqua',
            'price' => 21000,
            'stock' => 10,
            'unit' => 'dus',
            'is_active' => true,
        ], $attributes));
    }

    private function createSupplier(array $attributes = []): Supplier
    {
        return Supplier::create(array_merge([
            'name' => 'Pemasok Uji',
            'is_active' => true,
        ], $attributes));
    }
}
