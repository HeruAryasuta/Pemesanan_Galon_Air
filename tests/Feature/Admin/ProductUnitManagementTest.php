<?php

namespace Tests\Feature\Admin;

use App\Models\ProductUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductUnitManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_add_and_deactivate_a_product_unit(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.product-units.index'))
            ->assertOk()
            ->assertSee('Master Satuan')
            ->assertSee('galon');

        $this->post(route('admin.product-units.store'), ['name' => '  krat  '])
            ->assertRedirect(route('admin.product-units.index'))
            ->assertSessionHas('success', 'Satuan berhasil ditambahkan.');

        $unit = ProductUnit::query()->where('name', 'krat')->sole();
        $this->assertTrue($unit->is_active);

        $this->patch(route('admin.product-units.toggle-active', $unit))
            ->assertRedirect()
            ->assertSessionHas('success', 'Satuan berhasil dinonaktifkan.');

        $this->get(route('admin.product-units.index'))
            ->assertOk()
            ->assertDontSee('>krat</td>', false)
            ->assertSee('Tampilkan satuan nonaktif');

        $this->get(route('admin.product-units.index', ['include_inactive' => 1]))
            ->assertOk()
            ->assertSee('krat')
            ->assertSee('Aktifkan');
    }

    public function test_unit_name_must_be_unique(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('admin.product-units.index'))
            ->post(route('admin.product-units.store'), ['name' => 'galon'])
            ->assertRedirect(route('admin.product-units.index'))
            ->assertSessionHasErrors('name');
    }

    public function test_at_least_one_unit_must_remain_active(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        ProductUnit::query()->where('name', '!=', 'galon')->update(['is_active' => false]);
        $unit = ProductUnit::query()->where('name', 'galon')->firstOrFail();

        $this->actingAs($admin)
            ->patch(route('admin.product-units.toggle-active', $unit))
            ->assertRedirect()
            ->assertSessionHas('error', 'Minimal harus ada satu satuan aktif.');

        $this->assertTrue($unit->fresh()->is_active);
    }

    public function test_non_admin_cannot_manage_product_units(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->get(route('admin.product-units.index'))
            ->assertForbidden();

        $this->post(route('admin.product-units.store'), ['name' => 'krat'])
            ->assertForbidden();
    }
}
