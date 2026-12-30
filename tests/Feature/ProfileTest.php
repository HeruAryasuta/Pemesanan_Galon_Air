<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk()
            ->assertSee('Pengaturan akun')
            ->assertSee('Informasi pribadi')
            ->assertSee('Nomor telepon')
            ->assertSee('Ubah kata sandi')
        ->assertSee('Kelola alamat')
            ->assertSee('Alamat pengantaran')
            ->assertSee('Riwayat pesanan')
            ->assertSee('Hapus akun permanen');
    }

    public function test_admin_profile_displays_admin_panel_link(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get('/profile')
            ->assertOk()
            ->assertSee('Buka Panel Admin')
            ->assertSee(route('admin.dashboard'), false)
            ->assertDontSee('Kelola alamat')
            ->assertDontSee('Alamat pengantaran')
            ->assertDontSee('Akses cepat')
            ->assertDontSee('Kelola kebutuhan akun Anda')
            ->assertDontSee('Riwayat pesanan');

        $this->get(route('user.home'))
            ->assertOk()
            ->assertDontSee('Panel Admin')
            ->assertDontSee(route('admin.dashboard'), false);
    }

    public function test_customer_profile_does_not_display_admin_panel_link(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);

        $this->actingAs($customer)
            ->get('/profile')
            ->assertOk()
            ->assertDontSee('Buka Panel Admin')
            ->assertDontSee(route('admin.dashboard'), false);
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
                'phone' => '081234567890',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertSame('081234567890', $user->phone);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
                'phone' => '081234567890',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_customer_profile_requires_a_valid_indonesian_mobile_number(): void
    {
        $user = User::factory()->create(['phone' => null, 'role' => 'customer']);

        $this->actingAs($user)
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
            ])
            ->assertSessionHasErrors('phone');

        $this->patch('/profile', [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '+6281234567890',
        ])->assertSessionHasErrors('phone');

        $this->patch('/profile', [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '081234567890',
        ])->assertSessionHasNoErrors();

        $this->assertSame('081234567890', $user->fresh()->phone);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }
}
