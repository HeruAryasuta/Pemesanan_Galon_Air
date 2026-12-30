<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertOk()
            ->assertSee('Buat akun baru')
            ->assertSee('Nama lengkap')
        ->assertSee('Nomor telepon')
            ->assertSee('Konfirmasi kata sandi')
            ->assertSee('Sudah punya akun?')
            ->assertSee(route('login'), false);
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'phone' => '081234567890',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'email' => 'test@example.com',
            'phone' => '081234567890',
        ]);
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_registration_rejects_missing_or_malformed_phone_numbers(): void
    {
        $validData = [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ];

        $this->from('/register')
            ->post('/register', $validData)
            ->assertRedirect('/register')
            ->assertSessionHasErrors('phone');

        $this->from('/register')
            ->post('/register', $validData + ['phone' => '+6281234567890'])
            ->assertRedirect('/register')
            ->assertSessionHasErrors('phone');

        $this->assertDatabaseCount('users', 0);
    }
}
