<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_product_list_and_filters(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $category = $this->createCategory();
        $product = $this->createProduct($category);
        $inactiveProduct = $this->createProduct($category, [
            'name' => 'Galon Nonaktif',
            'slug' => 'galon-nonaktif',
            'is_active' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('Kelola Produk')
            ->assertSee($product->name)
            ->assertSee('10 galon')
            ->assertSee($inactiveProduct->name)
            ->assertSee(route('admin.products.create'), false);

        $this->get(route('admin.products.index', ['search' => 'Kategori Uji']))
            ->assertOk()
            ->assertSee($product->name);

        $this->get(route('admin.products.index', ['status' => 'inactive']))
            ->assertOk()
            ->assertSee($inactiveProduct->name)
            ->assertDontSee($product->name);
    }

    public function test_admin_can_create_product_and_upload_image(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $category = $this->createCategory();

        $this->actingAs($admin)
            ->post(route('admin.products.store'), [
                'category_id' => $category->id,
                'name' => 'Air Mineral Baru',
                'description' => 'Air mineral untuk keluarga.',
                'price' => 17000,
                'stock' => 12,
                'unit' => 'botol',
                'poin_muatan' => 0.5,
                'length_cm' => 30,
                'width_cm' => 20,
                'height_cm' => 40,
                'weight_grams' => 19000,
                'is_active' => '1',
                'image' => UploadedFile::fake()->createWithContent(
                    'air-mineral.png',
                    base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgYAAAAAMAASsJTYQAAAAASUVORK5CYII=')
                ),
            ])
            ->assertRedirect(route('admin.products.index'))
            ->assertSessionHas('success', 'Produk berhasil ditambahkan.');

        $product = Product::sole();
        $this->assertSame($category->id, $product->category_id);
        $this->assertSame(17000, $product->price);
        $this->assertSame(10, $product->min_order);
        $this->assertSame('0.50', $product->poin_muatan);
        $this->assertTrue($product->is_active);
        $this->assertSame('30.00', $product->length_cm);
        $this->assertSame('20.00', $product->width_cm);
        $this->assertSame('40.00', $product->height_cm);
        $this->assertSame('19000.00', $product->weight_grams);
        $this->assertNotNull($product->image_path);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'recorded_by' => $admin->id,
            'movement_type' => 'initial_stock',
            'quantity' => 12,
            'stock_before' => 0,
            'stock_after' => 12,
        ]);
        Storage::disk('public')->assertExists($product->image_path);

        $this->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('30.00 × 20.00 × 40.00 cm')
            ->assertSee('19000.00 g');
    }

    public function test_admin_can_update_product_fields_and_preserve_existing_image(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $category = $this->createCategory();
        $product = $this->createProduct($category, ['image_path' => 'images/products/existing.svg']);

        $this->actingAs($admin)
            ->put(route('admin.products.update', $product), [
                'category_id' => $category->id,
                'name' => 'Nama Produk Diperbarui',
                'description' => 'Deskripsi baru.',
                'price' => 24000,
                'stock' => 5,
                'min_order' => 6,
                'unit' => 'galon',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.products.index'))
            ->assertSessionHas('success', 'Produk berhasil diperbarui.');

        $product->refresh();
        $this->assertSame('Nama Produk Diperbarui', $product->name);
        $this->assertSame(24000, $product->price);
        $this->assertSame(6, $product->min_order);
        $this->assertSame(10, $product->stock);
        $this->assertSame('images/products/existing.svg', $product->image_path);
    }

    public function test_admin_cannot_set_gallon_minimum_below_50(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $category = $this->createGallonCategory();

        $this->actingAs($admin)
            ->from(route('admin.products.create'))
            ->post(route('admin.products.store'), [
                'category_id' => $category->id,
                'name' => 'Galon Baru',
                'price' => 22000,
                'stock' => 100,
                'min_order' => 49,
                'unit' => 'galon',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.products.create'))
            ->assertSessionHasErrors('min_order');

        $this->assertDatabaseCount('products', 0);
    }

    public function test_admin_cannot_set_case_product_minimum_below_50(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $category = $this->createCategory();

        $this->actingAs($admin)
            ->from(route('admin.products.create'))
            ->post(route('admin.products.store'), [
                'category_id' => $category->id,
                'name' => 'Dus Baru',
                'price' => 58000,
                'stock' => 100,
                'min_order' => 49,
                'unit' => 'dus',
                'poin_muatan' => 1,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.products.create'))
            ->assertSessionHasErrors('min_order');

        $this->assertDatabaseCount('products', 0);
    }

    public function test_admin_can_replace_a_product_image(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/old-image.png', 'old image');
        $admin = User::factory()->create(['role' => 'admin']);
        $category = $this->createCategory();
        $product = $this->createProduct($category, ['image_path' => 'products/old-image.png']);

        $this->actingAs($admin)
            ->put(route('admin.products.update', $product), [
                'category_id' => $category->id,
                'name' => $product->name,
                'price' => $product->price,
                'stock' => $product->stock,
                'unit' => $product->unit,
                'is_active' => '1',
                'image' => UploadedFile::fake()->createWithContent(
                    'replacement.png',
                    base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgYAAAAAMAASsJTYQAAAAASUVORK5CYII=')
                ),
            ])
            ->assertRedirect(route('admin.products.index'))
            ->assertSessionHas('success', 'Produk berhasil diperbarui.');

        $product->refresh();
        $this->assertNotSame('products/old-image.png', $product->image_path);
        Storage::disk('public')->assertExists($product->image_path);
        Storage::disk('public')->assertMissing('products/old-image.png');
    }

    public function test_admin_can_toggle_product_availability(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->createProduct($this->createCategory());

        $this->actingAs($admin)
            ->patch(route('admin.products.toggle-active', $product))
            ->assertRedirect()
            ->assertSessionHas('success', 'Produk berhasil dinonaktifkan.');

        $this->assertFalse($product->fresh()->is_active);

        $this->patch(route('admin.products.toggle-active', $product))
            ->assertRedirect()
            ->assertSessionHas('success', 'Produk berhasil diaktifkan.');

        $this->assertTrue($product->fresh()->is_active);
    }

    public function test_product_dimensions_must_be_entered_as_a_complete_set(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $category = $this->createCategory();

        $this->actingAs($admin)
            ->from(route('admin.products.create'))
            ->post(route('admin.products.store'), [
                'category_id' => $category->id,
                'name' => 'Produk Dimensi',
                'price' => 10000,
                'stock' => 2,
                'unit' => 'galon',
                'length_cm' => 30,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.products.create'))
            ->assertSessionHasErrors(['width_cm', 'height_cm']);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_new_products_cannot_use_inactive_units_but_existing_products_can_keep_them(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $category = $this->createCategory();
        $botol = ProductUnit::query()->where('name', 'botol')->firstOrFail();
        $botol->update(['is_active' => false]);

        $this->actingAs($admin)
            ->from(route('admin.products.create'))
            ->post(route('admin.products.store'), [
                'category_id' => $category->id,
                'name' => 'Produk Baru',
                'price' => 10000,
                'stock' => 2,
                'unit' => 'botol',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.products.create'))
            ->assertSessionHasErrors('unit');

        $product = $this->createProduct($category, ['unit' => 'botol']);
        $this->get(route('admin.products.edit', $product))
            ->assertOk()
            ->assertSee('botol (Nonaktif - produk ini)');

        $this->put(route('admin.products.update', $product), [
            'category_id' => $category->id,
            'name' => $product->name,
            'price' => $product->price,
            'unit' => 'botol',
            'is_active' => '1',
        ])->assertRedirect(route('admin.products.index'))
            ->assertSessionHas('success', 'Produk berhasil diperbarui.');
    }

    public function test_admin_cannot_delete_product_with_order_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->createProduct($this->createCategory());
        $customer = User::factory()->create();
        $address = $customer->addresses()->create([
            'label' => 'Rumah',
            'full_address' => 'Jl. Gunung Anyar No. 10, Surabaya',
        ]);
        $order = Order::create([
            'user_id' => $customer->id,
            'address_id' => $address->id,
            'status' => 'pending',
            'total_price' => 21000,
            'ordered_at' => now(),
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'price_snapshot' => 21000,
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.products.destroy', $product))
            ->assertRedirect()
            ->assertSessionHas('error', 'Produk tidak bisa dihapus karena sudah memiliki riwayat pesanan.');

        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_non_admin_cannot_manage_products(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->get(route('admin.products.index'))
            ->assertForbidden();
    }

    private function createCategory(): Category
    {
        return Category::create([
            'name' => 'Kategori Uji',
            'slug' => 'kategori-uji',
        ]);
    }

    private function createGallonCategory(): Category
    {
        return Category::create([
            'name' => 'Air Galon',
            'slug' => 'air-galon',
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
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
