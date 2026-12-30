<?php

namespace Tests\Feature\Courier;

use App\Models\Address;
use App\Models\Category;
use App\Models\Courier;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SplitDeliveryProgressTest extends TestCase
{
    use RefreshDatabase;

    public function test_cod_order_is_not_completed_or_paid_until_every_shipment_is_delivered(): void
    {
        $customer = User::factory()->create();
        $courierUser = User::factory()->create(['role' => 'courier']);
        $courier = Courier::create([
            'user_id' => $courierUser->id,
            'name' => $courierUser->name,
            'phone' => '081234567890',
            'vehicle_type' => 'Elf',
            'vehicle_id' => Vehicle::query()->where('vehicle_type', 'Elf')->whereDoesntHave('courier')->value('id'),
            'is_available' => false,
        ]);
        $address = Address::create([
            'user_id' => $customer->id,
            'label' => 'Rumah',
            'full_address' => 'Jl. Gunung Anyar No. 10, Surabaya',
        ]);
        $category = Category::create(['name' => 'Air Galon', 'slug' => 'split-progress-galon']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Galon Aqua',
            'slug' => 'split-progress-galon-aqua',
            'price' => 21000,
            'stock' => 10,
            'unit' => 'galon',
            'is_active' => true,
        ]);
        $order = Order::create([
            'user_id' => $customer->id,
            'address_id' => $address->id,
            'status' => 'confirmed',
            'total_price' => 47000,
            'delivery_fee' => 5000,
            'payment_method' => 'cod',
            'payment_status' => 'unpaid',
            'refund_status' => 'not_required',
            'split_at' => now(),
            'ordered_at' => now(),
        ]);
        $orderItem = $order->items()->create([
            'product_id' => $product->id,
            'quantity' => 2,
            'price_snapshot' => 21000,
        ]);
        $firstDelivery = Delivery::create([
            'order_id' => $order->id,
            'shipment_number' => 1,
            'courier_id' => $courier->id,
            'status' => 'assigned',
        ]);
        $secondDelivery = Delivery::create([
            'order_id' => $order->id,
            'shipment_number' => 2,
            'courier_id' => $courier->id,
            'status' => 'assigned',
        ]);
        $firstDelivery->items()->create(['order_item_id' => $orderItem->id, 'quantity' => 1]);
        $secondDelivery->items()->create(['order_item_id' => $orderItem->id, 'quantity' => 1]);

        $this->actingAs($courierUser)
            ->patch(route('courier.deliveries.status', $firstDelivery), ['status' => 'in_transit'])
            ->assertRedirect();
        $this->patch(route('courier.deliveries.status', $firstDelivery), ['status' => 'delivered'])
            ->assertRedirect();

        $this->assertSame('processing', $order->fresh()->status);
        $this->assertSame('unpaid', $order->fresh()->payment_status);
        $this->assertSame('assigned', $secondDelivery->fresh()->status);
        $this->actingAs($customer)
            ->get(route('user.orders.show', $order))
            ->assertOk()
            ->assertSee('Bagian 1 dari 2')
            ->assertSee('Bagian 2 dari 2')
            ->assertSee('Tagihan COD berlaku satu kali');

        $this->actingAs($courierUser);
        $this->patch(route('courier.deliveries.status', $secondDelivery), ['status' => 'in_transit'])
            ->assertRedirect();
        $this->patch(route('courier.deliveries.status', $secondDelivery), ['status' => 'delivered'])
            ->assertRedirect();

        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertNotNull($order->fresh()->paid_at);
        $this->assertTrue($courier->fresh()->is_available);
    }
}
