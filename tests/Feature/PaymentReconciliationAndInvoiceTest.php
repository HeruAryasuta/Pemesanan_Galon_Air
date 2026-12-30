<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentReconciliationAndInvoiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_and_admin_can_open_a_separate_invoice_for_an_order(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create();
        $otherCustomer = User::factory()->create();
        $address = $this->createAddress($customer);
        $product = $this->createProduct();
        $order = $this->createOrder($customer, $address, [
            'ordered_at' => CarbonImmutable::parse('2026-12-01 10:00:00'),
            'payment_status' => 'paid',
            'paid_at' => CarbonImmutable::parse('2026-12-01 11:00:00'),
            'total_price' => 47000,
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'quantity' => 2,
            'price_snapshot' => 21000,
        ]);

        $this->actingAs($customer)
            ->get(route('user.orders.invoice', $order))
            ->assertOk()
            ->assertSee('INV-2026-')
            ->assertSee('Galon Aqua')
            ->assertSee('Rp47.000')
            ->assertSee('Cetak / Simpan PDF');

        $this->actingAs($otherCustomer)
            ->get(route('user.orders.invoice', $order))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.orders.invoice', $order))
            ->assertOk()
            ->assertSee($order->invoice_number);
    }

    public function test_admin_can_reconcile_payment_status_and_refunds_by_method(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create();
        $address = $this->createAddress($customer);
        $period = CarbonImmutable::now(config('app.display_timezone'));

        $codOrder = $this->createOrder($customer, $address, [
            'payment_method' => 'cod',
            'payment_status' => 'paid',
            'status' => 'delivered',
            'total_price' => 100000,
            'paid_at' => now(),
        ]);
        $pendingTransfer = $this->createOrder($customer, $address, [
            'payment_method' => 'bank_transfer',
            'payment_status' => 'pending_verification',
            'total_price' => 250000,
        ]);
        $this->createOrder($customer, $address, [
            'payment_method' => 'bank_transfer',
            'payment_status' => 'paid',
            'status' => 'cancelled',
            'refund_status' => 'pending',
            'total_price' => 75000,
            'paid_at' => now(),
        ]);
        $this->createOrder($customer, $address, [
            'payment_method' => 'bank_transfer',
            'payment_status' => 'paid',
            'status' => 'cancelled',
            'refund_status' => 'refunded',
            'total_price' => 50000,
            'paid_at' => now(),
        ]);
        $this->createOrder($customer, $address, [
            'payment_method' => 'cod',
            'payment_status' => 'rejected',
            'status' => 'confirmed',
            'total_price' => 10000,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.payment-reconciliation.index', [
                'from' => $period->startOfMonth()->toDateString(),
                'to' => $period->endOfMonth()->toDateString(),
                'payment_method' => 'bank_transfer',
                'payment_status' => 'pending_verification',
            ]))
            ->assertOk()
            ->assertSee('Rekonsiliasi Pembayaran')
            ->assertSee('Rp125.000')
            ->assertSee('Rp250.000')
            ->assertSee('Rp75.000')
            ->assertSee('Rp50.000')
            ->assertSee($pendingTransfer->invoice_number)
            ->assertDontSee($codOrder->invoice_number);
    }

    public function test_reconciliation_requires_valid_date_range_and_is_admin_only(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.payment-reconciliation.index', [
                'from' => '2026-12-10',
                'to' => '2026-12-01',
            ]))
            ->assertSessionHasErrors('to');

        $this->actingAs(User::factory()->create())
            ->get(route('admin.payment-reconciliation.index'))
            ->assertForbidden();
    }

    private function createAddress(User $customer): Address
    {
        return Address::create([
            'user_id' => $customer->id,
            'label' => 'Rumah',
            'full_address' => 'Jl. Gunung Anyar No. 10, Surabaya',
        ]);
    }

    private function createProduct(): Product
    {
        $category = Category::create([
            'name' => 'Air Galon',
            'slug' => 'air-galon',
        ]);

        return Product::create([
            'category_id' => $category->id,
            'name' => 'Galon Aqua',
            'slug' => 'galon-aqua',
            'price' => 21000,
            'stock' => 10,
            'unit' => 'galon',
            'is_active' => true,
        ]);
    }

    private function createOrder(User $customer, Address $address, array $attributes = []): Order
    {
        return Order::create(array_merge([
            'user_id' => $customer->id,
            'address_id' => $address->id,
            'status' => 'pending',
            'total_price' => 26000,
            'delivery_fee' => 5000,
            'payment_method' => 'cod',
            'payment_status' => 'unpaid',
            'refund_status' => 'not_required',
            'ordered_at' => now(),
        ], $attributes));
    }
}
