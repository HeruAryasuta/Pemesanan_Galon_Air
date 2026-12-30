<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\DeliveryAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeliveryHolidayTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_enable_and_disable_delivery_holiday(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create();
        $address = Address::create([
            'user_id' => $customer->id,
            'label' => 'Rumah',
            'full_address' => 'Jl. Contoh No. 1, Surabaya',
        ]);
        $existingOrder = Order::create([
            'user_id' => $customer->id,
            'address_id' => $address->id,
            'status' => 'pending',
            'total_price' => 18000,
            'delivery_fee' => 5000,
            'payment_method' => 'cod',
            'payment_status' => 'unpaid',
            'ordered_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Aktifkan libur pengiriman');

        $this->actingAs($admin)
            ->post(route('admin.delivery-availability.update'), ['delivery_holiday' => '1'])
            ->assertRedirect()
            ->assertSessionHas('success', 'Libur pengiriman diaktifkan. Pesanan baru sementara tidak dapat dibuat.');

        $this->assertTrue(app(DeliveryAvailability::class)->isOnHoliday());
        $this->assertSame('pending', $existingOrder->fresh()->status);

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Buka kembali pengiriman')
            ->assertSee('pesanan yang sudah ada tetap berjalan');

        $this->post(route('admin.delivery-availability.update'), ['delivery_holiday' => '0'])
            ->assertRedirect()
            ->assertSessionHas('success', 'Pengiriman kembali dibuka. Pelanggan dapat membuat pesanan baru.');

        $this->assertFalse(app(DeliveryAvailability::class)->isOnHoliday());
        $this->assertSame('pending', $existingOrder->fresh()->status);
    }

    public function test_non_admin_cannot_change_delivery_holiday(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('admin.delivery-availability.update'), ['delivery_holiday' => '1'])
            ->assertForbidden();

        $this->assertFalse(app(DeliveryAvailability::class)->isOnHoliday());
    }

    public function test_delivery_holiday_marks_catalog_products_unavailable_and_blocks_cart_additions(): void
    {
        $product = $this->createProduct();
        app(DeliveryAvailability::class)->setHoliday(true);

        $this->get(route('user.products.index'))
            ->assertOk()
            ->assertSee('Pengiriman sedang libur, Produk sementara tidak tersedia untuk dipesan.')
            ->assertDontSee('Pesanan yang sudah dibuat tetap berjalan.')
            ->assertSee('Pengiriman Libur')
            ->assertDontSee('Tambah ke Keranjang');

        $this->get(route('user.products.show', $product))
            ->assertOk()
            ->assertSee('Produk sementara tidak tersedia karena pengiriman sedang libur.')
            ->assertSee('Pengiriman Sedang Libur')
            ->assertDontSee('Tambah ke Keranjang');

        $this->post(route('user.cart.store'), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])
            ->assertRedirect()
            ->assertSessionHas('error', 'Pengiriman sedang libur. Produk sementara tidak tersedia untuk dipesan.')
            ->assertSessionMissing('cart');
    }

    public function test_delivery_holiday_blocks_checkout_without_changing_existing_orders_or_stock(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct(['stock' => 5]);
        app(DeliveryAvailability::class)->setHoliday(true);

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 2]])
            ->get(route('user.checkout.index'))
            ->assertOk()
            ->assertSee('data-delivery-holiday="true"', false)
            ->assertSee('Pengiriman sedang libur. Pesanan baru sementara tidak dapat dibuat.')
            ->assertSee('disabled', false);

        $this->put(route('user.cart.update', $product->id), ['quantity' => 3])
            ->assertRedirect()
            ->assertSessionHas('error', 'Pengiriman sedang libur. Produk sementara tidak tersedia untuk dipesan.');

        $this->postJson(route('user.checkout.shipping-quote'), [])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Pengiriman sedang libur. Pesanan baru sementara tidak dapat dibuat.');

        $this->post(route('user.checkout.store'), [])
            ->assertRedirect()
            ->assertSessionHas('error', 'Pengiriman sedang libur. Pesanan baru sementara tidak dapat dibuat.');

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(5, $product->fresh()->stock);
        $this->assertSame(2, session('cart.'.$product->id));
    }

    private function createProduct(array $attributes = []): Product
    {
        $category = Category::create([
            'name' => 'Air Galon',
            'slug' => 'air-galon',
        ]);

        return Product::create(array_merge([
            'category_id' => $category->id,
            'name' => 'Air Galon',
            'description' => 'Air minum untuk kebutuhan harian.',
            'slug' => 'air-galon',
            'price' => 18000,
            'stock' => 8,
            'min_order' => 1,
            'unit' => 'galon',
            'is_active' => true,
        ], $attributes));
    }
}
