<?php

namespace App\Support;

class ServiceAreaRadius
{
    private const EARTH_RADIUS_KM = 6371.0088;

    public function maximumDistanceKilometers(): float
    {
        return (float) config('routing.service_radius_km', 22);
    }

    public function distanceFromDepotKilometers(float $latitude, float $longitude): float
    {
        $depotLatitude = (float) config('routing.depot.latitude');
        $depotLongitude = (float) config('routing.depot.longitude');
        $latitudeDelta = deg2rad($latitude - $depotLatitude);
        $longitudeDelta = deg2rad($longitude - $depotLongitude);

        $haversine = sin($latitudeDelta / 2) ** 2
            + cos(deg2rad($depotLatitude))
            * cos(deg2rad($latitude))
            * sin($longitudeDelta / 2) ** 2;

        return 2 * self::EARTH_RADIUS_KM * asin(min(1, sqrt($haversine)));
    }

    public function contains(float $latitude, float $longitude): bool
    {
        return $this->distanceFromDepotKilometers($latitude, $longitude) <= $this->maximumDistanceKilometers();
    }

    public function outsideServiceAreaMessage(): string
    {
        $maximumDistance = rtrim(
            rtrim(number_format($this->maximumDistanceKilometers(), 2, ',', '.'), '0'),
            ',',
        );

        return "Alamat berada di luar jangkauan layanan. Batas maksimum {$maximumDistance} km garis lurus dari depo.";
    }
}
