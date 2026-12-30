<?php

namespace Tests\Feature\User;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationPollingTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_poll_only_their_unread_notification_count(): void
    {
        $customer = User::factory()->create();
        $otherCustomer = User::factory()->create();

        $this->createNotification($customer);
        $this->createNotification($customer, now());
        $this->createNotification($otherCustomer);

        $this->actingAs($customer)
            ->getJson(route('user.notifications.unread-count'))
            ->assertOk()
            ->assertExactJson(['count' => 1]);
    }

    public function test_notification_navigation_exposes_the_polling_endpoint(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->get(route('user.notifications.index'))
            ->assertOk()
            ->assertSee('data-notification-count-url="'.route('user.notifications.unread-count').'"', false)
            ->assertSee('data-unread-notifications-badge', false);
    }

    public function test_guest_cannot_poll_notification_count(): void
    {
        $this->get(route('user.notifications.unread-count'))
            ->assertRedirect(route('login'));
    }

    private function createNotification(User $user, mixed $readAt = null): void
    {
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => 'delivery_status_changed',
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => json_encode(['title' => 'Pembaruan pengiriman'], JSON_THROW_ON_ERROR),
            'read_at' => $readAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
