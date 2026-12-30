<?php

namespace App\Services;

use App\Services\Routing\OsrmTspService;
use App\Support\CourierCapacity;
use RuntimeException;

class DeliveryFeeCalculator
{
    public function __construct(
        private readonly OsrmTspService $osrmTspService,
        private readonly CourierCapacity $courierCapacity,
    ) {}

    /**
     * @return array{
     *     delivery_fee: int,
     *     distance_meters: int,
     *     billed_kilometers: int,
     *     vehicle_type: string,
     *     rate_per_km: int,
     *     minimum_fee: int,
     *     total_load_points: float,
     *     trip_count: int,
     *     trip_loads: array<int, float>,
     *     trip_vehicle_types: array<int, string>,
     *     trip_fees: array<int, int>,
     *     capacity_status: array{load: float, capacity: float, percentage: float, status: string, label: string}
     * }
     */
    public function quote(float $load, float $latitude, float $longitude): array
    {
        $maximumCapacity = $this->courierCapacity->maximumCheckoutCapacity();
        if ($maximumCapacity === null) {
            throw new RuntimeException('Kapasitas kendaraan pengiriman belum dikonfigurasi.');
        }

        $distanceMeters = $this->osrmTspService->roundTripDistanceMeters($latitude, $longitude);
        $billedKilometers = (int) ceil($distanceMeters / 1000);
        $tripLoads = $this->courierCapacity->splitCheckoutLoad($load);
        $tripFees = [];
        $tripVehicleTypes = [];

        foreach ($tripLoads as $tripLoad) {
            $vehicleType = $this->courierCapacity->smallestVehicleTypeForLoad($tripLoad);
            if ($vehicleType === null) {
                throw new RuntimeException('Muatan pada salah satu pengiriman melebihi kapasitas kendaraan tersedia.');
            }

            $ratePerKilometer = (int) config('delivery.per_km_rates.'.$vehicleType, 0);
            $tripFees[] = max(
                (int) config('delivery.minimum_fee', 5000),
                $billedKilometers * $ratePerKilometer,
            );
            $tripVehicleTypes[] = $vehicleType;
        }

        $deliveryFee = array_sum($tripFees);
        $firstVehicleType = $tripVehicleTypes[0] ?? null;
        $ratePerKilometer = $tripFees === []
            ? 0
            : (int) config('delivery.per_km_rates.'.($firstVehicleType ?? ''), 0);

        return [
            'delivery_fee' => $deliveryFee,
            'distance_meters' => $distanceMeters,
            'billed_kilometers' => $billedKilometers,
            'vehicle_type' => count($tripVehicleTypes) > 1
                ? implode(' + ', $tripVehicleTypes)
                : ($firstVehicleType ?? ''),
            'rate_per_km' => $ratePerKilometer,
            'minimum_fee' => (int) config('delivery.minimum_fee', 5000),
            'trip_count' => count($tripLoads),
            'trip_loads' => $tripLoads,
            'trip_vehicle_types' => $tripVehicleTypes,
            'trip_fees' => $tripFees,
            'total_load_points' => $load,
            'capacity_status' => $this->courierCapacity->capacityStatus(
                $load,
                (float) $this->courierCapacity->maximumCheckoutCapacity(),
            ),
        ];
    }
}
