<?php

namespace App\Support;

use App\Models\Courier;
use App\Models\Delivery;
use App\Models\Order;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CourierCapacity
{
    public function capacityFor(Courier $courier): int
    {
        $vehicle = $courier->vehicle;

        return $vehicle?->is_active ? $vehicle->capacity : 0;
    }

    public function smallestVehicleTypeForLoad(float $load): ?string
    {
        $capacities = config('courier.checkout_vehicle_capacities', config('courier.vehicle_capacities', []));
        asort($capacities);

        foreach ($capacities as $vehicleType => $capacity) {
            if ($load <= (int) $capacity) {
                return (string) $vehicleType;
            }
        }

        return null;
    }

    public function maximumCheckoutCapacity(): ?int
    {
        $capacities = config('courier.checkout_vehicle_capacities', config('courier.vehicle_capacities', []));
        if ($capacities === []) {
            return null;
        }

        return max(array_map('intval', $capacities));
    }

    /**
     * @return array<int, int>
     */
    public function splitCheckoutLoad(float $load): array
    {
        $maximumCapacity = $this->maximumCheckoutCapacity();
        if ($maximumCapacity === null || $load <= 0) {
            return [];
        }

        $tripLoads = [];
        $remainingLoad = $load;
        while ($remainingLoad > 0) {
            $tripLoad = min($remainingLoad, $maximumCapacity);
            $tripLoads[] = $tripLoad;
            $remainingLoad -= $tripLoad;
        }

        return $tripLoads;
    }

    public function orderLoad(Order $order): float
    {
        if ($order->relationLoaded('items')) {
            return (float) $order->items->sum(
                fn ($item): float => (int) $item->quantity * (float) ($item->product?->poin_muatan ?? 1),
            );
        }

        return (float) $order->items()
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->sum(DB::raw('order_items.quantity * products.poin_muatan'));
    }

    public function deliveryLoad(Delivery $delivery): float
    {
        if ($delivery->relationLoaded('items') && $delivery->items->isNotEmpty()) {
            return (float) $delivery->items->sum(
                fn ($item): float => (int) $item->quantity * (float) ($item->orderItem?->product?->poin_muatan ?? 1),
            );
        }

        $allocatedLoad = (float) $delivery->items()
            ->join('order_items', 'order_items.id', '=', 'delivery_items.order_item_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->sum(DB::raw('delivery_items.quantity * products.poin_muatan'));

        return $allocatedLoad > 0
            ? $allocatedLoad
            : $this->orderLoad($delivery->order);
    }

    public function activeLoad(Courier $courier, ?int $exceptOrderId = null): float
    {
        return (float) DB::table('order_items')
            ->join('deliveries', 'deliveries.order_id', '=', 'order_items.order_id')
            ->leftJoin('delivery_items', function ($join): void {
                $join->on('delivery_items.delivery_id', '=', 'deliveries.id')
                    ->on('delivery_items.order_item_id', '=', 'order_items.id');
            })
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->join('orders', 'orders.id', '=', 'deliveries.order_id')
            ->where('deliveries.courier_id', $courier->id)
            ->whereIn('deliveries.status', ['assigned', 'in_transit'])
            ->whereNotIn('orders.status', ['cancelled', 'delivered'])
            ->when($exceptOrderId, fn ($query) => $query->where('deliveries.order_id', '!=', $exceptOrderId))
            ->sum(DB::raw('COALESCE(delivery_items.quantity, order_items.quantity) * products.poin_muatan'));
    }

    /**
     * @param  Collection<int, Courier>  $couriers
     * @return array<int, float>
     */
    public function activeLoads(Collection $couriers): array
    {
        if ($couriers->isEmpty()) {
            return [];
        }

        return DB::table('order_items')
            ->join('deliveries', 'deliveries.order_id', '=', 'order_items.order_id')
            ->leftJoin('delivery_items', function ($join): void {
                $join->on('delivery_items.delivery_id', '=', 'deliveries.id')
                    ->on('delivery_items.order_item_id', '=', 'order_items.id');
            })
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->join('orders', 'orders.id', '=', 'deliveries.order_id')
            ->whereIn('deliveries.courier_id', $couriers->modelKeys())
            ->whereIn('deliveries.status', ['assigned', 'in_transit'])
            ->whereNotIn('orders.status', ['cancelled', 'delivered'])
            ->select('deliveries.courier_id')
            ->selectRaw('SUM(COALESCE(delivery_items.quantity, order_items.quantity) * products.poin_muatan) as active_load')
            ->groupBy('deliveries.courier_id')
            ->pluck('active_load', 'courier_id')
            ->map(fn ($load): float => (float) $load)
            ->all();
    }

    public function capacityStatus(float $load, float $capacity): array
    {
        $percentage = $capacity > 0 ? ($load / $capacity) * 100 : 0;
        $status = $percentage > 100 ? 'merah' : ($percentage >= 90 ? 'kuning' : 'hijau');
        $labels = [
            'hijau' => 'Aman / ruang masih lega',
            'kuning' => 'Hampir penuh / pas',
            'merah' => 'Overload / wajib split atau naik kelas armada',
        ];

        return [
            'load' => $load,
            'capacity' => $capacity,
            'percentage' => round($percentage, 2),
            'status' => $status,
            'label' => $labels[$status],
        ];
    }

    public function fits(Courier $courier, float $additionalLoad, float $currentLoad = 0): bool
    {
        $capacity = $this->capacityFor($courier);

        return $capacity > 0 && $currentLoad + $additionalLoad <= $capacity;
    }
}
