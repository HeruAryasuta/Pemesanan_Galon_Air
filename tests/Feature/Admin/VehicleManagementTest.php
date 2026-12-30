<?php

namespace Tests\Feature\Admin;

use App\Models\Courier;
use App\Models\ServiceZone;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VehicleManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_fleet_limits_and_couriers_that_need_a_new_vehicle_assignment(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $zoneId = (int) ServiceZone::query()->where('code', 'WIL-1')->value('id');
        $elfVehicle = Vehicle::query()->where('code', 'ELF-01')->firstOrFail();
        Courier::create([
            'name' => 'Kurir Lama',
            'phone' => '081111111111',
            'vehicle_type' => 'Tosa',
            'service_zone_id' => $zoneId,
            'is_available' => true,
        ]);
        Courier::create([
            'name' => 'Kurir Elf',
            'phone' => '082222222222',
            'vehicle_type' => $elfVehicle->vehicle_type,
            'vehicle_id' => $elfVehicle->id,
            'service_zone_id' => $zoneId,
            'is_available' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.vehicles.index'))
            ->assertOk()
            ->assertSee('Master Kendaraan')
            ->assertSee('Ban Double (Truk Double)')
            ->assertSee('ELF-01')
            ->assertSee('Kurir Lama')
            ->assertSee('Tetapkan kendaraan')
            ->assertDontSee('Sepeda motor')
            ->assertDontSee('Tosa')
            ->assertViewHas('vehicles', fn ($vehicles): bool => $vehicles->where('vehicle_type', 'Elf')->whereNotNull('courier')->count() === 1
                && $vehicles->where('vehicle_type', 'Elf')->whereNull('courier')->count() === 4);
    }

    public function test_non_admin_cannot_view_vehicle_master(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.vehicles.index'))
            ->assertForbidden();
    }
}
