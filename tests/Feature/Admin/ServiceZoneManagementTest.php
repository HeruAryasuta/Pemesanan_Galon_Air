<?php

namespace Tests\Feature\Admin;

use App\Models\Address;
use App\Models\Courier;
use App\Models\Order;
use App\Models\ServiceZone;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceZoneManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_edit_and_deactivate_a_service_zone(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.service-zones.index'))
            ->assertOk()
            ->assertSee('Master Wilayah')
            ->assertSee('Kode / Nama wilayah')
            ->assertSee('Surabaya tengah/selatan')
            ->assertSee('WIL-1')
            ->assertSee('Tambah wilayah');

        $this->post(route('admin.service-zones.store'), [
            'code' => ' wil-99 ',
            'name' => 'Wilayah Uji',
            'area_description' => 'Kecamatan Uji / Kecamatan Contoh',
            'region_label' => 'Region Uji',
            'area_aliases' => 'Area Alias Uji',
            'is_active' => '1',
        ])->assertRedirect(route('admin.service-zones.index'))
            ->assertSessionHas('success', 'Wilayah berhasil ditambahkan.');

        $zone = ServiceZone::query()->where('code', 'WIL-99')->sole();
        $this->assertTrue($zone->is_active);

        $this->get(route('admin.service-zones.edit', $zone))
            ->assertOk()
            ->assertSee('Ubah data wilayah')
            ->assertSee('Kecamatan Uji');

        $this->put(route('admin.service-zones.update', $zone), [
            'code' => 'WIL-99',
            'name' => 'Wilayah Uji Diperbarui',
            'area_description' => 'Kecamatan Uji Baru',
            'region_label' => 'Region Baru',
            'area_aliases' => 'Alias Uji Baru',
            'is_active' => '0',
        ])->assertRedirect(route('admin.service-zones.index'))
            ->assertSessionHas('success', 'Data wilayah berhasil diperbarui.');

        $this->assertDatabaseHas('service_zones', [
            'id' => $zone->id,
            'code' => 'WIL-99',
            'name' => 'Wilayah 99',
            'area_description' => 'Kecamatan Uji Baru',
            'is_active' => false,
        ]);

        $this->get(route('admin.service-zones.index'))
            ->assertOk()
            ->assertDontSee('WIL-99')
            ->assertSee('Tampilkan wilayah nonaktif');

        $this->get(route('admin.service-zones.index', ['include_inactive' => 1]))
            ->assertOk()
            ->assertSee('WIL-99')
            ->assertSee('Sembunyikan wilayah nonaktif');
    }

    public function test_area_names_and_codes_must_not_conflict_with_active_zones(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('admin.service-zones.index'))
            ->post(route('admin.service-zones.store'), [
                'code' => 'WIL-1',
                'name' => 'Kode Duplikat',
                'area_description' => 'Area Baru',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.service-zones.index'))
            ->assertSessionHasErrors('code');

        $this->post(route('admin.service-zones.store'), [
            'code' => 'WIL-99',
            'name' => 'Area Duplikat',
            'area_description' => 'Gunung Anyar',
            'is_active' => '1',
        ])->assertRedirect(route('admin.service-zones.index'))
            ->assertSessionHasErrors('area_description');

        $this->assertDatabaseMissing('service_zones', ['code' => 'WIL-99']);
    }

    public function test_admin_can_select_all_supported_districts_for_a_service_zone(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $zone = ServiceZone::query()->where('code', 'WIL-4')->firstOrFail();
        $districts = config('service_zones.district_groups.3.districts');

        $this->actingAs($admin)
            ->get(route('admin.service-zones.edit', $zone))
            ->assertOk()
            ->assertSee('name="service_areas[]"', false)
            ->assertDontSee('name="name"', false)
            ->assertDontSee('name="region_label"', false)
            ->assertDontSee('name="area_aliases"', false)
            ->assertSee('Karangpilang')
            ->assertSee('Balongbendo')
            ->assertSee('Tanggulangin')
            ->assertSee('value="Balongbendo" checked', false)
            ->assertViewHas('districtGroups', function (array $groups): bool {
                return collect($groups)->sum(fn (array $group): int => count($group['districts'])) === 49;
            });

        $this->put(route('admin.service-zones.update', $zone), [
            'code' => $zone->code,
            'name' => $zone->name,
            'service_areas' => $districts,
            'region_label' => $zone->region_label,
            'area_aliases' => $zone->area_aliases,
            'is_active' => '1',
        ])->assertRedirect(route('admin.service-zones.index'))
            ->assertSessionHas('success', 'Data wilayah berhasil diperbarui.');

        $this->assertSame(implode(' / ', $districts), $zone->fresh()->area_description);
    }

    public function test_non_admin_cannot_manage_service_zones(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->get(route('admin.service-zones.index'))
            ->assertForbidden();

        $this->post(route('admin.service-zones.store'), [
            'code' => 'WIL-99',
            'name' => 'Tidak Diizinkan',
            'area_description' => 'Area Tidak Diizinkan',
            'is_active' => '1',
        ])->assertForbidden();
    }

    public function test_zone_with_an_assigned_courier_cannot_be_deactivated(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $zone = ServiceZone::query()->where('code', 'WIL-1')->firstOrFail();
        Courier::create([
            'name' => 'Kurir Terhubung',
            'phone' => '081234567890',
            'nik' => '3201234567890123',
            'vehicle_type' => 'Elf',
            'vehicle_id' => Vehicle::query()->where('vehicle_type', 'Elf')->whereDoesntHave('courier')->value('id'),
            'service_zone_id' => $zone->id,
            'is_available' => true,
        ]);

        $this->actingAs($admin)
            ->put(route('admin.service-zones.update', $zone), [
                'code' => $zone->code,
                'name' => $zone->name,
                'area_description' => $zone->area_description,
                'region_label' => $zone->region_label,
                'area_aliases' => $zone->area_aliases,
                'is_active' => '0',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('service_zones', ['id' => $zone->id, 'is_active' => true]);
    }

    public function test_zone_with_an_unfinished_order_cannot_be_deactivated(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create();
        $zone = ServiceZone::query()->where('code', 'WIL-1')->firstOrFail();
        $address = Address::create([
            'user_id' => $customer->id,
            'label' => 'Rumah',
            'full_address' => 'Alamat uji',
            'service_zone_id' => $zone->id,
            'latitude' => -7.35,
            'longitude' => 112.77,
            'is_primary' => true,
            'is_saved' => true,
        ]);
        Order::create([
            'user_id' => $customer->id,
            'address_id' => $address->id,
            'status' => 'confirmed',
            'total_price' => 10000,
        ]);

        $this->actingAs($admin)
            ->put(route('admin.service-zones.update', $zone), [
                'code' => $zone->code,
                'name' => $zone->name,
                'area_description' => $zone->area_description,
                'region_label' => $zone->region_label,
                'area_aliases' => $zone->area_aliases,
                'is_active' => '0',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('service_zones', ['id' => $zone->id, 'is_active' => true]);
    }
}
