<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\ServiceZone;
use App\Models\User;
use App\Support\ServiceZoneMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AddressManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_address_management_screen_lists_addresses_and_add_form(): void
    {
        $user = User::factory()->create();
        $address = $user->addresses()->create([
            'label' => 'Rumah',
            'full_address' => 'Jl. Gunung Anyar No. 10, Kecamatan Gunung Anyar, Surabaya',
            'is_primary' => true,
        ]);

        $this->actingAs($user)
            ->get(route('user.addresses.index'))
            ->assertOk()
            ->assertSee('Alamat Saya')
            ->assertSee('Rumah')
            ->assertSee($address->full_address)
            ->assertSee('Wajib isi lengkap: jalan, nomor rumah, RT/RW, kelurahan, kecamatan, kota/kabupaten, kode pos, dan patokan.')
            ->assertSee('Tambah alamat')
            ->assertSee('Terisi otomatis dari lokasi pada peta.')
            ->assertSee('data-auto-label="true"', false)
            ->assertSee('Titik lokasi pada peta')
            ->assertSee('Jangkauan layanan maksimal 22 km garis lurus dari depo.')
            ->assertSee('Wilayah 1 - Kecamatan Gunung Anyar')
            ->assertDontSee('Gubeng / Genteng / Tegalsari')
            ->assertDontSee('<select name="service_zone_id"', false)
            ->assertSee('data-detected-area readonly', false)
            ->assertDontSee('Arsip Wilayah 5')
            ->assertSee('Gunakan lokasi saya')
            ->assertSee('data-use-current-location', false)
            ->assertSee('data-location-status', false)
            ->assertSee('data-service-radius-km="22"', false)
            ->assertSee('name="latitude"', false)
            ->assertSee('name="longitude"', false)
            ->assertSee(route('user.addresses.update', $address), false)
            ->assertSee(route('user.addresses.destroy', $address), false);
    }

    public function test_address_management_screen_requires_authentication(): void
    {
        $this->get(route('user.addresses.index'))
            ->assertRedirect(route('login'));
    }

    public function test_customer_can_reverse_geocode_a_selected_address_point(): void
    {
        $serviceZone = ServiceZone::where('code', 'WIL-1')->firstOrFail();

        Http::fake([
            'https://nominatim.openstreetmap.org/reverse*' => Http::response([
                'name' => 'Toko Contoh',
                'display_name' => 'Toko Contoh, Jalan Rungkut, Surabaya, Jawa Timur, Indonesia',
                'address' => [
                    'city_district' => 'Kecamatan Rungkut',
                ],
            ]),
        ]);

        $this->actingAs(User::factory()->create())
            ->postJson(route('user.addresses.reverse-geocode'), [
                'latitude' => '-7.3181234',
                'longitude' => '112.7681234',
            ])
            ->assertOk()
            ->assertJson([
                'full_address' => 'Toko Contoh, Jalan Rungkut, Surabaya, Jawa Timur, Indonesia',
                'label' => 'Toko Contoh',
                'service_zone_id' => $serviceZone->id,
                'detected_area' => 'Rungkut',
            ]);

        Http::assertSent(fn ($request): bool => str_starts_with($request->url(), 'https://nominatim.openstreetmap.org/reverse')
            && $request->hasHeader('User-Agent', 'PadmatirtaWisesaDepo/1.0')
            && (float) $request['lat'] === -7.3181234
            && (float) $request['lon'] === 112.7681234
            && (int) $request['zoom'] === 17
            && $request['accept-language'] === 'id');
    }

    public function test_reverse_geocoding_matches_wadung_asri_to_the_waru_service_zone(): void
    {
        $serviceZone = ServiceZone::where('code', 'WIL-4')->firstOrFail();

        Http::fake([
            'https://nominatim.openstreetmap.org/reverse*' => Http::response([
                'display_name' => 'Jalan Contoh, Wadung Asri, Waru, Sidoarjo, Jawa Timur, Indonesia',
                'address' => [
                    'city_district' => 'Kabupaten Sidoarjo',
                    'suburb' => 'Wadung Asri',
                ],
            ]),
        ]);

        $this->actingAs(User::factory()->create())
            ->postJson(route('user.addresses.reverse-geocode'), [
                'latitude' => '-7.3481795',
                'longitude' => '112.7679144',
            ])
            ->assertOk()
            ->assertJson([
                'full_address' => 'Jalan Contoh, Wadung Asri, Waru, Sidoarjo, Jawa Timur, Indonesia',
                'service_zone_id' => $serviceZone->id,
            ]);
    }

    public function test_reverse_geocoding_matches_a_new_nearby_area_to_its_service_zone(): void
    {
        $serviceZone = ServiceZone::where('code', 'WIL-1')->firstOrFail();

        Http::fake([
            'https://nominatim.openstreetmap.org/reverse*' => Http::response([
                'display_name' => 'Jalan Contoh, Kecamatan Tenggilis Mejoyo, Surabaya, Jawa Timur, Indonesia',
                'address' => [
                    'city_district' => 'Kecamatan Tenggilis Mejoyo',
                ],
            ]),
        ]);

        $this->actingAs(User::factory()->create())
            ->postJson(route('user.addresses.reverse-geocode'), [
                'latitude' => '-7.3181234',
                'longitude' => '112.7681234',
            ])
            ->assertOk()
            ->assertJson([
                'full_address' => 'Jalan Contoh, Kecamatan Tenggilis Mejoyo, Surabaya, Jawa Timur, Indonesia',
                'service_zone_id' => $serviceZone->id,
            ]);
    }

    public function test_reverse_geocoding_matches_the_new_grouped_service_zones(): void
    {
        $matcher = app(ServiceZoneMatcher::class);
        $areas = [
            'Kecamatan Gubeng' => 'WIL-1',
            'Kecamatan Kenjeran' => 'WIL-2',
            'Kecamatan Pakal' => 'WIL-3',
            'Kecamatan Candi' => 'WIL-4',
            'Surabaya Selatan' => 'WIL-1',
            'Surabaya Timur' => 'WIL-2',
            'Surabaya Barat' => 'WIL-3',
        ];

        foreach ($areas as $area => $zoneCode) {
            $this->assertSame(
                $zoneCode,
                $matcher->matchGeocodedAddress(['city_district' => $area])?->code,
            );
        }

        $this->assertSame(
            'Sukolilo',
            $matcher->matchGeocodedAreaName([
                'suburb' => 'Keputih',
                'city_district' => 'Kecamatan Sukolilo',
            ]),
        );
        $this->assertNull($matcher->matchGeocodedAreaName([
            'city_district' => 'Kabupaten Sidoarjo',
        ]));
    }

    public function test_reverse_geocoding_leaves_service_zone_unselected_for_unknown_areas(): void
    {
        Http::fake([
            'https://nominatim.openstreetmap.org/reverse*' => Http::response([
                'display_name' => 'Jalan Contoh, Surabaya, Jawa Timur, Indonesia',
                'address' => [
                    'city_district' => 'Pusat Kota',
                ],
            ]),
        ]);

        $this->actingAs(User::factory()->create())
            ->postJson(route('user.addresses.reverse-geocode'), [
                'latitude' => '-7.2500000',
                'longitude' => '112.7500000',
            ])
            ->assertOk()
            ->assertJson([
                'service_zone_id' => null,
            ]);
    }

    public function test_reverse_geocoding_rejects_invalid_coordinates(): void
    {
        Http::fake();

        $this->actingAs(User::factory()->create())
            ->postJson(route('user.addresses.reverse-geocode'), [
                'latitude' => 91,
                'longitude' => 112,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('latitude');

        Http::assertNothingSent();
    }

    public function test_reverse_geocoding_rejects_points_outside_the_service_radius(): void
    {
        Http::fake();

        $this->actingAs(User::factory()->create())
            ->postJson(route('user.addresses.reverse-geocode'), [
                'latitude' => config('routing.depot.latitude') - 0.21,
                'longitude' => config('routing.depot.longitude'),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Alamat berada di luar jangkauan layanan. Batas maksimum 22 km garis lurus dari depo.');

        Http::assertNothingSent();
    }

    public function test_reverse_geocoding_requires_authentication(): void
    {
        $this->postJson(route('user.addresses.reverse-geocode'), [
            'latitude' => -7.3181234,
            'longitude' => 112.7681234,
        ])->assertUnauthorized();
    }

    public function test_customer_can_add_and_edit_their_address(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('user.addresses.store'), [
                'label' => 'Rumah',
                'full_address' => 'Jl. Gunung Anyar No. 10, Surabaya',
                'house_number' => '10',
                'recipient_name' => 'Pelanggan',
                'service_zone_id' => $this->gunungAnyarZoneId(),
                'is_primary' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $address = Address::sole();

        $this->assertTrue($address->is_primary);

        $this->put(route('user.addresses.update', $address), [
            'label' => 'Rumah Baru',
            'full_address' => 'Jl. Rungkut No. 20, Surabaya',
            'house_number' => '20',
            'recipient_name' => 'Pelanggan',
            'service_zone_id' => $this->gunungAnyarZoneId(),
            'is_primary' => '0',
        ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('addresses', [
            'id' => $address->id,
            'user_id' => $user->id,
            'label' => 'Rumah Baru',
            'full_address' => 'Jl. Rungkut No. 20, Surabaya',
            'house_number' => '20',
            'recipient_name' => 'Pelanggan',
            'latitude' => null,
            'longitude' => null,
            'is_primary' => false,
        ]);
    }

    public function test_customer_cannot_assign_an_inactive_legacy_zone_to_an_address(): void
    {
        $user = User::factory()->create();
        $legacyZoneId = (int) ServiceZone::query()->where('code', 'OLD-WIL-05')->value('id');

        $this->actingAs($user)
            ->post(route('user.addresses.store'), [
                'label' => 'Rumah',
                'full_address' => 'Jl. Gunung Anyar No. 10, Surabaya',
                'house_number' => '10',
                'recipient_name' => 'Pelanggan',
                'service_zone_id' => $legacyZoneId,
            ])
            ->assertSessionHasErrors('service_zone_id');

        $this->assertDatabaseCount('addresses', 0);
    }

    public function test_customer_can_save_map_coordinates_when_adding_or_editing_an_address(): void
    {
        $user = User::factory()->create();
        $address = $user->addresses()->create([
            'label' => 'Rumah',
            'full_address' => 'Jl. Gunung Anyar No. 10, Surabaya',
        ]);

        $this->actingAs($user)
            ->put(route('user.addresses.update', $address), [
                'label' => 'Rumah',
                'full_address' => $address->full_address,
                'house_number' => '10',
                'recipient_name' => 'Pelanggan',
                'service_zone_id' => $this->gunungAnyarZoneId(),
                'latitude' => '-7.3181234',
                'longitude' => '112.7681234',
                'is_primary' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('addresses', [
            'id' => $address->id,
            'latitude' => -7.3181234,
            'longitude' => 112.7681234,
        ]);

        $this->actingAs($user)
            ->post(route('user.addresses.store'), [
                'label' => 'Kantor',
                'full_address' => 'Jl. Rungkut No. 20, Surabaya',
                'house_number' => '20',
                'recipient_name' => 'Pelanggan',
                'service_zone_id' => $this->gunungAnyarZoneId(),
                'latitude' => '-7.3200000',
                'longitude' => '112.7700000',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('addresses', [
            'user_id' => $user->id,
            'label' => 'Kantor',
            'latitude' => -7.32,
            'longitude' => 112.77,
        ]);
    }

    public function test_address_coordinates_must_be_selected_as_a_pair(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('user.addresses.store'), [
                'label' => 'Rumah',
                'full_address' => 'Jl. Gunung Anyar No. 10, Surabaya',
                'latitude' => '-7.3181234',
            ])
            ->assertSessionHasErrors('longitude');

        $this->assertDatabaseCount('addresses', 0);
    }

    public function test_customer_cannot_save_or_update_an_address_outside_the_service_radius(): void
    {
        $user = User::factory()->create();
        $serviceZoneId = $this->gunungAnyarZoneId();
        $outsideLatitude = config('routing.depot.latitude') - 0.21;
        $outsideLongitude = config('routing.depot.longitude');
        $payload = [
            'label' => 'Rumah',
            'full_address' => 'Jl. Contoh, Surabaya',
            'house_number' => '10',
            'recipient_name' => 'Pelanggan',
            'service_zone_id' => $serviceZoneId,
            'latitude' => $outsideLatitude,
            'longitude' => $outsideLongitude,
        ];

        $this->actingAs($user)
            ->post(route('user.addresses.store'), $payload)
            ->assertSessionHasErrors('latitude');

        $address = $user->addresses()->create([
            'label' => 'Rumah Lama',
            'full_address' => 'Jl. Gunung Anyar No. 10, Surabaya',
            'latitude' => -7.35,
            'longitude' => 112.77,
            'service_zone_id' => $serviceZoneId,
        ]);

        $this->put(route('user.addresses.update', $address), $payload)
            ->assertSessionHasErrors('latitude');

        $this->assertDatabaseCount('addresses', 1);
        $this->assertDatabaseHas('addresses', [
            'id' => $address->id,
            'latitude' => -7.35,
            'longitude' => 112.77,
        ]);
    }

    public function test_customer_cannot_edit_or_delete_another_users_address(): void
    {
        $user = User::factory()->create();
        $address = User::factory()->create()->addresses()->create([
            'label' => 'Alamat privat',
            'full_address' => 'Alamat pengguna lain',
        ]);

        $this->actingAs($user)
            ->put(route('user.addresses.update', $address), [
                'full_address' => 'Alamat diubah',
            ])
            ->assertForbidden();

        $this->delete(route('user.addresses.destroy', $address))
            ->assertForbidden();

        $this->assertDatabaseHas('addresses', [
            'id' => $address->id,
            'full_address' => 'Alamat pengguna lain',
        ]);
    }

    public function test_customer_can_delete_an_unused_address(): void
    {
        $user = User::factory()->create();
        $address = $user->addresses()->create([
            'label' => 'Alamat lama',
            'full_address' => 'Alamat yang akan dihapus',
        ]);

        $this->actingAs($user)
            ->delete(route('user.addresses.destroy', $address))
            ->assertRedirect()
            ->assertSessionHas('success', 'Alamat berhasil dihapus.');

        $this->assertDatabaseMissing('addresses', ['id' => $address->id]);
    }

    private function gunungAnyarZoneId(): int
    {
        return (int) ServiceZone::query()->where('code', 'WIL-1')->value('id');
    }
}
