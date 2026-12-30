<?php

namespace Tests\Feature\Admin;

use App\Models\Address;
use App\Models\Category;
use App\Models\Courier;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Product;
use App\Models\Route as DeliveryRoute;
use App\Models\ServiceZone;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\DeliveryUpdateNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class RouteOptimizationTest extends TestCase
{
    use RefreshDatabase;

    private bool $osrmNoRoute = false;

    private ?array $osrmDistanceMatrix = null;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(now(config('app.display_timezone'))->format('Y-m-d H:i:s'));

        config([
            'routing.depot.latitude' => 0.0,
            'routing.depot.longitude' => 0.0,
            'services.osrm.url' => 'http://osrm.test',
        ]);

        Http::fake([
            'http://osrm.test/table/v1/driving/*' => fn (HttpRequest $request) => $this->tableResponse($request),
            'http://osrm.test/route/v1/driving/*' => fn (HttpRequest $request) => $this->routeResponse($request),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_admin_can_preview_osrm_tsp_route_for_selected_deliveries(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = $this->createCourier();
        $first = $this->createDelivery(0.0, 0.0);
        $farther = $this->createDelivery(0.0, 1.0);
        $nearer = $this->createDelivery(0.0, 0.5);

        $response = $this->actingAs($admin)
            ->get(route('admin.routes.optimize', [
                'courier_id' => $courier->id,
                'route_date' => today()->addDay()->toDateString(),
                'service_zone_id' => $this->serviceZoneId(),
                'delivery_ids' => [$first->id, $farther->id, $nearer->id],
            ]))
            ->assertOk()
            ->assertViewHas('routingError', null);

        $response
            ->assertSee('Optimasi Rute')
            ->assertSee('Pratinjau rute')
            ->assertSee('Rute pulang-pergi dari OSRM')
            ->assertSee('Legenda peta rute', false)
            ->assertSee('Pulang · garis putus-putus')
            ->assertSee('Pergi')
            ->assertSee('Arah perjalanan:', false)
            ->assertSee('Depo → 1 → 2 → 3 → Depo', false)
            ->assertSee('Tetapkan ke Kurir')
            ->assertSee('Konfigurasi Rute')
            ->assertSee('matriks jarak jalan OSRM')
            ->assertSee('Urutan pengantaran')
            ->assertSee('Optimasi jarak jalan (TSP)')
            ->assertSee('Estimasi waktu jalan')
            ->assertSee('min="'.today()->toDateString().'"', false);

        $response->assertViewHas('routePlan', function ($routePlan) use ($first, $nearer, $farther): bool {
            return $routePlan->pluck('id')->all() === [$first->id, $nearer->id, $farther->id]
                && $routePlan[0]->segment_distance_meters === 1000
                && $routePlan[1]->segment_duration_seconds === 120;
        })->assertViewHas('routeMapPoints', function ($routeMapPoints): bool {
            return $routeMapPoints[0]['label'] === 'D'
                && $routeMapPoints[0]['latitude'] === 0.0
                && count($routeMapPoints) === 4;
        })->assertViewHas('routeGeometry', fn (array $geometry): bool => count($geometry) === 5
            && $geometry[0] === $geometry[4])
            ->assertViewHas('manualDistanceMeters', 200000)
            ->assertSee('Perbandingan efisiensi jarak')
            ->assertSee('Kembali ke depo');
    }

    public function test_zone_selector_shows_the_number_of_deliveries_ready_to_route_per_zone(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $gunungAnyarZoneId = $this->serviceZoneId();
        $sukoliloZoneId = (int) ServiceZone::query()->where('code', 'WIL-2')->value('id');

        $this->createDelivery(0.0, 0.1);
        $this->createDelivery(0.0, 0.2, $sukoliloZoneId);
        $this->createDelivery(null, null);
        $alreadyAssigned = $this->createDelivery(0.0, 0.3);
        $alreadyAssigned->update(['status' => 'assigned']);
        $unpaidTransfer = $this->createDelivery(0.0, 0.4);
        $unpaidTransfer->order->update([
            'payment_method' => 'bank_transfer',
            'payment_status' => 'unpaid',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.routes.optimize', ['service_zone_id' => $gunungAnyarZoneId]))
            ->assertOk()
            ->assertSee('WIL-1 — Surabaya tengah/selatan')
            ->assertSee('WIL-2 — Surabaya timur/utara')
            ->assertSee('(1 aktif)')
            ->assertSee('Jumlah mencakup pesanan aktif yang siap dimasukkan ke rute')
            ->assertSee("document.querySelectorAll('[data-route-delivery]').forEach(input => input.checked = false)", false)
            ->assertSee("this.form.querySelector('#route-courier').value = ''", false);

        $response->assertViewHas('serviceZoneDeliveryCounts', fn ($counts): bool => $counts[$gunungAnyarZoneId] === 1
            && $counts[$sukoliloZoneId] === 1);
    }

    public function test_admin_can_preview_manual_route_in_active_delivery_list_order(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $first = $this->createDelivery(0.0, 0.1);
        $second = $this->createDelivery(0.0, 0.2);
        $third = $this->createDelivery(0.0, 0.3);

        $response = $this->actingAs($admin)
            ->get(route('admin.routes.optimize', [
                'service_zone_id' => $this->serviceZoneId(),
                'route_mode' => 'manual',
                'delivery_ids' => [$third->id, $first->id, $second->id],
            ]))
            ->assertOk()
            ->assertSee('Manual · urutan daftar')
            ->assertSee('Urutan manual · daftar pesanan aktif')
            ->assertSee('tanpa optimasi TSP')
            ->assertDontSee('Perbandingan efisiensi jarak');

        $response->assertViewHas('routePlan', fn ($routePlan) => $routePlan->pluck('id')->all() === [
            $first->id,
            $second->id,
            $third->id,
        ])->assertViewHas('routeMode', 'manual')
            ->assertViewHas('routeMapPoints', fn ($points) => array_column($points, 'label') === ['D', '1', '2', '3'])
            ->assertViewHas('comparisonDistanceMeters', null);

        Http::assertNotSent(fn (HttpRequest $request): bool => str_contains($request->url(), '/table/v1/driving/'));
    }

    public function test_admin_cannot_select_or_assign_routes_for_past_dates(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $pastDate = today()->subDay()->toDateString();
        $courier = $this->createCourier();
        $delivery = $this->createDelivery(0.0, 0.0);

        $this->actingAs($admin)
            ->from(route('admin.routes.optimize'))
            ->get(route('admin.routes.optimize', ['route_date' => $pastDate]))
            ->assertRedirect(route('admin.routes.optimize'))
            ->assertSessionHasErrors('route_date');

        $this->from(route('admin.routes.optimize'))
            ->post(route('admin.routes.store'), [
                'courier_id' => $courier->id,
                'route_date' => $pastDate,
                'service_zone_id' => $this->serviceZoneId(),
                'delivery_ids' => [$delivery->id],
            ])
            ->assertRedirect(route('admin.routes.optimize'))
            ->assertSessionHasErrors('route_date');

        $this->assertDatabaseCount('routes', 0);
        $this->assertSame('pending', $delivery->fresh()->status);
    }

    public function test_manual_route_assignment_keeps_active_delivery_list_order(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = $this->createCourier();
        $first = $this->createDelivery(0.0, 0.1);
        $second = $this->createDelivery(0.0, 0.2);
        $third = $this->createDelivery(0.0, 0.3);

        $this->actingAs($admin)
            ->post(route('admin.routes.store'), [
                'courier_id' => $courier->id,
                'route_date' => today()->addDay()->toDateString(),
                'service_zone_id' => $this->serviceZoneId(),
                'route_mode' => 'manual',
                'delivery_ids' => [$third->id, $first->id, $second->id],
            ])
            ->assertRedirect(route('admin.routes.optimize'))
            ->assertSessionHas('success', 'Rute pengantaran berhasil dibuat.');

        $this->assertSame(
            [$first->id, $second->id, $third->id],
            DeliveryRoute::sole()->stops->pluck('delivery_id')->all(),
        );
    }

    public function test_admin_can_create_route_in_the_previewed_order_and_assign_deliveries(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = $this->createCourier();
        $first = $this->createDelivery(0.0, 0.0);
        $farther = $this->createDelivery(0.0, 1.0);
        $nearer = $this->createDelivery(0.0, 0.5);

        $this->actingAs($admin)
            ->post(route('admin.routes.store'), [
                'courier_id' => $courier->id,
                'route_date' => today()->addDay()->toDateString(),
                'service_zone_id' => $this->serviceZoneId(),
                'delivery_ids' => [$first->id, $farther->id, $nearer->id],
            ])
            ->assertRedirect(route('admin.routes.optimize'))
            ->assertSessionHas('success', 'Rute pengantaran berhasil dibuat.');

        $route = DeliveryRoute::sole();
        $this->assertSame(today()->addDay()->toDateString(), $route->route_date->toDateString());
        $this->assertSame(4000, $route->total_distance_meters);
        $this->assertSame(480, $route->total_duration_seconds);
        $this->assertCount(5, $route->route_geometry);
        $this->assertSame($route->route_geometry[0], $route->route_geometry[4]);
        $this->assertSame(
            [$first->id, $nearer->id, $farther->id],
            $route->stops->pluck('delivery_id')->all(),
        );
        $this->assertSame(1000, $route->stops->first()->distance_from_previous_meters);
        $this->assertSame('delivery_scheduled', $first->order->user->notifications()->sole()->data['event']);
        $this->assertSame('delivery_scheduled', $nearer->order->user->notifications()->sole()->data['event']);
        $this->assertSame('delivery_scheduled', $farther->order->user->notifications()->sole()->data['event']);
        $this->assertNotNull($route->stops->last()->distance_from_previous_meters);
        $this->assertFalse($courier->fresh()->is_available);
        $this->assertSame('assigned', $first->fresh()->status);
        $this->assertSame($courier->id, $farther->fresh()->courier_id);
    }

    public function test_route_preview_prioritizes_same_zone_and_labels_cross_zone_assistance(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $sameZoneCourier = $this->createCourier();
        $crossZoneCourier = $this->createCourierInZone($this->otherServiceZoneId());
        $delivery = $this->createDelivery(0.0, 0.1);

        $response = $this->actingAs($admin)
            ->get(route('admin.routes.optimize', [
                'service_zone_id' => $this->serviceZoneId(),
                'courier_id' => $crossZoneCourier->id,
                'delivery_ids' => [$delivery->id],
            ]))
            ->assertOk()
            ->assertSee('Rekomendasi utama · wilayah sama')
            ->assertSee('Opsi alternatif · bantuan lintas wilayah')
            ->assertSee('Kurir dari wilayah');

        $response->assertViewHas('sameZoneCouriers', fn ($couriers): bool => $couriers->pluck('id')->contains($sameZoneCourier->id))
            ->assertViewHas('crossZoneCouriers', fn ($couriers): bool => $couriers->pluck('id')->contains($crossZoneCourier->id))
            ->assertViewHas('selectedCourierIsCrossZone', true);
    }

    public function test_admin_must_confirm_cross_zone_assistance_and_route_records_target_zone(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = $this->createCourierInZone($this->otherServiceZoneId());
        $delivery = $this->createDelivery(0.0, 0.1);
        $routeDate = today()->addDay()->toDateString();
        $payload = [
            'courier_id' => $courier->id,
            'route_date' => $routeDate,
            'service_zone_id' => $this->serviceZoneId(),
            'delivery_ids' => [$delivery->id],
        ];

        $this->actingAs($admin)
            ->from(route('admin.routes.optimize'))
            ->post(route('admin.routes.store'), $payload)
            ->assertRedirect(route('admin.routes.optimize'))
            ->assertSessionHas('error', 'Konfirmasi bantuan lintas wilayah sebelum menetapkan rute.');

        $this->assertDatabaseCount('routes', 0);
        $this->assertSame('pending', $delivery->fresh()->status);

        $this->post(route('admin.routes.store'), [...$payload, 'cross_zone_confirmed' => '1'])
            ->assertRedirect(route('admin.routes.optimize'))
            ->assertSessionHas('success', 'Rute pengantaran berhasil dibuat.');

        $route = DeliveryRoute::sole();
        $this->assertSame($this->serviceZoneId(), $route->service_zone_id);
        $this->assertTrue($route->is_cross_zone);
        $this->assertSame($courier->id, $delivery->fresh()->courier_id);
    }

    public function test_cross_zone_assistance_still_blocks_insufficient_vehicle_capacity(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = Courier::create([
            'name' => 'Kurir Bantuan Kapasitas Kecil',
            'phone' => '081234567890',
            'vehicle_type' => 'Gran Max',
            'vehicle_id' => $this->availableVehicleId('Gran Max'),
            'service_zone_id' => $this->otherServiceZoneId(),
            'is_available' => true,
        ]);
        $delivery = $this->createDelivery(0.0, 0.1);
        $delivery->order->items()->update(['quantity' => 100000]);

        $this->actingAs($admin)
            ->post(route('admin.routes.store'), [
                'courier_id' => $courier->id,
                'route_date' => today()->addDay()->toDateString(),
                'service_zone_id' => $this->serviceZoneId(),
                'cross_zone_confirmed' => '1',
                'delivery_ids' => [$delivery->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('error', 'Total jumlah barang dalam rute melebihi kapasitas kendaraan kurir.');

        $this->assertDatabaseCount('routes', 0);
        $this->assertSame('pending', $delivery->fresh()->status);
    }

    public function test_route_preview_links_oversized_orders_to_existing_split_delivery_flow(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $delivery = $this->createDelivery(0.0, 0.1);
        $minimumVehicleCapacity = (int) Vehicle::query()->where('is_active', true)->min('capacity');
        $delivery->order->items()->update(['quantity' => $minimumVehicleCapacity + 1]);

        $this->actingAs($admin)
            ->get(route('admin.routes.optimize', [
                'service_zone_id' => $this->serviceZoneId(),
                'delivery_ids' => [$delivery->id],
            ]))
            ->assertOk()
            ->assertSee('Alternatif tanpa bantuan lintas wilayah')
            ->assertSee(route('admin.orders.show', $delivery->order))
            ->assertSee('Pecah ORD-'.$delivery->order_id);
    }

    public function test_admin_can_append_to_a_confirmed_cross_zone_route(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = $this->createCourierInZone($this->otherServiceZoneId());
        $existing = $this->createDelivery(0.0, 0.1);
        $newDelivery = $this->createDelivery(0.0, 0.2);
        $route = DeliveryRoute::create([
            'courier_id' => $courier->id,
            'service_zone_id' => $this->serviceZoneId(),
            'route_date' => today()->addDay()->toDateString(),
            'status' => 'planned',
            'is_cross_zone' => true,
        ]);
        $route->stops()->create(['delivery_id' => $existing->id, 'visit_order' => 1]);
        $existing->update(['courier_id' => $courier->id, 'status' => 'assigned']);

        $this->actingAs($admin)
            ->from(route('admin.routes.optimize'))
            ->post(route('admin.routes.append-deliveries', $route), [
                'service_zone_id' => $this->serviceZoneId(),
                'delivery_ids' => [$newDelivery->id],
            ])
            ->assertRedirect(route('admin.routes.optimize'))
            ->assertSessionHas('error', 'Konfirmasi bantuan lintas wilayah sebelum memperbarui rute.');

        $this->post(route('admin.routes.append-deliveries', $route), [
            'service_zone_id' => $this->serviceZoneId(),
            'cross_zone_confirmed' => '1',
            'delivery_ids' => [$newDelivery->id],
        ])
            ->assertRedirect(route('admin.routes.optimize', [
                'route_date' => today()->addDay()->toDateString(),
                'service_zone_id' => $this->serviceZoneId(),
                'append_route_id' => $route->id,
            ]))
            ->assertSessionHas('success', 'Pesanan berhasil ditambahkan dan rute kurir diperbarui.');

        $this->assertSame(
            [$existing->id, $newDelivery->id],
            $route->fresh()->stops->pluck('delivery_id')->all(),
        );
        $this->assertSame($this->serviceZoneId(), $route->fresh()->service_zone_id);
        $this->assertTrue($route->fresh()->is_cross_zone);
    }

    public function test_admin_can_preview_and_append_a_new_delivery_to_a_planned_route(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = $this->createCourier();
        $existing = $this->createDelivery(0.0, 0.1, null, 10, 'galon');
        $newDelivery = $this->createDelivery(0.0, 0.2, null, 10, 'galon');
        $routeDate = today()->addDay()->toDateString();
        $route = DeliveryRoute::create([
            'courier_id' => $courier->id,
            'route_date' => $routeDate,
            'status' => 'planned',
        ]);
        $route->stops()->create([
            'delivery_id' => $existing->id,
            'visit_order' => 1,
        ]);
        $existing->update(['courier_id' => $courier->id, 'status' => 'assigned']);
        $courier->update(['is_available' => false]);

        $this->actingAs($admin)
            ->get(route('admin.routes.optimize', [
                'service_zone_id' => $this->serviceZoneId(),
                'route_date' => $routeDate,
                'append_route_id' => $route->id,
                'delivery_ids' => [$newDelivery->id],
            ]))
            ->assertOk()
            ->assertSee('Batal / Kembali')
            ->assertSee('Tambahkan dan Optimalkan Ulang Rute')
            ->assertSee('10,00 poin muatan')
            ->assertSee(route('admin.routes.append-deliveries', $route), false)
            ->assertViewHas('routePlan', fn ($routePlan): bool => $routePlan->pluck('id')->sort()->values()->all()
                === collect([$existing->id, $newDelivery->id])->sort()->values()->all());
    }

    public function test_append_route_link_is_locked_when_scheduled_route_capacity_is_full(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = $this->createCourier();
        $vehicle = $courier->vehicle;
        $delivery = $this->createDelivery(0.0, 0.1, null, (int) $vehicle->capacity, 'dus');
        $routeDate = today()->addDay()->toDateString();
        $route = DeliveryRoute::create([
            'courier_id' => $courier->id,
            'route_date' => $routeDate,
            'status' => 'planned',
        ]);
        $route->stops()->create([
            'delivery_id' => $delivery->id,
            'visit_order' => 1,
        ]);
        $delivery->update(['courier_id' => $courier->id, 'status' => 'assigned']);

        $this->actingAs($admin)
            ->get(route('admin.routes.optimize', [
                'route_date' => $routeDate,
                'service_zone_id' => $this->serviceZoneId(),
            ]))
            ->assertOk()
            ->assertSee('Kapasitas rute penuh')
            ->assertSee('Tambahan pesanan tidak dapat ditambahkan.')
            ->assertDontSee('Tambah pesanan ke rute');
    }

    public function test_appending_delivery_reoptimizes_route_and_notifies_customers(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = $this->createCourier();
        $existing = $this->createDelivery(0.0, 0.1);
        $newDelivery = $this->createDelivery(0.0, 0.2);
        $routeDate = today()->addDay()->toDateString();
        $route = DeliveryRoute::create([
            'courier_id' => $courier->id,
            'route_date' => $routeDate,
            'status' => 'planned',
        ]);
        $route->stops()->create([
            'delivery_id' => $existing->id,
            'visit_order' => 1,
        ]);
        $existing->update(['courier_id' => $courier->id, 'status' => 'assigned']);
        $courier->update(['is_available' => false]);

        $this->actingAs($admin)
            ->post(route('admin.routes.append-deliveries', $route), [
                'service_zone_id' => $this->serviceZoneId(),
                'delivery_ids' => [$newDelivery->id],
            ])
            ->assertRedirect(route('admin.routes.optimize', [
                'route_date' => $routeDate,
                'service_zone_id' => $this->serviceZoneId(),
                'append_route_id' => $route->id,
            ]))
            ->assertSessionHas('success', 'Pesanan berhasil ditambahkan dan rute kurir diperbarui.');

        $route->refresh();
        $this->assertSame(3000, $route->total_distance_meters);
        $this->assertSame(360, $route->total_duration_seconds);
        $this->assertSame([$existing->id, $newDelivery->id], $route->stops->pluck('delivery_id')->all());
        $this->assertSame('assigned', $newDelivery->fresh()->status);
        $this->assertSame($courier->id, $newDelivery->fresh()->courier_id);
        $this->assertFalse($courier->fresh()->is_available);
        $this->assertSame('delivery_route_updated', $existing->order->user->notifications()->sole()->data['event']);
        $this->assertSame('delivery_scheduled', $newDelivery->order->user->notifications()->sole()->data['event']);
    }

    public function test_appending_delivery_respects_existing_route_capacity(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = $this->createCourier();
        $existing = $this->createDelivery(0.0, 0.1);
        $newDelivery = $this->createDelivery(0.0, 0.2);
        $existing->order->items()->update(['quantity' => $courier->vehicle->capacity]);
        $route = DeliveryRoute::create([
            'courier_id' => $courier->id,
            'route_date' => today()->addDay()->toDateString(),
            'status' => 'planned',
        ]);
        $route->stops()->create([
            'delivery_id' => $existing->id,
            'visit_order' => 1,
        ]);
        $existing->update(['courier_id' => $courier->id, 'status' => 'assigned']);

        $this->actingAs($admin)
            ->post(route('admin.routes.append-deliveries', $route), [
                'service_zone_id' => $this->serviceZoneId(),
                'delivery_ids' => [$newDelivery->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('error', 'Total jumlah barang dalam rute melebihi kapasitas kendaraan kurir.');

        $this->assertCount(1, $route->fresh()->stops);
        $this->assertSame('pending', $newDelivery->fresh()->status);
    }

    public function test_deliveries_cannot_be_added_after_the_courier_starts_the_route(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = $this->createCourier();
        $existing = $this->createDelivery(0.0, 0.1);
        $newDelivery = $this->createDelivery(0.0, 0.2);
        $route = DeliveryRoute::create([
            'courier_id' => $courier->id,
            'route_date' => today()->addDay()->toDateString(),
            'status' => 'in_progress',
        ]);
        $route->stops()->create([
            'delivery_id' => $existing->id,
            'visit_order' => 1,
        ]);
        $existing->update(['courier_id' => $courier->id, 'status' => 'in_transit']);

        $this->actingAs($admin)
            ->post(route('admin.routes.append-deliveries', $route), [
                'service_zone_id' => $this->serviceZoneId(),
                'delivery_ids' => [$newDelivery->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('error', 'Pesanan hanya dapat ditambahkan sebelum kurir memulai rute.');

        $this->assertSame('pending', $newDelivery->fresh()->status);
        $this->assertCount(1, $route->fresh()->stops);
    }

    public function test_initial_schedule_for_a_different_order_day_sends_a_specific_notification(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = $this->createCourier();
        $delivery = $this->createDelivery(0.0, 0.0);
        $orderDate = $delivery->order->ordered_at
            ->timezone(config('app.display_timezone'))
            ->locale('id')
            ->translatedFormat('d F Y');
        $deliveryDate = today()->addDay()->toDateString();

        $this->actingAs($admin)
            ->post(route('admin.routes.store'), [
                'courier_id' => $courier->id,
                'route_date' => $deliveryDate,
                'service_zone_id' => $this->serviceZoneId(),
                'delivery_ids' => [$delivery->id],
            ])
            ->assertRedirect(route('admin.routes.optimize'))
            ->assertSessionHas('success', 'Rute pengantaran berhasil dibuat.');

        $notification = $delivery->order->user->notifications()->sole();
        $this->assertSame('delivery_scheduled', $notification->data['event']);
        $this->assertSame('Mohon maaf, jadwal pengiriman berubah', $notification->data['title']);
        $this->assertStringContainsString('Mohon maaf', $notification->data['message']);
        $this->assertStringContainsString('tidak dapat dilakukan pada hari ini', $notification->data['message']);
        $this->assertStringContainsString('kendala operasional', $notification->data['message']);
        $this->assertStringContainsString('berbeda dari tanggal Anda memesan', $notification->data['message']);
        $this->assertStringContainsString('hubungi kami', $notification->data['message']);
        $this->assertStringContainsString('membatalkan pesanan', $notification->data['message']);
        $this->assertStringContainsString($orderDate, $notification->data['message']);
        $this->assertStringContainsString(today()->addDay()->locale('id')->translatedFormat('d F Y'), $notification->data['message']);
    }

    public function test_admin_can_reschedule_a_planned_route_and_notify_each_customer(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = $this->createCourier();
        $delivery = $this->createDelivery(0.0, 0.0);
        $oldDate = today()->addDay()->toDateString();
        $newDate = today()->addDays(3)->toDateString();
        $route = DeliveryRoute::create([
            'courier_id' => $courier->id,
            'route_date' => $oldDate,
            'status' => 'planned',
        ]);
        $route->stops()->create([
            'delivery_id' => $delivery->id,
            'visit_order' => 1,
        ]);
        $delivery->update(['courier_id' => $courier->id, 'status' => 'assigned']);

        $this->actingAs($admin)
            ->patch(route('admin.routes.reschedule', $route), ['route_date' => $newDate])
            ->assertRedirect(route('admin.routes.optimize', ['route_date' => $newDate]))
            ->assertSessionHas('success', 'Tanggal pengiriman berhasil diubah dan pelanggan telah diberi notifikasi.');

        $this->assertSame($newDate, $route->fresh()->route_date->toDateString());
        $notification = $delivery->order->user->notifications()->sole();
        $this->assertSame('delivery_date_changed', $notification->data['event']);
        $this->assertSame('Mohon maaf, jadwal pengiriman berubah', $notification->data['title']);
        $this->assertStringContainsString('Mohon maaf', $notification->data['message']);
        $this->assertStringContainsString('kendala operasional', $notification->data['message']);
        $this->assertStringContainsString('membatalkan pesanan', $notification->data['message']);
        $this->assertStringContainsString((string) $delivery->order_id, $notification->data['message']);
        $this->assertStringContainsString(today()->addDay()->locale('id')->translatedFormat('d F Y'), $notification->data['message']);
        $this->assertStringContainsString(today()->addDays(3)->locale('id')->translatedFormat('d F Y'), $notification->data['message']);
        $this->assertStringContainsString('berbeda dari tanggal Anda memesan', $notification->data['message']);
        $orderDate = $delivery->order->ordered_at
            ->timezone(config('app.display_timezone'))
            ->locale('id')
            ->translatedFormat('d F Y');
        $this->assertStringContainsString($orderDate, $notification->data['message']);

        $customer = $delivery->order->user;
        $this->actingAs($customer)
            ->get(route('user.notifications.index'))
            ->assertOk()
            ->assertSee('Mohon maaf, jadwal pengiriman berubah')
            ->assertSee($notification->data['message'])
            ->assertSee('aria-label="Ada 1 notifikasi baru"', false);

        $this->post(route('user.notifications.open', $notification->id))
            ->assertRedirect(route('user.orders.show', $delivery->order));

        $this->assertNotNull($customer->notifications()->findOrFail($notification->id)->read_at);

        $customer->notify(DeliveryUpdateNotification::statusChanged($delivery->order, 'in_transit'));
        $this->patch(route('user.notifications.read-all'))
            ->assertRedirect()
            ->assertSessionHas('success', 'Semua notifikasi telah ditandai dibaca.');
        $this->assertSame(0, $customer->fresh()->unreadNotifications()->count());
    }

    public function test_rescheduling_delivery_to_order_day_uses_standard_schedule_message(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = $this->createCourier();
        $delivery = $this->createDelivery(0.0, 0.0);
        $orderDate = $delivery->order->ordered_at->timezone(config('app.display_timezone'))->toDateString();
        $route = DeliveryRoute::create([
            'courier_id' => $courier->id,
            'route_date' => today()->addDay()->toDateString(),
            'status' => 'planned',
        ]);
        $route->stops()->create([
            'delivery_id' => $delivery->id,
            'visit_order' => 1,
        ]);
        $delivery->update(['courier_id' => $courier->id, 'status' => 'assigned']);

        $this->actingAs($admin)
            ->patch(route('admin.routes.reschedule', $route), ['route_date' => $orderDate])
            ->assertRedirect(route('admin.routes.optimize', ['route_date' => $orderDate]));

        $notification = $delivery->order->user->notifications()->sole();
        $this->assertSame('Mohon maaf, jadwal pengiriman berubah', $notification->data['title']);
        $this->assertStringContainsString('Mohon maaf', $notification->data['message']);
        $this->assertStringNotContainsString('berbeda dari tanggal Anda memesan', $notification->data['message']);
    }

    public function test_courier_with_route_on_selected_date_is_disabled_and_another_courier_remains_available(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $occupiedCourier = $this->createCourier();
        $availableCourier = $this->createCourier();
        DeliveryRoute::create([
            'courier_id' => $occupiedCourier->id,
            'route_date' => today()->addDay()->toDateString(),
            'status' => 'planned',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.routes.optimize', [
                'route_date' => today()->addDay()->toDateString(),
                'service_zone_id' => $this->serviceZoneId(),
            ]))
            ->assertOk()
            ->assertSee($occupiedCourier->name)
            ->assertSee('Rute sudah terisi')
            ->assertViewHas('occupiedCourierIds', [$occupiedCourier->id])
            ->assertViewHas('availableCourierCount', 1)
            ->assertViewHas('scheduledRoutes', fn ($routes) => $routes->first()->courier->is($occupiedCourier))
            ->assertSee('disabled', false);
    }

    public function test_route_preview_and_rescheduling_forms_are_not_nested(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = $this->createCourier();
        $delivery = $this->createDelivery(0.0, 0.0);
        $route = DeliveryRoute::create([
            'courier_id' => $courier->id,
            'route_date' => today()->addDay()->toDateString(),
            'status' => 'planned',
        ]);
        $route->stops()->create([
            'delivery_id' => $delivery->id,
            'visit_order' => 1,
        ]);
        $delivery->update(['courier_id' => $courier->id, 'status' => 'assigned']);

        $html = $this->actingAs($admin)
            ->get(route('admin.routes.optimize', [
                'service_zone_id' => $this->serviceZoneId(),
                'route_date' => $route->route_date->toDateString(),
            ]))
            ->assertOk()
            ->getContent();

        $previewFormStart = strpos($html, '<form id="route-preview-form"');
        $previewFormEnd = strpos($html, '</form>', $previewFormStart);
        $rescheduleFormStart = strpos(
            $html,
            '<form method="POST" action="'.route('admin.routes.reschedule', $route).'"',
        );

        $this->assertNotFalse($previewFormStart);
        $this->assertNotFalse($previewFormEnd);
        $this->assertNotFalse($rescheduleFormStart);
        $this->assertLessThan($rescheduleFormStart, $previewFormEnd);
        $this->assertStringContainsString('form="route-preview-form"', $html);
    }

    public function test_courier_with_completed_route_on_selected_date_can_be_assigned_again(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = $this->createCourier();
        DeliveryRoute::create([
            'courier_id' => $courier->id,
            'route_date' => today()->addDay()->toDateString(),
            'status' => 'completed',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.routes.optimize', [
                'route_date' => today()->addDay()->toDateString(),
                'service_zone_id' => $this->serviceZoneId(),
            ]))
            ->assertOk()
            ->assertViewHas('occupiedCourierIds', [])
            ->assertViewHas('availableCourierCount', 1)
            ->assertViewHas('activeScheduledRouteCount', 0)
            ->assertSee('Kurir dapat menerima rute berikutnya setelah seluruh pengantaran sebelumnya selesai.');
    }

    public function test_admin_cannot_assign_a_second_route_to_the_same_courier_on_the_same_date(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = $this->createCourier();
        DeliveryRoute::create([
            'courier_id' => $courier->id,
            'route_date' => today()->addDay()->toDateString(),
            'status' => 'planned',
        ]);
        $delivery = $this->createDelivery(0.0, 0.0);

        $this->actingAs($admin)
            ->post(route('admin.routes.store'), [
                'courier_id' => $courier->id,
                'route_date' => today()->addDay()->toDateString(),
                'service_zone_id' => $this->serviceZoneId(),
                'delivery_ids' => [$delivery->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('error', 'Kurir tersebut masih memiliki rute aktif pada tanggal yang dipilih.');

        $this->assertDatabaseCount('routes', 1);
        $this->assertSame('pending', $delivery->fresh()->status);
    }

    public function test_admin_can_assign_another_route_to_the_courier_after_the_previous_route_is_completed(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = $this->createCourier();
        DeliveryRoute::create([
            'courier_id' => $courier->id,
            'route_date' => today()->addDay()->toDateString(),
            'status' => 'completed',
        ]);
        $delivery = $this->createDelivery(0.0, 0.1);

        $this->actingAs($admin)
            ->post(route('admin.routes.store'), [
                'courier_id' => $courier->id,
                'route_date' => today()->addDay()->toDateString(),
                'service_zone_id' => $this->serviceZoneId(),
                'delivery_ids' => [$delivery->id],
            ])
            ->assertRedirect(route('admin.routes.optimize'))
            ->assertSessionHas('success', 'Rute pengantaran berhasil dibuat.');

        $this->assertDatabaseCount('routes', 2);
        $this->assertSame('assigned', $delivery->fresh()->status);
        $this->assertFalse($courier->fresh()->is_available);
    }

    public function test_route_assignment_blocks_total_load_over_courier_capacity(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = Courier::create([
            'name' => 'Kurir Motor',
            'phone' => '081234567890',
            'vehicle_type' => 'Gran Max',
            'vehicle_id' => $this->availableVehicleId('Gran Max'),
            'service_zone_id' => $this->serviceZoneId(),
            'is_available' => true,
        ]);
        $delivery = $this->createDelivery(0.0, 0.0);
        Order::query()->findOrFail($delivery->order_id)->items()->update(['quantity' => 151]);
        $deliveries = collect([$delivery]);

        $this->actingAs($admin)
            ->post(route('admin.routes.store'), [
                'courier_id' => $courier->id,
                'route_date' => today()->addDay()->toDateString(),
                'service_zone_id' => $this->serviceZoneId(),
                'delivery_ids' => $deliveries->pluck('id')->all(),
            ])
            ->assertRedirect()
            ->assertSessionHas('error', 'Total jumlah barang dalam rute melebihi kapasitas kendaraan kurir.');

        $this->assertDatabaseCount('routes', 0);
        $this->assertSame(1, Delivery::query()->whereIn('id', $deliveries->pluck('id'))->where('status', 'pending')->count());
    }

    public function test_route_assignment_uses_new_fleet_capacity_for_an_elf(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = Courier::create([
            'name' => 'Kurir Elf',
            'phone' => '081234567890',
            'vehicle_type' => 'Elf',
            'vehicle_id' => $this->availableVehicleId('Elf'),
            'service_zone_id' => $this->serviceZoneId(),
            'is_available' => true,
        ]);
        $deliveries = collect(range(1, 3))
            ->map(fn (): Delivery => $this->createDelivery(0.0, 0.0));

        $this->actingAs($admin)
            ->post(route('admin.routes.store'), [
                'courier_id' => $courier->id,
                'route_date' => today()->addDay()->toDateString(),
                'service_zone_id' => $this->serviceZoneId(),
                'delivery_ids' => $deliveries->pluck('id')->all(),
            ])
            ->assertRedirect(route('admin.routes.optimize'))
            ->assertSessionHas('success', 'Rute pengantaran berhasil dibuat.');

        $this->assertDatabaseCount('routes', 1);
        $this->assertSame(3, Delivery::query()->whereIn('id', $deliveries->pluck('id'))->where('status', 'assigned')->count());
    }

    public function test_assigned_deliveries_are_not_available_for_another_route(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = $this->createCourier();
        $delivery = $this->createDelivery(0.0, 0.0);
        $route = DeliveryRoute::create([
            'courier_id' => $courier->id,
            'route_date' => today()->addDay()->toDateString(),
            'status' => 'planned',
        ]);
        $route->stops()->create([
            'delivery_id' => $delivery->id,
            'visit_order' => 1,
        ]);
        $delivery->update(['courier_id' => $courier->id, 'status' => 'assigned']);

        $this->actingAs($admin)
            ->get(route('admin.routes.optimize'))
            ->assertOk()
            ->assertViewHas('deliveries', fn ($deliveries) => $deliveries->isEmpty());

        $this->get(route('admin.routes.optimize', [
            'service_zone_id' => $this->serviceZoneId(),
            'delivery_ids' => [$delivery->id],
        ]))
            ->assertSessionHasErrors('delivery_ids');
    }

    public function test_nearest_neighbor_and_two_opt_are_used_for_short_routes_and_compared_with_manual_order(): void
    {
        $this->osrmDistanceMatrix = [
            [0, 12, 4, 5, 2],
            [9, 0, 6, 5, 3],
            [29, 11, 0, 20, 22],
            [3, 5, 12, 0, 15],
            [1, 17, 16, 21, 0],
        ];

        $admin = User::factory()->create(['role' => 'admin']);
        $deliveries = collect(range(1, 4))
            ->map(fn (int $index): Delivery => $this->createDelivery(0.0, $index / 100));

        $this->actingAs($admin)
            ->get(route('admin.routes.optimize', [
                'service_zone_id' => $this->serviceZoneId(),
                'delivery_ids' => $deliveries->pluck('id')->all(),
            ]))
            ->assertOk()
            ->assertViewHas('manualDistanceMeters', 54)
            ->assertViewHas('comparisonDistanceMeters', 37)
            ->assertViewHas('routePlan', function ($routePlan) use ($deliveries): bool {
                return $routePlan->pluck('id')->all() === [
                    $deliveries[3]->id,
                    $deliveries[1]->id,
                    $deliveries[0]->id,
                    $deliveries[2]->id,
                ];
            });
    }

    public function test_larger_delivery_sets_return_a_complete_heuristic_route(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $deliveries = collect(range(1, 15))
            ->map(fn (int $index): Delivery => $this->createDelivery(0.0, $index / 100));

        $this->actingAs($admin)
            ->get(route('admin.routes.optimize', [
                'service_zone_id' => $this->serviceZoneId(),
                'delivery_ids' => $deliveries->pluck('id')->all(),
            ]))
            ->assertOk()
            ->assertViewHas('routePlan', function ($routePlan) use ($deliveries): bool {
                return $routePlan->count() === $deliveries->count()
                    && $routePlan->pluck('id')->unique()->count() === $deliveries->count()
                    && $routePlan->pluck('id')->diff($deliveries->pluck('id'))->isEmpty();
            })
            ->assertViewHas('routeGeometry', function (array $geometry): bool {
                return count($geometry) >= 2 && $geometry[0] === $geometry[count($geometry) - 1];
            });
    }

    public function test_preview_shows_an_error_when_osrm_cannot_find_a_route(): void
    {
        $this->osrmNoRoute = true;

        $admin = User::factory()->create(['role' => 'admin']);
        $courier = $this->createCourier();
        $delivery = $this->createDelivery(0.1, 0.1);

        $this->actingAs($admin)
            ->get(route('admin.routes.optimize', [
                'courier_id' => $courier->id,
                'service_zone_id' => $this->serviceZoneId(),
                'delivery_ids' => [$delivery->id],
            ]))
            ->assertOk()
            ->assertSee('OSRM tidak dapat menghitung matriks jarak jalan untuk titik yang dipilih.')
            ->assertDontSee('Tetapkan ke Kurir');
    }

    public function test_preview_rejects_deliveries_without_coordinates_or_that_are_not_active(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $courier = $this->createCourier();
        $delivery = $this->createDelivery(null, null);

        $this->actingAs($admin)
            ->get(route('admin.routes.optimize', [
                'courier_id' => $courier->id,
                'service_zone_id' => $this->serviceZoneId(),
                'delivery_ids' => [$delivery->id],
            ]))
            ->assertSessionHasErrors('delivery_ids');
    }

    public function test_customer_cannot_preview_or_create_routes(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->get(route('admin.routes.optimize'))
            ->assertForbidden();

        $this->post(route('admin.routes.store'), [])
            ->assertForbidden();
    }

    private function tableResponse(HttpRequest $request)
    {
        if ($this->osrmNoRoute) {
            return Http::response(['code' => 'NoTable']);
        }

        if ($this->osrmDistanceMatrix !== null) {
            return Http::response([
                'code' => 'Ok',
                'distances' => $this->osrmDistanceMatrix,
            ]);
        }

        $coordinates = $this->requestCoordinates($request, '/table/v1/driving/');
        $distanceMatrix = [];
        foreach ($coordinates as [$fromLongitude, $fromLatitude]) {
            $row = [];
            foreach ($coordinates as [$toLongitude, $toLatitude]) {
                $longitudeDelta = $toLongitude - $fromLongitude;
                $latitudeDelta = $toLatitude - $fromLatitude;
                $row[] = (int) round(sqrt($longitudeDelta ** 2 + $latitudeDelta ** 2) * 100000);
            }
            $distanceMatrix[] = $row;
        }

        return Http::response([
            'code' => 'Ok',
            'distances' => $distanceMatrix,
        ]);
    }

    private function routeResponse(HttpRequest $request)
    {
        $coordinates = $this->requestCoordinates($request, '/route/v1/driving/');
        $legCount = count($coordinates) - 1;
        $legs = array_fill(0, $legCount, ['distance' => 1000, 'duration' => 120]);

        return Http::response([
            'code' => 'Ok',
            'routes' => [[
                'distance' => 1000 * $legCount,
                'duration' => 120 * $legCount,
                'legs' => $legs,
                'geometry' => ['type' => 'LineString', 'coordinates' => $coordinates],
            ]],
        ]);
    }

    /**
     * @return array<int, array{0: float, 1: float}>
     */
    private function requestCoordinates(HttpRequest $request, string $pathPrefix): array
    {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $coordinatePath = substr($path, strlen($pathPrefix));

        return array_map(function (string $coordinate): array {
            [$longitude, $latitude] = array_map('floatval', explode(',', $coordinate));

            return [$longitude, $latitude];
        }, explode(';', $coordinatePath));
    }

    private function createCourier(): Courier
    {
        return Courier::create([
            'name' => 'Siti Kurir',
            'phone' => '081234567890',
            'vehicle_type' => 'Elf',
            'vehicle_id' => $this->availableVehicleId('Elf'),
            'service_zone_id' => $this->serviceZoneId(),
            'is_available' => true,
        ]);
    }

    private function createCourierInZone(int $serviceZoneId): Courier
    {
        return Courier::create([
            'name' => 'Kurir Wilayah '.$serviceZoneId,
            'phone' => '081234567891',
            'vehicle_type' => 'Elf',
            'vehicle_id' => $this->availableVehicleId('Elf'),
            'service_zone_id' => $serviceZoneId,
            'is_available' => true,
        ]);
    }

    private function createDelivery(
        ?float $latitude,
        ?float $longitude,
        ?int $serviceZoneId = null,
        int $quantity = 1,
        string $unit = 'pcs',
    ): Delivery
    {
        $customer = User::factory()->create();
        $address = Address::create([
            'user_id' => $customer->id,
            'label' => 'Rumah',
            'full_address' => 'Alamat '.$customer->id,
            'service_zone_id' => $serviceZoneId ?? $this->serviceZoneId(),
            'latitude' => $latitude,
            'longitude' => $longitude,
        ]);
        $category = Category::firstOrCreate(['slug' => 'route-test'], ['name' => 'Route Test']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Produk Rute '.$customer->id,
            'slug' => 'produk-rute-'.$customer->id,
            'price' => 20000,
            'stock' => 20,
            'unit' => $unit,
            'is_active' => true,
        ]);
        $order = Order::create([
            'user_id' => $customer->id,
            'address_id' => $address->id,
            'status' => 'confirmed',
            'total_price' => 20000,
            'ordered_at' => now(),
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'quantity' => $quantity,
            'price_snapshot' => 20000,
        ]);

        return Delivery::create([
            'order_id' => $order->id,
            'status' => 'pending',
        ]);
    }

    private function serviceZoneId(): int
    {
        return (int) ServiceZone::query()->where('code', 'WIL-1')->value('id');
    }

    private function otherServiceZoneId(): int
    {
        return (int) ServiceZone::query()->where('code', 'WIL-2')->value('id');
    }

    private function availableVehicleId(string $vehicleType): int
    {
        return (int) Vehicle::query()->where('vehicle_type', $vehicleType)->whereDoesntHave('courier')->orderBy('code')->value('id');
    }
}
