<?php

return [
    'depot' => [
        'latitude' => env('ROUTE_DEPOT_LATITUDE', -7.3414987),
        'longitude' => env('ROUTE_DEPOT_LONGITUDE', 112.7677984),
    ],
    'service_radius_km' => (int) env('ROUTE_SERVICE_RADIUS_KM', 22),
];
