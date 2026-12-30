<?php

$checkoutVehicleCapacities = [
    'Sepeda motor' => 2,
    'Tosa' => 15,
    'Pick up' => 35,
    'Truck' => 100,
    'Ban Double (Truk Double)' => 400,
];

$vehicleCapacities = [
    'L300 (Pikap)' => 150,
    'Gran Max' => 150,
    'Elf' => 200,
    'Ban Double (Truk Double)' => 400,
];

return [
    'depot_code' => env('COURIER_DEPOT_CODE', 'PWD'),
    'vehicle_types' => array_keys($vehicleCapacities),
    'vehicle_capacities' => $vehicleCapacities,
    'checkout_vehicle_capacities' => $checkoutVehicleCapacities,
    'capacity_unit' => 'poin muatan',
    'fleet_plan' => [
        'target_drivers' => 9,
        'vehicles' => [
            ['type' => 'Elf', 'quantity' => 5, 'capacity' => 200],
            ['type' => 'Ban Double (Truk Double)', 'quantity' => 2, 'capacity' => 400],
            ['type' => 'L300 (Pikap)', 'quantity' => 1, 'capacity' => 150],
            ['type' => 'Gran Max', 'quantity' => 1, 'capacity' => 150],
        ],
        'factory_inbound' => [
            'truck_type' => 'Truk tronton',
            'daily_trucks_min' => 4,
            'daily_trucks_max' => 5,
            'capacity_per_truck' => 1000,
        ],
    ],
];
