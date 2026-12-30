<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Category;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ServiceZone;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    private bool $osrmNoRoute = false;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.osrm.url' => 'http://osrm.test',
            'routing.depot.latitude' => -7.3414987,
            'routing.depot.longitude' => 112.7677984,
        ]);
        Http::fake([
            'http://osrm.test/route/v1/driving/*' => function () {
                if ($this->osrmNoRoute) {
                    return Http::response(['code' => 'NoRoute']);
                }

                return Http::response([
                    'code' => 'Ok',
                    'routes' => [[
                        'distance' => 10001,
                        'duration' => 1200,
                        'legs' => [
                            ['distance' => 5000, 'duration' => 600],
                            ['distance' => 5001, 'duration' => 600],
                        ],
                    ]],
                ]);
            },
        ]);
    }

    public function test_checkout_requires_authentication(): void
    {
        $this->get(route('user.checkout.index'))
            ->assertRedirect(route('login'));
    }

    public function test_empty_cart_redirects_to_cart(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('user.checkout.index'))
            ->assertRedirect(route('user.cart.index'))
            ->assertSessionHas('error', 'Keranjang Anda kosong.');
    }

    public function test_checkout_shows_delivery_addresses_and_order_summary(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $zone = ServiceZone::where('code', 'WIL-1')->firstOrFail();
        $address = $this->createAddress($user, [
            'is_primary' => true,
            'service_zone_id' => $zone->id,
        ]);

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 2]])
            ->get(route('user.checkout.index'))
            ->assertOk()
            ->assertSee('Pilih alamat pengantaran')
            ->assertSee($address->label)
            ->assertSee($address->full_address)
            ->assertSee($zone->name)
            ->assertSee('Kecamatan Gunung Anyar')
            ->assertSee('Wilayah pengantaran (terdeteksi otomatis)')
            ->assertSee('Terisi otomatis dari lokasi pada peta.')
            ->assertSee('data-auto-label="true"', false)
            ->assertSee('Pilih titik pada peta untuk mendeteksi wilayah')
            ->assertDontSee('Gubeng / Genteng / Tegalsari')
            ->assertSee('id="checkout-new-service-zone"', false)
            ->assertSee('name="service_zone_id"', false)
            ->assertDontSee('<select id="checkout-new-service-zone"', false)
            ->assertSee('name="detected_area"', false)
            ->assertSee('Galon Aqua')
            ->assertSee('Rp42.000')
            ->assertSee('Diskon pembelian pertama (20%)')
            ->assertSee('Promo pembelian pertama hanya diterapkan pada produk tanpa harga grosir')
            ->assertSee('data-order-discount="8400"', false)
            ->assertSee('Biaya pengantaran')
            ->assertSee('Hitung...')
            ->assertSee('data-shipping-quote-url', false)
            ->assertSee('Metode pembayaran')
            ->assertSee('Titik lokasi pada peta')
            ->assertSee('data-auto-locate="false"', false)
            ->assertSee('data-use-current-location', false)
            ->assertSee('data-service-radius-km="22"', false)
            ->assertSee('name="label"', false)
            ->assertSee('name="house_number"', false)
            ->assertSee('name="recipient_name"', false)
            ->assertSee('id="checkout-house-number" name="house_number"', false)
            ->assertSee('id="checkout-recipient-name" name="recipient_name"', false)
            ->assertSee('name="full_address"', false)
            ->assertSee('readonly', false)
            ->assertSee('name="latitude"', false)
            ->assertSee('name="longitude"', false)
            ->assertSee('COD — Bayar saat diterima')
            ->assertSee('Bayar langsung kepada kurir setelah pesanan sampai.')
            ->assertSee('Buat pesanan')
            ->assertSee(route('user.checkout.store'), false);
    }

    public function test_checkout_rejects_an_order_below_the_product_minimum(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct([
            'stock' => 20,
            'min_order' => 10,
        ]);
        $zone = ServiceZone::where('code', 'WIL-1')->firstOrFail();

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 9]])
            ->post(route('user.checkout.store'), [
                'address_id' => 'new',
                'label' => 'Rumah',
                'house_number' => '10A',
                'recipient_name' => 'Pelanggan Uji',
                'full_address' => 'Jl. Gunung Anyar No. 10, Surabaya',
                'service_zone_id' => $zone->id,
                'latitude' => -7.35,
                'longitude' => 112.77,
                'payment_method' => 'cod',
            ])
            ->assertRedirect()
            ->assertSessionHas('error', 'Minimal pemesanan 10 unit untuk Galon Aqua.');

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(20, $product->fresh()->stock);
    }

    public function test_checkout_blocks_a_cart_below_the_product_minimum(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct([
            'stock' => 20,
            'min_order' => 10,
        ]);

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 9]])
            ->get(route('user.checkout.index'))
            ->assertOk()
            ->assertSee('Ada produk yang jumlahnya belum memenuhi minimum pemesanan')
            ->assertSee('Periksa keranjang')
            ->assertDontSee('data-checkout-submit', false);
    }

    public function test_checkout_offers_address_creation_when_user_has_no_addresses(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->get(route('user.checkout.index'))
            ->assertOk()
            ->assertSee('Belum ada alamat tersimpan')
            ->assertSee('id="checkout-address-new"', false)
            ->assertSee('Alamat ini diisi otomatis dari lokasi dan tidak dapat diedit.')
            ->assertSee('Alamat ini akan otomatis disimpan')
            ->assertDontSee('name="save_address"', false)
            ->assertSee('Buat pesanan');
    }

    public function test_customer_checkout_automatically_saves_new_address_for_future_use(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $zone = ServiceZone::where('code', 'WIL-1')->firstOrFail();

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->post(route('user.checkout.store'), [
                'address_id' => 'new',
                'label' => 'Rumah',
                'house_number' => '10A',
                'recipient_name' => 'Pelanggan Baru',
                'full_address' => 'Jl. Gunung Anyar No. 10, Surabaya',
                'service_zone_id' => $zone->id,
                'latitude' => -7.35,
                'longitude' => 112.77,
                'payment_method' => 'cod',
            ])
            ->assertRedirect(route('user.orders.index'))
            ->assertSessionHas('success', 'Pesanan berhasil dibuat.');

        $this->assertDatabaseHas('addresses', [
            'user_id' => $user->id,
            'label' => 'Rumah',
            'house_number' => '10A',
            'recipient_name' => 'Pelanggan Baru',
            'service_zone_id' => $zone->id,
            'is_saved' => true,
        ]);

        $address = Address::sole();
        $order = Order::sole();
        $this->assertSame($address->id, $order->address_id);
        $this->assertSame('10A', $order->order_house_number);
        $this->assertSame('Pelanggan Baru', $order->order_recipient_name);

        $this->actingAs($user)
            ->get(route('user.addresses.index'))
            ->assertOk()
            ->assertSee('Jl. Gunung Anyar No. 10, Surabaya');

        $this->withSession(['cart' => [$product->id => 1]])
            ->get(route('user.checkout.index'))
            ->assertOk()
            ->assertSee('value="'.$address->id.'"', false)
            ->assertSee('Jl. Gunung Anyar No. 10, Surabaya');
    }

    public function test_gallon_checkout_snapshots_wholesale_price_without_stacking_first_purchase_discount(): void
    {
        $user = User::factory()->create();
        $product = $this->createGallonProduct([
            'price' => 22000,
            'stock' => 200,
            'min_order' => 10,
        ]);
        $address = $this->createAddress($user);

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 100]])
            ->get(route('user.checkout.index'))
            ->assertOk()
            ->assertSee('Harga grosir · hemat 10%')
            ->assertSee('data-order-subtotal="1980000"', false)
            ->assertSee('data-order-discount="0"', false)
            ->assertSee('Pesanan ini menggunakan harga grosir; promo pembelian pertama tidak ditumpuk.');

        $this->withSession(['cart' => [$product->id => 100]])
            ->post(route('user.checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'cod',
            ])
            ->assertRedirect(route('user.orders.index'))
            ->assertSessionHas('success', 'Pesanan berhasil dibuat.');

        $order = Order::sole();
        $this->assertSame(0, $order->discount_amount);
        $this->assertSame(100, $order->items->sole()->quantity);
        $this->assertSame(19800, $order->items->sole()->price_snapshot);
        $this->assertSame(1980000 + $order->delivery_fee, $order->total_price);
    }

    public function test_customer_can_save_a_new_checkout_address_for_future_use(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $zone = ServiceZone::where('code', 'WIL-1')->firstOrFail();

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->post(route('user.checkout.store'), [
                'address_id' => 'new',
                'label' => 'Rumah',
                'house_number' => '10A',
                'recipient_name' => 'Pelanggan Baru',
                'full_address' => 'Jl. Gunung Anyar No. 10, Surabaya',
                'service_zone_id' => $zone->id,
                'latitude' => -7.35,
                'longitude' => 112.77,
                'is_primary' => '1',
                'payment_method' => 'cod',
            ])
            ->assertRedirect(route('user.orders.index'));

        $this->assertDatabaseHas('addresses', [
            'user_id' => $user->id,
            'service_zone_id' => $zone->id,
            'is_saved' => true,
            'is_primary' => true,
        ]);
    }

    public function test_checkout_requires_house_number_and_recipient_for_legacy_saved_address_and_saves_them(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $address = $this->createAddress($user, [
            'house_number' => null,
            'recipient_name' => null,
        ]);
        $payload = [
            'address_id' => $address->id,
            'house_number' => '22B',
            'recipient_name' => 'Penerima Lama',
            'payment_method' => 'cod',
        ];

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->post(route('user.checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'cod',
            ])
            ->assertSessionHasErrors(['house_number', 'recipient_name']);

        $this->withSession(['cart' => [$product->id => 1]])
            ->post(route('user.checkout.store'), $payload)
            ->assertRedirect(route('user.orders.index'));

        $this->assertDatabaseHas('addresses', [
            'id' => $address->id,
            'house_number' => '22B',
            'recipient_name' => 'Penerima Lama',
        ]);
        $this->assertDatabaseHas('orders', [
            'address_id' => $address->id,
            'order_house_number' => '22B',
            'order_recipient_name' => 'Penerima Lama',
        ]);
    }

    public function test_checkout_suggests_and_saves_a_region_for_a_legacy_address(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $address = $this->createAddress($user, [
            'full_address' => 'Jl. Keputih, Kecamatan Sukolilo, Surabaya',
            'is_primary' => true,
            'service_zone_id' => null,
            'detected_area' => null,
        ]);
        $zone = ServiceZone::where('code', 'WIL-2')->firstOrFail();

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->get(route('user.checkout.index'))
            ->assertOk()
            ->assertSee('Wilayah 2 - Kecamatan Sukolilo')
            ->assertDontSee('id="checkout-address-zone-'.$address->id.'"', false);

        $this->withSession(['cart' => [$product->id => 1]])
            ->post(route('user.checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'cod',
            ])
            ->assertRedirect(route('user.orders.index'))
            ->assertSessionHas('success', 'Pesanan berhasil dibuat.');

        $this->assertDatabaseHas('addresses', [
            'id' => $address->id,
            'service_zone_id' => $zone->id,
        ]);
    }

    public function test_checkout_requires_a_region_for_an_unconfigured_saved_address(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $address = $this->createAddress($user, ['service_zone_id' => null]);

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->post(route('user.checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'cod',
            ])
            ->assertSessionHasErrors('address_id');

        $this->assertSame(0, Order::count());
    }

    public function test_customer_can_create_an_order_from_checkout(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct(['stock' => 8]);
        $address = $this->createAddress($user, ['is_primary' => true]);

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 2]])
            ->post(route('user.checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'cod',
                'notes' => 'Hubungi saat tiba.',
            ])
            ->assertRedirect(route('user.orders.index'))
            ->assertSessionHas('success', 'Pesanan berhasil dibuat.')
            ->assertSessionMissing('cart');

        $order = Order::with('items')->sole();

        $this->assertSame($user->id, $order->user_id);
        $this->assertSame($address->id, $order->address_id);
        $this->assertSame(39100, $order->total_price);
        $this->assertSame(8400, $order->discount_amount);
        $this->assertSame(5500, $order->delivery_fee);
        $this->assertSame('cod', $order->payment_method);
        $this->assertSame('confirmed', $order->status);
        $this->assertSame('Gunung Anyar', $order->order_service_zone_area);
        $this->assertSame('Hubungi saat tiba.', $order->notes);
        $this->assertSame(2, $order->items->sole()->quantity);
        $this->assertSame(21000, $order->items->sole()->price_snapshot);
        $this->assertSame(6, $product->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'recorded_by' => $user->id,
            'movement_type' => 'sale',
            'quantity' => -2,
            'stock_before' => 8,
            'stock_after' => 6,
            'reference_type' => 'order_item',
        ]);
        $this->assertDatabaseHas('deliveries', [
            'order_id' => $order->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('delivery_items', [
            'delivery_id' => Delivery::query()->where('order_id', $order->id)->value('id'),
            'order_item_id' => $order->items()->value('id'),
            'quantity' => 2,
        ]);

        $this->get(route('user.orders.index'))
            ->assertOk()
            ->assertSee('Pesanan berhasil dibuat.')
            ->assertSee('Galon Aqua')
            ->assertSee('Ongkir Rp5.500')
            ->assertSee('Pembayaran: COD — Bayar saat diterima · Belum dibayar')
            ->assertSee('Dikonfirmasi')
            ->assertSee('Hubungi saat tiba.');
    }

    public function test_checkout_rejects_unsupported_payment_methods(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $address = $this->createAddress($user);

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->post(route('user.checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'credit_card',
            ])
            ->assertSessionHasErrors('payment_method');

        $this->assertSame(0, Order::count());
    }

    public function test_checkout_accepts_bank_transfer_when_account_is_configured(): void
    {
        config([
            'payments.bank_transfer.bank_name' => 'ShopeePay',
            'payments.bank_transfer.account_name' => 'Moch. Naufal Nashiruddin',
            'payments.bank_transfer.account_number' => '1234567890',
        ]);
        $user = User::factory()->create();
        $product = $this->createProduct();
        $address = $this->createAddress($user);

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->get(route('user.checkout.index'))
            ->assertOk()
            ->assertSee('Transfer ke e-wallet')
            ->assertSee('Tujuan pembayaran')
            ->assertSee('M*** N*** N***')
            ->assertDontSee('Moch. Naufal Nashiruddin')
            ->assertSee('has-[:checked]:border-[#31569e]', false)
            ->assertSee('has-[:checked]:bg-[#f4f7ff]', false)
            ->assertSeeInOrder([
                'ShopeePay · 1234567890',
                'DANA · 1234567890',
                'GoPay · 1234567890',
            ]);

        $this->withSession(['cart' => [$product->id => 1]])
            ->post(route('user.checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'bank_transfer',
            ])
            ->assertRedirect(route('user.orders.index'));

        $this->assertSame('bank_transfer', Order::sole()->payment_method);
        $this->assertSame('unpaid', Order::sole()->payment_status);
        $this->assertSame('pending', Order::sole()->status);
        $this->assertEquals(
            Order::sole()->ordered_at->copy()->addHours(24)->timestamp,
            Order::sole()->payment_deadline_at->timestamp,
        );
        $this->assertSame(1, Order::sole()->items()->count());
    }

    public function test_checkout_does_not_accept_bank_transfer_without_account_configuration(): void
    {
        config([
            'payments.bank_transfer.bank_name' => null,
            'payments.bank_transfer.account_name' => null,
            'payments.bank_transfer.account_number' => null,
        ]);
        $user = User::factory()->create();
        $product = $this->createProduct();
        $address = $this->createAddress($user);

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->get(route('user.checkout.index'))
            ->assertOk()
            ->assertSee('Pembayaran transfer belum dikonfigurasi.')
            ->assertDontSee('Transfer ke');

        $this->withSession(['cart' => [$product->id => 1]])
            ->post(route('user.checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'bank_transfer',
            ])
            ->assertRedirect()
            ->assertSessionHas('error', 'Pembayaran transfer belum dikonfigurasi. Admin perlu mengisi rekening bank atau e-wallet tujuan.');

        $this->assertSame(0, Order::count());
    }

    public function test_checkout_uses_the_configured_delivery_fee(): void
    {
        config(['delivery.minimum_fee' => 8500]);
        $user = User::factory()->create();
        $product = $this->createProduct(['stock' => 8]);
        $address = $this->createAddress($user);

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->post(route('user.checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'cod',
            ])
            ->assertRedirect(route('user.orders.index'));

        $order = Order::sole();

        $this->assertSame(8500, $order->delivery_fee);
        $this->assertSame(25300, $order->total_price);
        $this->assertSame(4200, $order->discount_amount);
    }

    public function test_cancelled_orders_do_not_consume_first_purchase_discount(): void
    {
        $user = User::factory()->create();
        $address = $this->createAddress($user);
        $product = $this->createProduct();
        Order::create([
            'user_id' => $user->id,
            'address_id' => $address->id,
            'status' => 'cancelled',
            'total_price' => 26000,
            'discount_amount' => 4200,
            'delivery_fee' => 5000,
            'payment_method' => 'cod',
            'payment_status' => 'unpaid',
        ]);

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->post(route('user.checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'cod',
            ])
            ->assertRedirect(route('user.orders.index'));

        $order = Order::latest('id')->firstOrFail();
        $this->assertSame(4200, $order->discount_amount);
        $this->assertSame(22300, $order->total_price);
    }

    public function test_active_orders_reserve_first_purchase_promo_and_cancellation_returns_right(): void
    {
        $user = User::factory()->create();
        $address = $this->createAddress($user);
        $product = $this->createProduct();
        $promoOrder = Order::create([
            'user_id' => $user->id,
            'address_id' => $address->id,
            'status' => 'pending',
            'total_price' => 21800,
            'discount_amount' => 4200,
            'delivery_fee' => 5000,
            'payment_method' => 'cod',
            'payment_status' => 'unpaid',
        ]);

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->post(route('user.checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'cod',
            ])
            ->assertRedirect(route('user.orders.index'));

        $secondOrder = Order::latest('id')->firstOrFail();
        $this->assertSame(0, $secondOrder->discount_amount);

        $promoOrder->update(['status' => 'cancelled']);
        $secondOrder->update(['status' => 'cancelled']);
        $this->withSession(['cart' => [$product->id => 1]])
            ->post(route('user.checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'cod',
            ])
            ->assertRedirect(route('user.orders.index'));

        $thirdOrder = Order::latest('id')->firstOrFail();
        $this->assertSame(4200, $thirdOrder->discount_amount);
    }

    public function test_uncompleted_order_holds_promo_but_completed_order_consumes_it(): void
    {
        $user = User::factory()->create();
        $address = $this->createAddress($user);
        $product = $this->createProduct();
        $order = Order::create([
            'user_id' => $user->id,
            'address_id' => $address->id,
            'status' => 'pending',
            'total_price' => 26000,
            'delivery_fee' => 5000,
            'payment_method' => 'cod',
            'payment_status' => 'unpaid',
        ]);

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->get(route('user.checkout.index'))
            ->assertOk()
            ->assertSee('data-order-discount="0"', false)
            ->assertDontSee('Hak promo ditahan selama ada pesanan yang belum selesai');

        $order->update(['status' => 'delivered']);

        $this->withSession(['cart' => [$product->id => 1]])
            ->get(route('user.checkout.index'))
            ->assertOk()
            ->assertSee('data-order-discount="0"', false)
            ->assertDontSee('Promo pembelian pertama sudah digunakan setelah pesanan sebelumnya selesai diantar.');
    }

    public function test_checkout_does_not_apply_first_purchase_discount_to_returning_customers(): void
    {
        $user = User::factory()->create();
        $address = $this->createAddress($user);
        $product = $this->createProduct();
        Order::create([
            'user_id' => $user->id,
            'address_id' => $address->id,
            'status' => 'delivered',
            'total_price' => 26000,
            'delivery_fee' => 5000,
            'payment_method' => 'cod',
            'payment_status' => 'paid',
        ]);

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->post(route('user.checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'cod',
            ])
            ->assertRedirect(route('user.orders.index'));

        $order = Order::latest('id')->firstOrFail();
        $this->assertSame(0, $order->discount_amount);
        $this->assertSame(26500, $order->total_price);
    }

    public function test_customer_can_cancel_before_dispatch_and_restore_stock_without_changing_order_address(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct(['stock' => 8]);
        $address = $this->createAddress($user);

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 2]])
            ->post(route('user.checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'cod',
            ])
            ->assertRedirect(route('user.orders.index'));

        $order = Order::with('delivery')->sole();
        $this->assertSame(6, $product->fresh()->stock);
        $this->assertSame('Rumah', $order->delivery_address_label);
        $this->assertSame('Jl. Gunung Anyar No. 10, Surabaya', $order->delivery_address);
        $this->assertSame(-7.35, (float) $order->delivery_latitude);

        $address->update([
            'label' => 'Rumah baru',
            'full_address' => 'Alamat yang diperbarui',
            'latitude' => -7.36,
            'longitude' => 112.78,
        ]);
        $order->refresh();
        $this->assertSame('Jl. Gunung Anyar No. 10, Surabaya', $order->delivery_address);
        $this->assertSame(-7.35, (float) $order->delivery_latitude);

        $this->post(route('user.orders.cancel', $order), ['reason' => 'Salah memilih jumlah'])
            ->assertRedirect(route('user.orders.show', $order))
            ->assertSessionHas('success', 'Pesanan berhasil dibatalkan dan stok telah dikembalikan.');

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('cancelled', $order->fresh()->payment_status);
        $this->assertSame('Salah memilih jumlah', $order->fresh()->cancellation_reason);
        $this->assertNotNull($order->fresh()->stock_restored_at);
        $this->assertSame(8, $product->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'recorded_by' => $user->id,
            'movement_type' => 'cancellation_return',
            'quantity' => 2,
            'stock_before' => 6,
            'stock_after' => 8,
            'reference_type' => 'order_item',
        ]);
        $this->assertSame('failed', $order->delivery->fresh()->status);

        $this->post(route('user.orders.cancel', $order), [])
            ->assertSessionHasErrors('order');
        $this->assertSame(8, $product->fresh()->stock);
    }

    public function test_customer_cannot_cancel_after_the_courier_starts_delivery(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct(['stock' => 8]);
        $address = $this->createAddress($user);

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->post(route('user.checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'cod',
            ])
            ->assertRedirect(route('user.orders.index'));

        $order = Order::with('delivery')->sole();
        $order->update(['status' => 'processing']);
        $order->delivery->update(['status' => 'in_transit']);

        $this->post(route('user.orders.cancel', $order), [])
            ->assertSessionHasErrors('order');

        $this->assertSame('processing', $order->fresh()->status);
        $this->assertSame(7, $product->fresh()->stock);
    }

    public function test_checkout_shipping_quote_uses_round_trip_distance_and_smallest_suitable_vehicle(): void
    {
        $user = User::factory()->create();
        $address = $this->createAddress($user);
        $product = $this->createProduct(['stock' => 40]);

        foreach ([
            1 => ['Sepeda motor', 5500],
            3 => ['Tosa', 11000],
            16 => ['Pick up', 11000],
            36 => ['Truck', 22000],
            110 => ['Ban Double (Truk Double)', 22000],
            360 => ['Ban Double (Truk Double)', 22000],
            400 => ['Ban Double (Truk Double)', 22000],
            490 => ['Ban Double (Truk Double) + Truck', 44000],
        ] as $quantity => [$vehicleType, $deliveryFee]) {
            $this->actingAs($user)
                ->withSession(['cart' => [$product->id => $quantity]])
                ->postJson(route('user.checkout.shipping-quote'), [
                    'address_id' => $address->id,
                ])
                ->assertOk()
                ->assertJsonPath('distance_meters', 10001)
                ->assertJsonPath('billed_kilometers', 11)
                ->assertJsonPath('vehicle_type', $vehicleType)
                ->assertJsonPath('delivery_fee', $deliveryFee)
                ->assertJsonPath('trip_count', $quantity > 400 ? 2 : 1)
                ->assertJsonPath('total_load_points', $quantity)
                ->assertJsonPath('capacity_status.status', $quantity > 400 ? 'merah' : ($quantity >= 360 ? 'kuning' : 'hijau'));
        }

        Http::assertSent(function (HttpRequest $request): bool {
            $path = rawurldecode((string) parse_url($request->url(), PHP_URL_PATH));

            return str_ends_with($path, '112.7677984,-7.3414987;112.7700000,-7.3500000;112.7677984,-7.3414987');
        });
    }

    public function test_checkout_automatically_splits_an_oversized_order_into_deliveries(): void
    {
        $user = User::factory()->create();
        $product = $this->createGallonProduct([
            'stock' => 500,
            'min_order' => 10,
            'unit' => 'dus',
        ]);
        $address = $this->createAddress($user);

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 490]])
            ->post(route('user.checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'cod',
            ])
            ->assertRedirect(route('user.orders.index'))
            ->assertSessionHas('success', 'Pesanan berhasil dibuat.');

        $order = Order::sole();
        $this->assertNotNull($order->split_at);
        $this->assertSame(44000, $order->delivery_fee);
        $this->assertCount(2, $order->deliveries);
        $this->assertSame([400, 90], $order->deliveries->sortBy('shipment_number')->map(
            fn (Delivery $delivery): int => (int) $delivery->items->sum('quantity'),
        )->values()->all());
        $this->assertSame(490, $order->items->sole()->quantity);
    }

    public function test_checkout_capacity_uses_product_load_points_instead_of_item_quantity(): void
    {
        $user = User::factory()->create();
        $product = $this->createGallonProduct([
            'stock' => 900,
            'min_order' => 10,
            'unit' => 'dus',
            'poin_muatan' => 0.5,
        ]);
        $address = $this->createAddress($user);

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 801]])
            ->post(route('user.checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'cod',
            ])
            ->assertRedirect(route('user.orders.index'))
            ->assertSessionHas('success', 'Pesanan berhasil dibuat.');

        $order = Order::sole();
        $this->assertNotNull($order->split_at);
        $this->assertCount(2, $order->deliveries);
        $this->assertEquals([400.0, 0.5], $order->deliveries->sortBy('shipment_number')->map(
            fn (Delivery $delivery): float => (float) app(\App\Support\CourierCapacity::class)->deliveryLoad($delivery),
        )->values()->all());
    }

    public function test_checkout_rejects_saved_addresses_outside_the_service_radius(): void
    {
        $user = User::factory()->create();
        $address = $this->createAddress($user, [
            'latitude' => config('routing.depot.latitude') - 0.21,
            'longitude' => config('routing.depot.longitude'),
        ]);
        $product = $this->createProduct();

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->postJson(route('user.checkout.shipping-quote'), [
                'address_id' => $address->id,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Alamat berada di luar jangkauan layanan. Batas maksimum 22 km garis lurus dari depo.');

        $this->withSession(['cart' => [$product->id => 1]])
            ->post(route('user.checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'cod',
            ])
            ->assertSessionHasErrors('address_id');

        $this->assertDatabaseCount('orders', 0);
        Http::assertNothingSent();
    }

    public function test_checkout_accepts_an_address_just_inside_the_service_radius(): void
    {
        $user = User::factory()->create();
        $latitude = (float) config('routing.depot.latitude') + rad2deg(21.99 / 6371.0088);
        $address = $this->createAddress($user, [
            'latitude' => $latitude,
            'longitude' => config('routing.depot.longitude'),
        ]);
        $product = $this->createProduct();

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->postJson(route('user.checkout.shipping-quote'), [
                'address_id' => $address->id,
            ])
            ->assertOk()
            ->assertJsonPath('distance_meters', 10001);
    }

    public function test_checkout_rejects_a_new_address_outside_the_service_radius(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $zone = ServiceZone::where('code', 'WIL-1')->firstOrFail();

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->post(route('user.checkout.store'), [
                'address_id' => 'new',
                'label' => 'Rumah',
                'house_number' => '10',
                'recipient_name' => 'Pelanggan',
                'full_address' => 'Alamat di luar jangkauan',
                'service_zone_id' => $zone->id,
                'latitude' => config('routing.depot.latitude') - 0.21,
                'longitude' => config('routing.depot.longitude'),
                'payment_method' => 'cod',
            ])
            ->assertSessionHasErrors('latitude');

        $this->assertDatabaseCount('orders', 0);
        Http::assertNothingSent();
    }

    public function test_checkout_shipping_quote_uses_per_kilometer_rate_above_minimum(): void
    {
        config(['delivery.minimum_fee' => 5000]);
        Http::fake([
            'http://osrm.test/route/v1/driving/*' => Http::response([
                'code' => 'Ok',
                'routes' => [[
                    'distance' => 10001,
                    'duration' => 1200,
                    'legs' => [
                        ['distance' => 5000, 'duration' => 600],
                        ['distance' => 5001, 'duration' => 600],
                    ],
                ]],
            ]),
        ]);
        $user = User::factory()->create();
        $address = $this->createAddress($user);
        $product = $this->createProduct();

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->postJson(route('user.checkout.shipping-quote'), [
                'address_id' => $address->id,
            ])
            ->assertOk()
            ->assertJsonPath('distance_meters', 10001)
            ->assertJsonPath('billed_kilometers', 11)
            ->assertJsonPath('rate_per_km', 500)
            ->assertJsonPath('delivery_fee', 5500);
    }

    public function test_checkout_requires_valid_coordinates_and_osrm_route_before_creating_order(): void
    {
        $this->osrmNoRoute = true;
        $user = User::factory()->create();
        $product = $this->createProduct();
        $address = $this->createAddress($user);

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->post(route('user.checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'cod',
            ])
            ->assertRedirect()
            ->assertSessionHas('error', 'OSRM tidak dapat menghitung jarak pulang-pergi dari depo ke alamat.');

        $this->assertSame(0, Order::count());
    }

    public function test_checkout_rejects_an_address_owned_by_another_user(): void
    {
        $user = User::factory()->create();
        $otherUserAddress = $this->createAddress(User::factory()->create());
        $product = $this->createProduct();

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->post(route('user.checkout.store'), [
                'address_id' => $otherUserAddress->id,
                'payment_method' => 'cod',
            ])
            ->assertSessionHasErrors('address_id');

        $this->assertSame(0, Order::count());
    }

    public function test_checkout_does_not_create_an_order_when_stock_changed(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct(['stock' => 1]);
        $address = $this->createAddress($user);

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 2]])
            ->post(route('user.checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'cod',
            ])
            ->assertRedirect()
            ->assertSessionHas('error', 'Stok Galon Aqua tidak mencukupi.')
            ->assertSessionHas('cart', [$product->id => 2]);

        $this->assertSame(0, Order::count());
        $this->assertSame(0, OrderItem::count());
        $this->assertSame(0, Delivery::count());
        $this->assertSame(1, $product->fresh()->stock);
    }

    public function test_checkout_rejects_products_removed_from_the_catalog(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $this->createAddress($user);

        $this->actingAs($user)
            ->withSession(['cart' => [$product->id => 1]])
            ->get(route('user.checkout.index'))
            ->assertOk();

        $product->delete();

        $this->get(route('user.checkout.index'))
            ->assertRedirect(route('user.cart.index'))
            ->assertSessionHas('error');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createProduct(array $attributes = []): Product
    {
        $category = Category::create([
            'name' => 'Kategori Uji',
            'slug' => 'kategori-uji',
        ]);

        return Product::create(array_merge([
            'category_id' => $category->id,
            'name' => 'Galon Aqua',
            'description' => 'Air minum untuk kebutuhan keluarga.',
            'slug' => 'galon-aqua',
            'price' => 21000,
            'stock' => 10,
            'min_order' => 1,
            'unit' => 'unit',
            'is_active' => true,
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createAddress(User $user, array $attributes = []): Address
    {
        return $user->addresses()->create(array_merge([
            'label' => 'Rumah',
            'full_address' => 'Jl. Gunung Anyar No. 10, Surabaya',
            'detected_area' => 'Gunung Anyar',
            'house_number' => '10',
            'recipient_name' => 'Pelanggan Tes',
            'service_zone_id' => ServiceZone::where('code', 'WIL-1')->value('id'),
            'latitude' => -7.35,
            'longitude' => 112.77,
            'is_primary' => false,
        ], $attributes));
    }

    private function createGallonProduct(array $attributes = []): Product
    {
        $category = Category::create([
            'name' => 'Air Galon',
            'slug' => 'air-galon',
        ]);

        return Product::create(array_merge([
            'category_id' => $category->id,
            'name' => 'Aqua Galon Refill',
            'description' => 'Air minum untuk kebutuhan keluarga.',
            'slug' => 'aqua-galon-refill',
            'price' => 22000,
            'stock' => 200,
            'min_order' => 10,
            'unit' => 'galon',
            'is_active' => true,
        ], $attributes));
    }
}
