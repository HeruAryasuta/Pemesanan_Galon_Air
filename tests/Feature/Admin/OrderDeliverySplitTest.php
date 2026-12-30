<?php

namespace Tests\Feature\Admin;

use App\Models\Address;
use App\Models\Category;
use App\Models\Courier;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Product;
use App\Models\Route as DeliveryRoute;
use App\Models\RouteStop;
use App\Models\ServiceZone;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\OrderCancellationService;
use App\Support\CourierCapacity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderDeliverySplitTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_split_oversized_order_into_capacity_limited_deliveries_without_changing_invoice_or_stock(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$customer, $order, $product] = $this->createOrder(quantity: 352);
        $secondProduct = Product::create([
            'category_id' => $product->category_id,
            'name' => 'Aqua Dus',
            'slug' => 'split-aqua-dus-'.$customer->id,
            'price' => 42000,
            'stock' => 200,
            'unit' => 'dus',
            'is_active' => true,
        ]);
        $secondOrderItem = $order->items()->create([
            'product_id' => $secondProduct->id,
            'quantity' => 100,
            'price_snapshot' => 42000,
        ]);
        $order->update(['total_price' => $order->total_price + 4200000]);
        $capacity = Vehicle::query()->where('is_active', true)->where('capacity', 150)->value('capacity');
        $invoiceNumber = $order->invoice_number;

        $this->actingAs($admin)
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Bagian pengiriman')
            ->assertSee('Pecah untuk pengiriman');

        $this->post(route('admin.orders.split-delivery', $order), ['capacity' => $capacity])
            ->assertRedirect(route('admin.orders.show', $order))
            ->assertSessionHas('success', 'Pesanan dipecah menjadi 4 pengiriman. Faktur dan pembayaran tetap menggunakan satu pesanan utama.');

        $deliveries = $order->deliveries()->with('items')->get();
        $this->assertCount(4, $deliveries);
        $this->assertSame([1, 2, 3, 4], $deliveries->pluck('shipment_number')->all());
        $this->assertSame([150, 150, 150, 2], $deliveries->map(fn (Delivery $delivery): int => (int) $delivery->items->sum('quantity'))->all());
        $this->assertSame([150, 150, 150, 2], $deliveries->map(
            fn (Delivery $delivery): int => app(CourierCapacity::class)->deliveryLoad($delivery),
        )->all());
        $this->assertSame(452, $deliveries->sum(fn (Delivery $delivery): int => (int) $delivery->items->sum('quantity')));
        $this->assertSame(352, $deliveries->sum(
            fn (Delivery $delivery): int => (int) $delivery->items->where('order_item_id', $order->items()->first()->id)->sum('quantity'),
        ));
        $this->assertSame(100, $deliveries->sum(
            fn (Delivery $delivery): int => (int) $delivery->items->where('order_item_id', $secondOrderItem->id)->sum('quantity'),
        ));
        $this->assertSame(452, $order->items()->sum('quantity'));
        $this->assertSame('confirmed', $order->fresh()->status);
        $this->assertSame('unpaid', $order->fresh()->payment_status);
        $this->assertSame($invoiceNumber, $order->fresh()->invoice_number);
        $this->assertSame(500, $product->fresh()->stock);
        $this->assertSame(200, $secondProduct->fresh()->stock);
        $this->assertNotNull($order->fresh()->split_at);

        $this->post(route('admin.orders.split-delivery', $order), ['capacity' => $capacity])
            ->assertSessionHas('error', 'Pesanan ini tidak dapat dipecah pada status saat ini.');
        $this->assertCount(4, $order->deliveries()->get());
    }

    public function test_split_requires_a_vehicle_capacity_that_is_active_and_below_order_load(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [, $order] = $this->createOrder(quantity: 10);
        $inactiveVehicle = Vehicle::query()->firstOrFail();
        $inactiveVehicle->update(['is_active' => false, 'capacity' => 999]);

        $this->actingAs($admin)
            ->from(route('admin.orders.show', $order))
            ->post(route('admin.orders.split-delivery', $order), ['capacity' => $inactiveVehicle->capacity])
            ->assertRedirect(route('admin.orders.show', $order))
            ->assertSessionHas('error', 'Pilih kapasitas kendaraan aktif yang tersedia.');

        $this->assertSame(1, $order->deliveries()->count());
        $this->assertNull($order->fresh()->split_at);
    }

    public function test_cancelling_a_split_order_restores_all_stock_and_closes_every_delivery_part(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$customer, $order, $product] = $this->createOrder(quantity: 160);
        $firstDelivery = $order->delivery;
        $firstDelivery->items()->create([
            'order_item_id' => $order->items()->value('id'),
            'quantity' => 80,
        ]);
        $secondDelivery = Delivery::create([
            'order_id' => $order->id,
            'shipment_number' => 2,
            'status' => 'pending',
        ]);
        $secondDelivery->items()->create([
            'order_item_id' => $order->items()->value('id'),
            'quantity' => 80,
        ]);
        $courier = Courier::create([
            'user_id' => User::factory()->create(['role' => 'courier'])->id,
            'name' => 'Kurir Split',
            'phone' => '081234567890',
            'vehicle_type' => 'Elf',
            'vehicle_id' => Vehicle::query()->where('vehicle_type', 'Elf')->whereDoesntHave('courier')->value('id'),
            'is_available' => false,
        ]);
        $firstDelivery->update(['courier_id' => $courier->id, 'status' => 'assigned']);
        $secondDelivery->update(['courier_id' => $courier->id, 'status' => 'assigned']);
        $order->update(['split_at' => now()]);

        $route = DeliveryRoute::create([
            'courier_id' => $courier->id,
            'route_date' => now()->toDateString(),
            'status' => 'planned',
        ]);
        RouteStop::create([
            'route_id' => $route->id,
            'delivery_id' => $firstDelivery->id,
            'visit_order' => 1,
        ]);
        RouteStop::create([
            'route_id' => $route->id,
            'delivery_id' => $secondDelivery->id,
            'visit_order' => 2,
        ]);

        app(OrderCancellationService::class)->cancel($order, $admin, 'Pelanggan meminta pembatalan.');

        $this->assertSame(660, $product->fresh()->stock);
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('failed', $firstDelivery->fresh()->status);
        $this->assertSame('failed', $secondDelivery->fresh()->status);
        $this->assertNull($firstDelivery->fresh()->courier_id);
        $this->assertNull($secondDelivery->fresh()->courier_id);
        $this->assertDatabaseMissing('routes', ['id' => $route->id]);
        $this->assertTrue($courier->fresh()->is_available);
    }

    private function createOrder(int $quantity): array
    {
        $customer = User::factory()->create();
        $zone = ServiceZone::query()->where('is_active', true)->first();
        $address = Address::create([
            'user_id' => $customer->id,
            'label' => 'Rumah',
            'full_address' => 'Jl. Gunung Anyar No. 10, Surabaya',
            'service_zone_id' => $zone?->id,
        ]);
        $category = Category::create([
            'name' => 'Air Galon',
            'slug' => 'split-galon-'.$customer->id,
        ]);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Galon Aqua',
            'slug' => 'split-galon-aqua-'.$customer->id,
            'price' => 21000,
            'stock' => 500,
            'unit' => 'galon',
            'is_active' => true,
        ]);
        $order = Order::create([
            'user_id' => $customer->id,
            'address_id' => $address->id,
            'status' => 'confirmed',
            'total_price' => $quantity * 21000,
            'delivery_fee' => 5000,
            'payment_method' => 'cod',
            'payment_status' => 'unpaid',
            'refund_status' => 'not_required',
            'ordered_at' => now(),
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'quantity' => $quantity,
            'price_snapshot' => 21000,
        ]);
        Delivery::create([
            'order_id' => $order->id,
            'status' => 'pending',
        ]);

        return [$customer, $order, $product];
    }
}
