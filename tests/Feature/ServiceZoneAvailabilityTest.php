<?php

namespace Tests\Feature;

use App\Models\ServiceZone;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceZoneAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_cannot_checkout_with_an_address_in_a_deactivated_zone(): void
    {
        $customer = User::factory()->create();
        $zone = ServiceZone::query()->where('code', 'WIL-1')->firstOrFail();
        $zone->update(['is_active' => false]);
        $address = $customer->addresses()->create([
            'label' => 'Rumah',
            'full_address' => 'Jl. Uji No. 1, Gunung Anyar, Surabaya',
            'detected_area' => 'Gunung Anyar',
            'house_number' => '1',
            'recipient_name' => 'Pelanggan Uji',
            'service_zone_id' => $zone->id,
            'latitude' => -7.35,
            'longitude' => 112.77,
            'is_saved' => true,
        ]);

        $this->actingAs($customer)
            ->withSession(['cart' => [1 => 1]])
            ->post(route('user.checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'cod',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('address_id');
    }
}
