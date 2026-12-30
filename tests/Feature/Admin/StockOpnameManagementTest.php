<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockOpname;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockOpnameManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_record_physical_counts_and_adjust_stock_atomically(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $category = Category::create(['name' => 'Air Galon', 'slug' => 'air-galon']);
        $adjustedProduct = $this->createProduct($category, ['name' => 'Galon A', 'slug' => 'galon-a', 'stock' => 10]);
        $countedZeroProduct = $this->createProduct($category, ['name' => 'Galon B', 'slug' => 'galon-b', 'stock' => 3]);
        $skippedProduct = $this->createProduct($category, ['name' => 'Galon C', 'slug' => 'galon-c', 'stock' => 8]);

        $this->actingAs($admin)
            ->post(route('admin.stock-opnames.store'), [
                'notes' => 'Penghitungan akhir bulan',
                'counts' => [
                    $adjustedProduct->id => 7,
                    $countedZeroProduct->id => 0,
                    $skippedProduct->id => '',
                ],
            ])
            ->assertRedirect(route('admin.stock-opnames.index'))
            ->assertSessionHas('success', 'Stock opname berhasil dicatat. 2 produk disesuaikan.');

        $this->assertSame(7, $adjustedProduct->fresh()->stock);
        $this->assertSame(0, $countedZeroProduct->fresh()->stock);
        $this->assertSame(8, $skippedProduct->fresh()->stock);
        $this->assertDatabaseCount('stock_opnames', 1);
        $this->assertDatabaseHas('stock_opname_items', [
            'product_id' => $adjustedProduct->id,
            'system_stock' => 10,
            'counted_stock' => 7,
            'stock_difference' => -3,
        ]);
        $this->assertDatabaseHas('stock_opname_items', [
            'product_id' => $countedZeroProduct->id,
            'system_stock' => 3,
            'counted_stock' => 0,
            'stock_difference' => -3,
        ]);
        $this->assertDatabaseMissing('stock_opname_items', ['product_id' => $skippedProduct->id]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $adjustedProduct->id,
            'movement_type' => 'stock_opname',
            'quantity' => -3,
            'stock_before' => 10,
            'stock_after' => 7,
        ]);

        $opname = StockOpname::sole();
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $countedZeroProduct->id,
            'movement_type' => 'stock_opname',
            'quantity' => -3,
            'stock_before' => 3,
            'stock_after' => 0,
            'reference_id' => $opname->items()->where('product_id', $countedZeroProduct->id)->value('id'),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.stock-opnames.index'))
            ->assertOk()
            ->assertSee('Hitung stok fisik')
            ->assertSee('Penghitungan akhir bulan')
            ->assertSee('Galon A');

        $this->get(route('admin.stock-movements.index', ['product_id' => $adjustedProduct->id, 'movement_type' => 'stock_opname']))
            ->assertOk()
            ->assertSee('Kartu Stok')
            ->assertSee('Galon A')
            ->assertSee('-3 galon');
    }

    public function test_stock_opname_requires_at_least_one_count_and_rejects_unknown_products(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->createProduct(Category::create(['name' => 'Air Galon', 'slug' => 'air-galon']));

        $this->actingAs($admin)
            ->from(route('admin.stock-opnames.index'))
            ->post(route('admin.stock-opnames.store'), [
                'counts' => [$product->id => ''],
            ])
            ->assertRedirect(route('admin.stock-opnames.index'))
            ->assertSessionHasErrors('counts');

        $this->post(route('admin.stock-opnames.store'), [
            'counts' => [$product->id + 9999 => 5],
        ])->assertSessionHasErrors('counts');

        $this->assertDatabaseCount('stock_opnames', 0);
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_non_admin_cannot_view_or_create_stock_records(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->get(route('admin.stock-opnames.index'))
            ->assertForbidden();
        $this->get(route('admin.stock-movements.index'))->assertForbidden();
        $this->post(route('admin.stock-opnames.store'), ['counts' => [1 => 2]])->assertForbidden();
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
