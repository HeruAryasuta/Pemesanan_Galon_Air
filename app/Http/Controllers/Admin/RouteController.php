<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Courier;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Route as DeliveryRoute;
use App\Models\ServiceZone;
use App\Models\Vehicle;
use App\Notifications\DeliveryUpdateNotification;
use App\Services\Routing\OsrmTspService;
use App\Services\Routing\RouteOptimizationException;
use App\Support\CourierCapacity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class RouteController extends Controller
{
    public function optimize(Request $request, OsrmTspService $osrmTspService): View
    {
        $today = now(config('app.display_timezone'))->toDateString();
        $validated = $request->validate([
            'courier_id' => ['nullable', 'integer', 'exists:couriers,id'],
            'route_date' => ['nullable', 'date', 'after_or_equal:'.$today],
            'service_zone_id' => ['nullable', 'integer', Rule::exists('service_zones', 'id')->where('is_active', true)],
            'route_mode' => ['nullable', 'in:optimized,manual'],
            'append_route_id' => ['nullable', 'integer', 'exists:routes,id'],
            'delivery_ids' => ['sometimes', 'array'],
            'delivery_ids.*' => ['integer', 'distinct', 'exists:deliveries,id'],
        ]);
        $routeMode = $validated['route_mode'] ?? 'optimized';
        $selectedZoneId = isset($validated['service_zone_id']) ? (int) $validated['service_zone_id'] : null;
        $appendRoute = isset($validated['append_route_id'])
            ? DeliveryRoute::query()
                ->with([
                    'courier',
                    'serviceZone',
                    'stops.delivery.order.address',
                    'stops.delivery.order.user',
                    'stops.delivery.order.items.product.category',
                    'stops.delivery.items.orderItem.product.category',
                ])
                ->findOrFail($validated['append_route_id'])
            : null;
        $routeDate = $validated['route_date']
            ?? $appendRoute?->route_date->toDateString()
            ?? now(config('app.display_timezone'))->toDateString();

        if ($appendRoute) {
            if ($appendRoute->status !== 'planned') {
                throw ValidationException::withMessages([
                    'append_route_id' => 'Pesanan hanya dapat ditambahkan sebelum kurir memulai rute.',
                ]);
            }

            if ($appendRoute->route_date->toDateString() !== $routeDate) {
                throw ValidationException::withMessages([
                    'route_date' => 'Tanggal harus sama dengan rute yang akan diperbarui.',
                ]);
            }

            $existingRouteDeliveries = $appendRoute->stops->pluck('delivery')->filter()->values();
            $routeZoneIds = $existingRouteDeliveries
                ->map(fn (Delivery $delivery): ?int => $delivery->order->delivery_service_zone_id)
                ->filter()
                ->unique()
                ->values();

            if ($existingRouteDeliveries->isEmpty() || $routeZoneIds->count() !== 1) {
                throw ValidationException::withMessages([
                    'append_route_id' => 'Wilayah rute tidak dapat dipastikan. Periksa kembali rute sebelum menambah pesanan.',
                ]);
            }

            $appendRouteZoneId = (int) ($appendRoute->service_zone_id ?? $routeZoneIds->first());
            if ((int) $routeZoneIds->first() !== $appendRouteZoneId) {
                throw ValidationException::withMessages([
                    'append_route_id' => 'Wilayah yang tersimpan pada rute tidak sesuai dengan pesanan di dalamnya.',
                ]);
            }
            if ($selectedZoneId !== null && $selectedZoneId !== $appendRouteZoneId) {
                throw ValidationException::withMessages([
                    'service_zone_id' => 'Wilayah harus sama dengan wilayah rute yang dipilih.',
                ]);
            }

            $selectedZoneId = $appendRouteZoneId;
        } else {
            $existingRouteDeliveries = collect();
        }

        $occupiedCourierIds = DeliveryRoute::query()
            ->whereDate('route_date', $routeDate)
            ->where('status', '!=', 'completed')
            ->pluck('courier_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $couriers = Courier::query()
            ->with(['serviceZone', 'vehicle'])
            ->whereHas('serviceZone', fn ($query) => $query->where('is_active', true))
            ->when(! $selectedZoneId, fn ($query) => $query->whereRaw('1 = 0'))
            ->orderByRaw('CASE WHEN service_zone_id = ? THEN 0 ELSE 1 END', [$selectedZoneId ?? 0])
            ->orderBy('name')
            ->get();
        $sameZoneCouriers = $couriers->where('service_zone_id', $selectedZoneId)->values();
        $crossZoneCouriers = $couriers->reject(fn (Courier $courier): bool => (int) $courier->service_zone_id === (int) $selectedZoneId)->values();
        $serviceZones = ServiceZone::query()->where('is_active', true)->orderBy('id')->get();
        $serviceZoneDeliveryCounts = $serviceZones->mapWithKeys(fn (ServiceZone $serviceZone): array => [
            $serviceZone->id => $this->eligibleDeliveriesQuery($serviceZone->id)->count(),
        ]);
        $scheduledRoutes = DeliveryRoute::query()
            ->with(['courier', 'serviceZone', 'stops.delivery.order.address'])
            ->withCount('stops')
            ->whereDate('route_date', $routeDate)
            ->orderBy('id')
            ->get();
        $routeCapacity = app(CourierCapacity::class);
        $scheduledRouteCapacityStates = $scheduledRoutes->mapWithKeys(function (DeliveryRoute $route) use ($routeCapacity): array {
            $routeLoad = (float) $route->stops->sum(
                fn ($stop): float => $stop->delivery ? $routeCapacity->deliveryLoad($stop->delivery) : 0,
            );
            $routeCapacityValue = $routeCapacity->capacityFor($route->courier);
            $status = $routeCapacity->capacityStatus($routeLoad, (float) $routeCapacityValue);

            return [$route->id => [
                'load' => $routeLoad,
                'capacity' => $routeCapacityValue,
                'available' => max(0, $routeCapacityValue - $routeLoad),
                'is_full' => $routeCapacityValue <= 0 || $routeLoad >= $routeCapacityValue,
                ...$status,
            ]];
        });
        $activeScheduledRouteCount = $scheduledRoutes->where('status', '!=', 'completed')->count();
        $deliveries = $this->eligibleDeliveries($selectedZoneId);
        $selectedIds = array_map('intval', $validated['delivery_ids'] ?? []);
        $selectedDeliveries = $deliveries->whereIn('id', $selectedIds)->values();
        $capacity = app(CourierCapacity::class);
        $selectedAdditionalLoad = (float) $selectedDeliveries->sum(fn (Delivery $delivery): float => $capacity->deliveryLoad($delivery));
        $existingRouteLoad = (float) $existingRouteDeliveries->sum(fn (Delivery $delivery): float => $capacity->deliveryLoad($delivery));
        $selectedLoad = $existingRouteLoad + $selectedAdditionalLoad;
        $courierCapacities = $couriers->mapWithKeys(fn (Courier $courier): array => [
            $courier->id => $capacity->capacityFor($courier),
        ]);
        $courierLoads = $capacity->activeLoads($couriers);
        $courierCanTakeRoute = fn (Courier $courier): bool => $courier->is_available
            && ! in_array($courier->id, $occupiedCourierIds, true)
            && $capacity->fits($courier, $selectedLoad, $courierLoads[$courier->id] ?? 0);
        $sameZoneAvailableCourierCount = $appendRoute
            ? 0
            : $sameZoneCouriers->filter($courierCanTakeRoute)->count();
        $crossZoneAvailableCourierCount = $appendRoute
            ? 0
            : $crossZoneCouriers->filter($courierCanTakeRoute)->count();
        $availableCourierCount = $appendRoute
            ? (int) $capacity->fits(
                $appendRoute->courier,
                $selectedAdditionalLoad,
                $courierLoads[$appendRoute->courier_id] ?? 0,
            )
            : $sameZoneAvailableCourierCount + $crossZoneAvailableCourierCount;
        $selectedCourier = $appendRoute
            ? $appendRoute->courier
            : $couriers->firstWhere('id', (int) ($validated['courier_id'] ?? 0));
        $selectedCourierEligible = $appendRoute
            ? $selectedCourier !== null && $capacity->fits(
                $selectedCourier,
                $selectedAdditionalLoad,
                $courierLoads[$selectedCourier->id] ?? 0,
            )
            : $selectedCourier !== null
                && $selectedCourier->is_available
                && ! in_array($selectedCourier->id, $occupiedCourierIds, true)
                && $capacity->fits($selectedCourier, $selectedLoad, $courierLoads[$selectedCourier->id] ?? 0);
        $selectedCapacity = $selectedCourier
            ? $capacity->capacityFor($selectedCourier)
            : $capacity->maximumCheckoutCapacity();
        $selectedCapacityStatus = $capacity->capacityStatus(
            (float) $selectedLoad,
            (float) ($selectedCapacity ?? 0),
        );
        $selectedCourierIsCrossZone = $selectedCourier !== null
            && $selectedZoneId !== null
            && (int) $selectedCourier->service_zone_id !== $selectedZoneId;
        $minimumActiveVehicleCapacity = Vehicle::query()->where('is_active', true)->min('capacity');
        $splitCandidates = $selectedDeliveries->pluck('order')
            ->unique('id')
            ->filter(fn (Order $order): bool => $order->split_at === null
                && $minimumActiveVehicleCapacity !== null
                && $capacity->orderLoad($order) > (int) $minimumActiveVehicleCapacity)
            ->values();

        if ($selectedZoneId !== null && count($selectedIds) !== $selectedDeliveries->count()) {
            throw ValidationException::withMessages([
                'delivery_ids' => 'Satu atau lebih pengantaran tidak lagi tersedia untuk dirutekan atau belum memiliki koordinat.',
            ]);
        }

        $routePlan = collect();
        $routeGeometry = [];
        $totalDistanceMeters = 0;
        $totalDurationSeconds = 0;
        $manualDistanceMeters = null;
        $comparisonDistanceMeters = null;
        $returnDistanceMeters = 0;
        $returnDurationSeconds = 0;
        $routingError = null;

        $deliveriesForPreview = $appendRoute
            ? $existingRouteDeliveries->concat($selectedDeliveries)->values()
            : $selectedDeliveries;

        if ($deliveriesForPreview->isNotEmpty()) {
            try {
                $plannedRoute = $routeMode === 'manual'
                    ? $osrmTspService->routeInOrder($deliveriesForPreview)
                    : $osrmTspService->optimize($deliveriesForPreview);
                $routePlan = $plannedRoute['deliveries'];
                $routeGeometry = $plannedRoute['geometry'];
                $totalDistanceMeters = $plannedRoute['distance_meters'];
                $totalDurationSeconds = $plannedRoute['duration_seconds'];
                $manualDistanceMeters = $plannedRoute['manual_distance_meters'];
                $comparisonDistanceMeters = $plannedRoute['optimized_distance_meters'];
                $returnSegment = collect($plannedRoute['segments'])->last();
                $returnDistanceMeters = $returnSegment['distance_meters'];
                $returnDurationSeconds = $returnSegment['duration_seconds'];

                foreach ($routePlan as $index => $delivery) {
                    $delivery->setAttribute('segment_distance_meters', $plannedRoute['segments'][$index]['distance_meters']);
                    $delivery->setAttribute('segment_duration_seconds', $plannedRoute['segments'][$index]['duration_seconds']);
                }
            } catch (RouteOptimizationException $exception) {
                $routingError = $exception->getMessage();
            }
        }

        $routeMapPoints = [[
            'label' => 'D',
            'latitude' => (float) config('routing.depot.latitude'),
            'longitude' => (float) config('routing.depot.longitude'),
        ]];
        foreach ($routePlan as $index => $delivery) {
            $routeMapPoints[] = [
                'label' => (string) ($index + 1),
                'latitude' => (float) $delivery->order->delivery_latitude,
                'longitude' => (float) $delivery->order->delivery_longitude,
            ];
        }

        $missingCoordinatesCount = Delivery::query()
            ->whereIn('status', ['pending', 'assigned'])
            ->whereHas('order', fn ($query) => $query
                ->whereNotIn('status', ['cancelled', 'delivered'])
                ->where(fn ($orders) => $orders->where('payment_method', '!=', 'bank_transfer')->orWhere('payment_status', 'paid')))
            ->whereDoesntHave('order', function ($query): void {
                $query->where(fn ($orders) => $orders
                    ->whereNotNull('order_latitude')
                    ->whereNotNull('order_longitude'))
                    ->orWhereHas('address', fn ($addresses) => $addresses
                        ->whereNotNull('latitude')
                        ->whereNotNull('longitude'));
            })
            ->count();
        $missingServiceZoneCount = Delivery::query()
            ->whereIn('status', ['pending', 'assigned'])
            ->whereHas('order', fn ($query) => $query
                ->whereNotIn('status', ['cancelled', 'delivered'])
                ->where(fn ($orders) => $orders->where('payment_method', '!=', 'bank_transfer')->orWhere('payment_status', 'paid')))
            ->whereHas('order', function ($query): void {
                $query->whereNull('order_service_zone_id')
                    ->whereDoesntHave('address', fn ($addresses) => $addresses->whereNotNull('service_zone_id'));
            })
            ->count();

        return view('admin.routes.optimize', [
            'couriers' => $couriers,
            'sameZoneCouriers' => $sameZoneCouriers,
            'crossZoneCouriers' => $crossZoneCouriers,
            'serviceZones' => $serviceZones,
            'serviceZoneDeliveryCounts' => $serviceZoneDeliveryCounts,
            'selectedZoneId' => $selectedZoneId,
            'courierCapacities' => $courierCapacities,
            'courierLoads' => $courierLoads,
            'selectedCourierEligible' => $selectedCourierEligible,
            'selectedCapacityStatus' => $selectedCapacityStatus,
            'selectedCourier' => $selectedCourier,
            'selectedLoad' => $selectedLoad,
            'selectedAdditionalLoad' => $selectedAdditionalLoad,
            'occupiedCourierIds' => $occupiedCourierIds,
            'scheduledRoutes' => $scheduledRoutes,
            'scheduledRouteCapacityStates' => $scheduledRouteCapacityStates,
            'activeScheduledRouteCount' => $activeScheduledRouteCount,
            'availableCourierCount' => $availableCourierCount,
            'sameZoneAvailableCourierCount' => $sameZoneAvailableCourierCount,
            'crossZoneAvailableCourierCount' => $crossZoneAvailableCourierCount,
            'selectedCourierIsCrossZone' => $selectedCourierIsCrossZone,
            'splitCandidates' => $splitCandidates,
            'deliveries' => $deliveries,
            'routePlan' => $routePlan,
            'routeMapPoints' => $routeMapPoints,
            'routeGeometry' => $routeGeometry,
            'routingError' => $routingError,
            'selectedIds' => $selectedIds,
            'selectedDeliveries' => $selectedDeliveries,
            'selectedCourierId' => $appendRoute?->courier_id ?? $validated['courier_id'] ?? null,
            'appendRoute' => $appendRoute,
            'routeDate' => $routeDate,
            'routeMode' => $routeMode,
            'missingCoordinatesCount' => $missingCoordinatesCount,
            'missingServiceZoneCount' => $missingServiceZoneCount,
            'totalDistanceMeters' => $totalDistanceMeters,
            'totalDurationSeconds' => $totalDurationSeconds,
            'manualDistanceMeters' => $manualDistanceMeters,
            'comparisonDistanceMeters' => $comparisonDistanceMeters,
            'returnDistanceMeters' => $returnDistanceMeters,
            'returnDurationSeconds' => $returnDurationSeconds,
        ]);
    }

    public function store(Request $request, OsrmTspService $osrmTspService): RedirectResponse
    {
        $today = now(config('app.display_timezone'))->toDateString();
        $validated = $request->validate([
            'courier_id' => ['required', 'integer', 'exists:couriers,id'],
            'route_date' => ['required', 'date', 'after_or_equal:'.$today],
            'service_zone_id' => ['required', 'integer', Rule::exists('service_zones', 'id')->where('is_active', true)],
            'route_mode' => ['nullable', 'in:optimized,manual'],
            'cross_zone_confirmed' => ['sometimes', 'accepted'],
            'delivery_ids' => ['required', 'array', 'min:1'],
            'delivery_ids.*' => ['integer', 'distinct', 'exists:deliveries,id'],
        ]);

        try {
            $eligibleDeliveries = $this->eligibleDeliveries((int) $validated['service_zone_id'])
                ->whereIn('id', $validated['delivery_ids'])
                ->values();

            if ($eligibleDeliveries->count() !== count($validated['delivery_ids'])) {
                throw new RuntimeException('Sebagian pengantaran tidak dapat dimasukkan ke rute.');
            }

            $routeMode = $validated['route_mode'] ?? 'optimized';
            $plannedRoute = $routeMode === 'manual'
                ? $osrmTspService->routeInOrder($eligibleDeliveries)
                : $osrmTspService->optimize($eligibleDeliveries);

            DB::transaction(function () use ($validated, $plannedRoute): void {
                $courier = Courier::query()->whereKey($validated['courier_id'])->lockForUpdate()->firstOrFail();

                if (DeliveryRoute::query()
                    ->where('courier_id', $courier->id)
                    ->whereDate('route_date', $validated['route_date'])
                    ->where('status', '!=', 'completed')
                    ->exists()) {
                    throw new RuntimeException('Kurir tersebut masih memiliki rute aktif pada tanggal yang dipilih.');
                }

                if (! $courier->is_available) {
                    throw new RuntimeException('Kurir yang dipilih sedang tidak tersedia.');
                }

                $deliveries = Delivery::query()
                    ->with(['order.address', 'order.items', 'items.orderItem'])
                    ->whereIn('id', $validated['delivery_ids'])
                    ->where('status', 'pending')
                    ->whereHas('order', function ($query): void {
                        $query->whereNotIn('status', ['cancelled', 'delivered'])
                            ->where(fn ($orders) => $orders->where('payment_method', '!=', 'bank_transfer')->orWhere('payment_status', 'paid'));
                    })
                    ->whereHas('order.address', function ($query): void {
                        $query->whereNotNull('latitude')->whereNotNull('longitude');
                    })
                    ->whereHas('order.address', fn ($query) => $query->where('service_zone_id', $validated['service_zone_id']))
                    ->lockForUpdate()
                    ->get();

                if ($deliveries->count() !== count($validated['delivery_ids'])) {
                    throw new RuntimeException('Sebagian pengantaran tidak dapat dimasukkan ke rute.');
                }

                $courierZoneIsActive = ServiceZone::query()
                    ->whereKey($courier->service_zone_id)
                    ->where('is_active', true)
                    ->exists();
                if (! $courierZoneIsActive) {
                    throw new RuntimeException('Wilayah tugas kurir tidak aktif sehingga tidak dapat digunakan untuk bantuan lintas wilayah.');
                }

                $isCrossZone = (int) $courier->service_zone_id !== (int) $validated['service_zone_id'];
                if ($isCrossZone && ! ($validated['cross_zone_confirmed'] ?? false)) {
                    throw new RuntimeException('Konfirmasi bantuan lintas wilayah sebelum menetapkan rute.');
                }

                $capacity = app(CourierCapacity::class);
                $routeLoad = (float) $deliveries->sum(fn (Delivery $delivery): float => $capacity->deliveryLoad($delivery));
                if (! $capacity->fits($courier, $routeLoad, $capacity->activeLoad($courier))) {
                    throw new RuntimeException('Total jumlah barang dalam rute melebihi kapasitas kendaraan kurir.');
                }

                $deliveriesById = $deliveries->keyBy('id');
                foreach ($deliveries as $delivery) {
                    $plannedDelivery = $plannedRoute['deliveries']->firstWhere('id', $delivery->id);
                    if ($plannedDelivery === null
                        || (float) $plannedDelivery->order->delivery_latitude !== (float) $delivery->order->delivery_latitude
                        || (float) $plannedDelivery->order->delivery_longitude !== (float) $delivery->order->delivery_longitude) {
                        throw new RuntimeException('Koordinat pengantaran berubah saat rute sedang dibuat. Silakan optimalkan kembali.');
                    }
                }

                $orderedDeliveries = $plannedRoute['deliveries']
                    ->map(fn (Delivery $delivery): ?Delivery => $deliveriesById->get($delivery->id));

                if ($orderedDeliveries->contains(null)) {
                    throw new RuntimeException('Daftar pengantaran berubah saat rute sedang dibuat. Silakan optimalkan kembali.');
                }

                $route = DeliveryRoute::query()->create([
                    'courier_id' => $courier->id,
                    'service_zone_id' => $validated['service_zone_id'],
                    'route_date' => $validated['route_date'],
                    'status' => 'planned',
                    'is_cross_zone' => $isCrossZone,
                    'total_distance_meters' => $plannedRoute['distance_meters'],
                    'total_duration_seconds' => $plannedRoute['duration_seconds'],
                    'route_geometry' => $plannedRoute['geometry'],
                ]);

                foreach ($orderedDeliveries as $index => $delivery) {
                    $route->stops()->create([
                        'delivery_id' => $delivery->id,
                        'visit_order' => $index + 1,
                        'distance_from_previous_meters' => $plannedRoute['segments'][$index]['distance_meters'],
                    ]);

                    $delivery->update([
                        'courier_id' => $courier->id,
                        'status' => 'assigned',
                    ]);
                }

                $orderedDeliveries
                    ->pluck('order')
                    ->unique('id')
                    ->each(fn ($order) => $order->user->notify(
                        DeliveryUpdateNotification::scheduled($order, $route->route_date->toDateString()),
                    ));
                $courier->update(['is_available' => false]);
            });
        } catch (RuntimeException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return back()->withInput()->with('error', 'Gagal membuat rute pengantaran.');
        }

        return redirect()->route('admin.routes.optimize')
            ->with('success', 'Rute pengantaran berhasil dibuat.');
    }

    public function appendDeliveries(Request $request, DeliveryRoute $route, OsrmTspService $osrmTspService): RedirectResponse
    {
        $validated = $request->validate([
            'service_zone_id' => ['required', 'integer', Rule::exists('service_zones', 'id')->where('is_active', true)],
            'route_mode' => ['nullable', 'in:optimized,manual'],
            'cross_zone_confirmed' => ['sometimes', 'accepted'],
            'delivery_ids' => ['required', 'array', 'min:1'],
            'delivery_ids.*' => ['integer', 'distinct', 'exists:deliveries,id'],
        ]);

        try {
            $route->load([
                'courier.vehicle',
                'stops.delivery.order.address',
                'stops.delivery.order.user',
                'stops.delivery.order.items.product.category',
                'stops.delivery.items.orderItem.product.category',
            ]);

            if ($route->status !== 'planned') {
                throw new RuntimeException('Pesanan hanya dapat ditambahkan sebelum kurir memulai rute.');
            }

            $existingDeliveries = $route->stops->pluck('delivery')->filter()->values();
            $routeZoneIds = $existingDeliveries
                ->map(fn (Delivery $delivery): ?int => $delivery->order->delivery_service_zone_id)
                ->filter()
                ->unique()
                ->values();

            if ($existingDeliveries->isEmpty() || $routeZoneIds->count() !== 1) {
                throw new RuntimeException('Wilayah rute tidak dapat dipastikan. Periksa kembali rute sebelum menambah pesanan.');
            }

            $serviceZoneId = (int) ($route->service_zone_id ?? $routeZoneIds->first());
            if ((int) $routeZoneIds->first() !== $serviceZoneId) {
                throw new RuntimeException('Wilayah yang tersimpan pada rute tidak sesuai dengan pesanan di dalamnya.');
            }
            if ($serviceZoneId !== (int) $validated['service_zone_id']) {
                throw new RuntimeException('Wilayah pesanan harus sama dengan wilayah rute kurir.');
            }

            foreach ($existingDeliveries as $delivery) {
                if ($delivery->status !== 'assigned' || (int) $delivery->courier_id !== (int) $route->courier_id) {
                    throw new RuntimeException('Rute sudah berubah dan tidak dapat diperbarui. Muat ulang halaman.');
                }
            }

            $newDeliveries = $this->eligibleDeliveries($serviceZoneId)
                ->whereIn('id', $validated['delivery_ids'])
                ->values();

            if ($newDeliveries->count() !== count($validated['delivery_ids'])) {
                throw new RuntimeException('Sebagian pesanan baru tidak lagi tersedia untuk ditambahkan ke rute.');
            }

            $courier = $route->courier;
            $isCrossZone = (int) $courier->service_zone_id !== $serviceZoneId;
            if ($isCrossZone && ! ($validated['cross_zone_confirmed'] ?? false)) {
                throw new RuntimeException('Konfirmasi bantuan lintas wilayah sebelum memperbarui rute.');
            }
            $capacity = app(CourierCapacity::class);
            $additionalLoad = (float) $newDeliveries->sum(fn (Delivery $delivery): float => $capacity->deliveryLoad($delivery));
            if (! $capacity->fits($courier, $additionalLoad, $capacity->activeLoad($courier))) {
                throw new RuntimeException('Total jumlah barang dalam rute melebihi kapasitas kendaraan kurir.');
            }

            $deliveriesForRoute = $existingDeliveries->concat($newDeliveries)->values();
            $routeMode = $validated['route_mode'] ?? 'optimized';
            $plannedRoute = $routeMode === 'manual'
                ? $osrmTspService->routeInOrder($deliveriesForRoute)
                : $osrmTspService->optimize($deliveriesForRoute);
            $plannedDeliveriesById = $plannedRoute['deliveries']->keyBy('id');
            $expectedCoordinates = $deliveriesForRoute->mapWithKeys(fn (Delivery $delivery): array => [
                $delivery->id => [
                    'latitude' => (float) $delivery->order->delivery_latitude,
                    'longitude' => (float) $delivery->order->delivery_longitude,
                ],
            ]);

            DB::transaction(function () use (
                $route,
                $validated,
                $serviceZoneId,
                $existingDeliveries,
                $newDeliveries,
                $plannedRoute,
                $plannedDeliveriesById,
                $expectedCoordinates,
                $capacity,
                $isCrossZone,
            ): void {
                $lockedRoute = DeliveryRoute::query()
                    ->whereKey($route->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedRoute->status !== 'planned') {
                    throw new RuntimeException('Kurir sudah memulai rute; pesanan tidak dapat ditambahkan.');
                }

                $lockedStops = $lockedRoute->stops()
                    ->with([
                        'delivery.order.address',
                        'delivery.order.user',
                        'delivery.order.items.product.category',
                        'delivery.items.orderItem.product.category',
                    ])
                    ->lockForUpdate()
                    ->get();
                $lockedExistingDeliveries = $lockedStops->pluck('delivery')->filter()->values();
                $expectedExistingIds = $existingDeliveries->pluck('id')->sort()->values()->all();
                $lockedExistingIds = $lockedExistingDeliveries->pluck('id')->sort()->values()->all();

                if ($lockedExistingIds !== $expectedExistingIds) {
                    throw new RuntimeException('Daftar rute berubah saat diperbarui. Muat ulang halaman dan coba lagi.');
                }
                if ($lockedRoute->service_zone_id !== null && (int) $lockedRoute->service_zone_id !== $serviceZoneId) {
                    throw new RuntimeException('Wilayah rute berubah saat diperbarui. Muat ulang halaman dan coba lagi.');
                }

                $courier = Courier::query()->whereKey($lockedRoute->courier_id)->lockForUpdate()->firstOrFail();
                if (! ServiceZone::query()->whereKey($courier->service_zone_id)->where('is_active', true)->exists()) {
                    throw new RuntimeException('Wilayah tugas kurir tidak aktif sehingga tidak dapat digunakan untuk bantuan lintas wilayah.');
                }
                $lockedIsCrossZone = (int) $courier->service_zone_id !== $serviceZoneId;
                if ($lockedIsCrossZone !== $isCrossZone) {
                    throw new RuntimeException('Wilayah tugas kurir berubah saat rute diperbarui. Muat ulang halaman dan coba lagi.');
                }
                if ($lockedIsCrossZone && ! ($validated['cross_zone_confirmed'] ?? false)) {
                    throw new RuntimeException('Konfirmasi bantuan lintas wilayah sebelum memperbarui rute.');
                }
                foreach ($lockedExistingDeliveries as $delivery) {
                    if ($delivery->status !== 'assigned' || (int) $delivery->courier_id !== (int) $courier->id) {
                        throw new RuntimeException('Kurir sudah memulai rute; pesanan tidak dapat ditambahkan.');
                    }
                }

                $lockedNewDeliveries = $this->eligibleDeliveriesQuery($serviceZoneId)
                    ->whereIn('deliveries.id', $validated['delivery_ids'])
                    ->with([
                        'order.address',
                        'order.user',
                        'order.items.product.category',
                        'items.orderItem.product.category',
                    ])
                    ->lockForUpdate()
                    ->get();

                if ($lockedNewDeliveries->count() !== count($validated['delivery_ids'])) {
                    throw new RuntimeException('Sebagian pesanan baru sudah tidak tersedia. Muat ulang halaman.');
                }

                $lockedNewDeliveries->each(function (Delivery $delivery) use ($courier, $serviceZoneId): void {
                    if ($delivery->routeStop()->exists()
                        || $delivery->courier_id !== null
                        || $delivery->order->delivery_service_zone_id !== $serviceZoneId) {
                        throw new RuntimeException('Pesanan baru tidak lagi sesuai dengan rute atau wilayah kurir.');
                    }
                });

                $currentLoad = $capacity->activeLoad($courier);
                $additionalLoad = (float) $lockedNewDeliveries->sum(
                    fn (Delivery $delivery): float => $capacity->deliveryLoad($delivery),
                );
                if (! $capacity->fits($courier, $additionalLoad, $currentLoad)) {
                    throw new RuntimeException('Total jumlah barang dalam rute melebihi kapasitas kendaraan kurir.');
                }

                $deliveriesById = $lockedExistingDeliveries
                    ->concat($lockedNewDeliveries)
                    ->keyBy('id');

                foreach ($deliveriesById as $deliveryId => $delivery) {
                    $plannedDelivery = $plannedDeliveriesById->get($deliveryId);
                    $coordinates = $expectedCoordinates->get($deliveryId);

                    if ($plannedDelivery === null || $coordinates === null
                        || (float) $plannedDelivery->order->delivery_latitude !== $coordinates['latitude']
                        || (float) $plannedDelivery->order->delivery_longitude !== $coordinates['longitude']
                        || (float) $delivery->order->delivery_latitude !== $coordinates['latitude']
                        || (float) $delivery->order->delivery_longitude !== $coordinates['longitude']) {
                        throw new RuntimeException('Koordinat atau daftar pesanan berubah saat rute sedang dihitung. Silakan optimalkan kembali.');
                    }
                }

                $lockedRoute->stops()->delete();
                foreach ($plannedRoute['deliveries'] as $index => $plannedDelivery) {
                    $delivery = $deliveriesById->get($plannedDelivery->id);
                    if ($delivery === null) {
                        throw new RuntimeException('Daftar pesanan berubah saat rute sedang diperbarui.');
                    }

                    $lockedRoute->stops()->create([
                        'delivery_id' => $delivery->id,
                        'visit_order' => $index + 1,
                        'distance_from_previous_meters' => $plannedRoute['segments'][$index]['distance_meters'],
                    ]);
                    $delivery->update([
                        'courier_id' => $courier->id,
                        'status' => 'assigned',
                    ]);
                }

                $lockedRoute->update([
                    'service_zone_id' => $serviceZoneId,
                    'is_cross_zone' => $lockedIsCrossZone,
                    'total_distance_meters' => $plannedRoute['distance_meters'],
                    'total_duration_seconds' => $plannedRoute['duration_seconds'],
                    'route_geometry' => $plannedRoute['geometry'],
                ]);
                $existingOrderIds = $lockedExistingDeliveries->pluck('order_id')->map(fn ($id): int => (int) $id);
                $newOrderIds = $lockedNewDeliveries->pluck('order_id')
                    ->map(fn ($id): int => (int) $id)
                    ->diff($existingOrderIds);

                $deliveriesById->pluck('order')->unique('id')->each(function ($order) use ($existingOrderIds, $newOrderIds, $lockedRoute): void {
                    $notification = $newOrderIds->contains((int) $order->id)
                        ? DeliveryUpdateNotification::scheduled($order, $lockedRoute->route_date->toDateString())
                        : DeliveryUpdateNotification::routeUpdated($order, $lockedRoute->route_date->toDateString());
                    $order->user->notify($notification);
                });
            });
        } catch (RuntimeException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return back()->withInput()->with('error', 'Gagal menambahkan pesanan ke rute kurir.');
        }

        return redirect()
            ->route('admin.routes.optimize', [
                'route_date' => $route->route_date->toDateString(),
                'service_zone_id' => $serviceZoneId,
                'append_route_id' => $route->id,
            ])
            ->with('success', 'Pesanan berhasil ditambahkan dan rute kurir diperbarui.');
    }

    public function reschedule(Request $request, DeliveryRoute $route): RedirectResponse
    {
        $today = now(config('app.display_timezone'))->toDateString();
        $validated = $request->validate([
            'route_date' => ['required', 'date', 'after_or_equal:'.$today],
        ]);
        $changed = false;

        try {
            DB::transaction(function () use ($route, $validated, &$changed): void {
                $lockedRoute = DeliveryRoute::query()
                    ->with('stops.delivery.order.user')
                    ->whereKey($route->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedRoute->status !== 'planned') {
                    throw new RuntimeException('Tanggal hanya dapat diubah sebelum kurir memulai rute.');
                }

                $courier = Courier::query()->whereKey($lockedRoute->courier_id)->lockForUpdate()->firstOrFail();
                $oldDate = $lockedRoute->route_date->toDateString();
                $newDate = Carbon::parse($validated['route_date'])->toDateString();

                if ($newDate === $oldDate) {
                    return;
                }

                $hasConflictingRoute = DeliveryRoute::query()
                    ->where('courier_id', $courier->id)
                    ->whereDate('route_date', $newDate)
                    ->where('status', '!=', 'completed')
                    ->where('id', '!=', $lockedRoute->id)
                    ->exists();
                if ($hasConflictingRoute) {
                    throw new RuntimeException('Kurir tersebut sudah memiliki rute aktif pada tanggal yang dipilih.');
                }

                $lockedRoute->update(['route_date' => $newDate]);

                $lockedRoute->stops
                    ->pluck('delivery.order')
                    ->filter()
                    ->unique('id')
                    ->each(function ($order) use ($oldDate, $newDate): void {
                        $order->user->notify(DeliveryUpdateNotification::rescheduled($order, $oldDate, $newDate));
                    });

                $changed = true;
            });
        } catch (RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'Gagal mengubah tanggal pengiriman.');
        }

        if (! $changed) {
            return back()->with('success', 'Tanggal pengiriman tidak berubah.');
        }

        return redirect()
            ->route('admin.routes.optimize', ['route_date' => $validated['route_date']])
            ->with('success', 'Tanggal pengiriman berhasil diubah dan pelanggan telah diberi notifikasi.');
    }

    /**
     * @return Collection<int, Delivery>
     */
    private function eligibleDeliveries(?int $serviceZoneId): Collection
    {
        if ($serviceZoneId === null) {
            return collect();
        }

        return $this->eligibleDeliveriesQuery($serviceZoneId)
            ->with(['order.address.serviceZone', 'order.user', 'order.items.product.category', 'items.orderItem.product.category'])
            ->orderBy('id')
            ->get();
    }

    private function eligibleDeliveriesQuery(int $serviceZoneId): Builder
    {
        return Delivery::query()
            ->where('status', 'pending')
            ->whereHas('order', fn ($query) => $query
                ->whereNotIn('status', ['cancelled', 'delivered'])
                ->where(fn ($orders) => $orders->where('payment_method', '!=', 'bank_transfer')->orWhere('payment_status', 'paid')))
            ->whereHas('order', function ($query) use ($serviceZoneId): void {
                $query->where(function ($orders) use ($serviceZoneId): void {
                    $orders->whereNotNull('order_latitude')
                        ->whereNotNull('order_longitude')
                        ->where('order_service_zone_id', $serviceZoneId);
                })->orWhere(function ($orders) use ($serviceZoneId): void {
                    $orders->whereNull('order_latitude')
                        ->whereNull('order_longitude')
                        ->whereNull('order_service_zone_id')
                        ->whereHas('address', fn ($addresses) => $addresses
                            ->whereNotNull('latitude')
                            ->whereNotNull('longitude')
                            ->where('service_zone_id', $serviceZoneId));
                });
            });
    }
}
