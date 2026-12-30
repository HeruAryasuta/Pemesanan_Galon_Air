<?php

namespace Tests\Feature\Admin;

use App\Models\Address;
use App\Models\Category;
use App\Models\Courier;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\ServiceZone;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_order_queue_and_order_controls(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [, $order] = $this->createOrder();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Ringkasan Hari Ini')
            ->assertSee('Total Pesanan')
            ->assertSee('<svg class="h-5 w-5"', false)
            ->assertSee('<svg class="h-4 w-4"', false)
            ->assertSee('aria-label="Menu admin"', false)
            ->assertSee('Pesanan Hari Ini')
            ->assertSee('Pendapatan Diterima')
            ->assertSee('Pelanggan Aktif')
            ->assertSee('Kurir Tersedia')
            ->assertSee('Tren Pesanan (7 Hari)')
            ->assertSee('Status Pesanan')
            ->assertSee('Pesanan Terbaru')
            ->assertSee('Kembali ke website')
            ->assertSee(route('user.home'), false)
            ->assertSee('Galon Aqua');

        $this->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('Kelola Pesanan')
            ->assertSee('Belum dibayar')
            ->assertSee(route('admin.orders.show', $order), false);

        $this->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Status pesanan')
            ->assertDontSee('Penugasan kurir')
            ->assertDontSee('Buka Optimasi Rute')
            ->assertDontSee('Simpan kurir')
            ->assertSee('COD')
            ->assertSee('Pembayaran COD dapat dicatat lunas setelah pesanan selesai diantar.');
    }

    public function test_admin_can_search_orders_by_order_id_or_customer_name(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$customer, $order] = $this->createOrder();
        [, $otherOrder] = $this->createOrder();

        $this->actingAs($admin)
            ->get(route('admin.orders.index', ['search' => $order->id]))
            ->assertOk()
            ->assertSee(route('admin.orders.show', $order), false)
            ->assertDontSee(route('admin.orders.show', $otherOrder), false);

        $this->get(route('admin.orders.index', ['search' => $customer->name]))
            ->assertOk()
            ->assertSee(route('admin.orders.show', $order), false)
            ->assertDontSee(route('admin.orders.show', $otherOrder), false);
    }

    public function test_admin_can_update_order_status_and_release_assigned_courier(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [, $order] = $this->createOrder();
        $courier = Courier::create([
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'vehicle_type' => 'Elf',
            'vehicle_id' => Vehicle::query()->where('vehicle_type', 'Elf')->whereDoesntHave('courier')->value('id'),
            'is_available' => false,
        ]);
        $order->delivery->update([
            'courier_id' => $courier->id,
            'status' => 'in_transit',
        ]);
        $order->update(['status' => 'processing']);
        $route = Route::create([
            'courier_id' => $courier->id,
            'route_date' => now()->toDateString(),
            'status' => 'in_progress',
        ]);
        RouteStop::create([
            'route_id' => $route->id,
            'delivery_id' => $order->delivery->id,
            'visit_order' => 1,
        ]);

        $this->actingAs($admin)
            ->put(route('admin.orders.update', $order), ['status' => 'delivered'])
            ->assertRedirect()
            ->assertSessionHas('success', 'Status pesanan diperbarui.');

        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertNotNull($order->fresh()->paid_at);
        $this->assertSame('delivered', $order->delivery->fresh()->status);
        $this->assertNotNull($order->delivery->fresh()->delivered_at);
        $this->assertSame('completed', $route->fresh()->status);
        $this->assertTrue($courier->fresh()->is_available);
    }

    public function test_admin_cannot_skip_order_status_transitions(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [, $order] = $this->createOrder();

        $this->actingAs($admin)
            ->put(route('admin.orders.update', $order), ['status' => 'delivered'])
            ->assertRedirect()
            ->assertSessionHas('error', 'Perubahan status pesanan tidak sesuai urutan proses.');

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_admin_cancellation_of_paid_transfer_tracks_and_records_manual_refund(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [, $order] = $this->createOrder([
            'payment_method' => 'bank_transfer',
            'payment_status' => 'paid',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.orders.cancel', $order), ['reason' => 'Pelanggan meminta pembatalan'])
            ->assertRedirect()
            ->assertSessionHas('success', 'Pesanan dibatalkan. Pengembalian dana menunggu diproses oleh admin.');

        $this->assertSame('pending', $order->fresh()->refund_status);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->post(route('admin.orders.refund', $order), [
            'reference' => 'REFUND-123',
            'note' => 'Ditransfer kembali ke rekening pelanggan.',
        ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Pengembalian dana berhasil dicatat.');

        $this->assertSame('refunded', $order->fresh()->refund_status);
        $this->assertSame('REFUND-123', $order->fresh()->refund_reference);
        $this->assertSame($admin->id, $order->fresh()->refund_processed_by);
        $this->assertNotNull($order->fresh()->refunded_at);
    }

    public function test_cancelling_a_planned_route_unassigns_its_other_deliveries_for_rescheduling(): void
    {
        [$customer, $order] = $this->createOrder(['status' => 'confirmed']);
        [, $otherOrder] = $this->createOrder(['status' => 'confirmed']);
        $courier = Courier::create([
            'name' => 'Kurir Rute',
            'phone' => '081234567890',
            'vehicle_type' => 'Ban Double (Truk Double)',
            'vehicle_id' => Vehicle::query()->where('vehicle_type', 'Ban Double (Truk Double)')->whereDoesntHave('courier')->value('id'),
            'service_zone_id' => ServiceZone::query()->where('code', 'WIL-1')->value('id'),
            'is_available' => false,
        ]);
        $route = Route::create([
            'courier_id' => $courier->id,
            'route_date' => now()->toDateString(),
            'status' => 'planned',
        ]);

        foreach ([$order, $otherOrder] as $index => $routedOrder) {
            $routedOrder->delivery()->update([
                'courier_id' => $courier->id,
                'status' => 'assigned',
            ]);
            RouteStop::create([
                'route_id' => $route->id,
                'delivery_id' => $routedOrder->delivery->id,
                'visit_order' => $index + 1,
            ]);
        }

        $this->actingAs($customer)
            ->post(route('user.orders.cancel', $order))
            ->assertRedirect(route('user.orders.show', $order))
            ->assertSessionHas('success', 'Pesanan berhasil dibatalkan dan stok telah dikembalikan.');

        $this->assertDatabaseMissing('routes', ['id' => $route->id]);
        $this->assertSame('failed', $order->delivery->fresh()->status);
        $this->assertNull($order->delivery->fresh()->courier_id);
        $this->assertSame('pending', $otherOrder->delivery->fresh()->status);
        $this->assertNull($otherOrder->delivery->fresh()->courier_id);
        $this->assertTrue($courier->fresh()->is_available);
    }

    public function test_order_detail_does_not_allow_direct_courier_assignment(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [, $order] = $this->createOrder();

        $this->actingAs($admin)
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertDontSee('Tugaskan kurir')
            ->assertDontSee('Simpan kurir');

        $this->post('/admin/orders/'.$order->id.'/assign-courier', ['courier_id' => 1])
            ->assertNotFound();
    }

    public function test_cod_payment_cannot_be_marked_paid_before_delivery(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [, $order] = $this->createOrder();

        $this->actingAs($admin)
            ->post(route('admin.orders.mark-paid', $order))
            ->assertRedirect()
            ->assertSessionHas('error', 'Pembayaran COD hanya dapat dicatat setelah pesanan selesai diantar.');

        $this->assertSame('unpaid', $order->fresh()->payment_status);
    }

    public function test_admin_can_mark_delivered_cod_order_as_paid_once(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [, $order] = $this->createOrder(['status' => 'delivered']);
        $order->delivery->update(['status' => 'delivered']);

        $this->actingAs($admin)
            ->post(route('admin.orders.mark-paid', $order))
            ->assertRedirect()
            ->assertSessionHas('success', 'Pembayaran COD berhasil dicatat sebagai lunas.');

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertNotNull($order->fresh()->paid_at);

        $this->post(route('admin.orders.mark-paid', $order))
            ->assertRedirect()
            ->assertSessionHas('error', 'Pembayaran pesanan ini sudah tercatat lunas.');
    }

    public function test_customer_cannot_access_admin_order_controls(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->get(route('admin.orders.index'))
            ->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $orderAttributes
     * @return array{User, Order}
     */
    private function createOrder(array $orderAttributes = []): array
    {
        $customer = User::factory()->create();
        $address = Address::create([
            'user_id' => $customer->id,
            'label' => 'Rumah',
            'full_address' => 'Jl. Gunung Anyar No. 10, Surabaya',
            'service_zone_id' => ServiceZone::query()->where('code', 'WIL-1')->value('id'),
            'is_primary' => true,
        ]);
        $category = Category::firstOrCreate(['slug' => 'air-galon'], [
            'name' => 'Air Galon',
        ]);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Galon Aqua',
            'slug' => 'galon-aqua-'.$customer->id,
            'price' => 21000,
            'stock' => 8,
            'unit' => 'galon',
            'is_active' => true,
        ]);
        $order = Order::create(array_merge([
            'user_id' => $customer->id,
            'address_id' => $address->id,
            'status' => 'pending',
            'total_price' => 47000,
            'delivery_fee' => 5000,
            'payment_method' => 'cod',
            'payment_status' => 'unpaid',
            'notes' => 'Hubungi saat tiba.',
            'ordered_at' => now(),
        ], $orderAttributes));
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'price_snapshot' => 21000,
        ]);
        Delivery::create([
            'order_id' => $order->id,
            'status' => 'pending',
        ]);

        return [$customer, $order];
    }
}
