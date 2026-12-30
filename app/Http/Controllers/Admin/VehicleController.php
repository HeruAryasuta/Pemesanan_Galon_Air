<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Courier;
use App\Models\Vehicle;
use Illuminate\View\View;

class VehicleController extends Controller
{
    public function index(): View
    {
        $vehicles = Vehicle::query()->with('courier')->orderBy('vehicle_type')->orderBy('code')->get();
        $unassignedCouriers = Courier::query()
            ->whereNull('vehicle_id')
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('admin.vehicles.index', [
            'vehicles' => $vehicles,
            'assignedVehicles' => $vehicles->whereNotNull('courier')->count(),
            'availableVehicles' => $vehicles->where('is_active', true)->whereNull('courier')->count(),
            'targetDrivers' => (int) config('courier.fleet_plan.target_drivers', 0),
            'unassignedCouriers' => $unassignedCouriers,
        ]);
    }
}
