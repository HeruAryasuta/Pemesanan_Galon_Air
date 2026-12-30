<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockReceipt;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_update_and_deactivate_a_supplier(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.suppliers.index'))
            ->assertOk()
            ->assertSee('Master Pemasok')
            ->assertSee('Tambah pemasok');

        $this->post(route('admin.suppliers.store'), [
            'name' => 'PT Sumber Air',
            'contact_name' => 'Budi Santoso',
            'phone' => '081234567890',
            'email' => 'sales@sumberair.example',
            'address' => 'Surabaya',
            'notes' => 'Kirim setiap Senin.',
            'is_active' => '1',
        ])->assertRedirect(route('admin.suppliers.index'))
            ->assertSessionHas('success', 'Pemasok berhasil ditambahkan.');

        $supplier = Supplier::sole();
        $this->assertTrue($supplier->is_active);

        $this->get(route('admin.suppliers.edit', $supplier))
            ->assertOk()
            ->assertSee('Ubah data pemasok')
            ->assertSee('PT Sumber Air')
            ->assertSee('Budi Santoso');

        $this->put(route('admin.suppliers.update', $supplier), [
            'name' => 'PT Sumber Air Utama',
            'contact_name' => 'Budi Santoso',
            'phone' => '081234567890',
            'email' => 'sales@sumberair.example',
            'address' => 'Surabaya',
            'notes' => 'Tidak menerima pesanan baru.',
            'is_active' => '0',
        ])->assertRedirect(route('admin.suppliers.index'))
            ->assertSessionHas('success', 'Data pemasok berhasil diperbarui.');

        $this->assertDatabaseHas('suppliers', [
            'id' => $supplier->id,
            'name' => 'PT Sumber Air Utama',
            'is_active' => false,
        ]);
    }

    public function test_supplier_name_must_be_unique(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Supplier::create(['name' => 'Pemasok Sama', 'is_active' => true]);

        $this->actingAs($admin)
            ->from(route('admin.suppliers.index'))
            ->post(route('admin.suppliers.store'), [
                'name' => 'Pemasok Sama',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.suppliers.index'))
            ->assertSessionHasErrors('name');

        $this->assertDatabaseCount('suppliers', 1);
    }

    public function test_supplier_email_must_be_valid_when_provided(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('admin.suppliers.index'))
            ->post(route('admin.suppliers.store'), [
                'name' => 'Pemasok Email',
                'email' => 'bukan-email',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.suppliers.index'))
            ->assertSessionHasErrors('email');

        $this->assertDatabaseCount('suppliers', 0);
    }

    public function test_non_admin_cannot_manage_suppliers(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->get(route('admin.suppliers.index'))
            ->assertForbidden();

        $this->post(route('admin.suppliers.store'), [
            'name' => 'Tidak Boleh',
            'is_active' => '1',
        ])->assertForbidden();
    }

    public function test_inactive_suppliers_cannot_be_used_for_new_stock_receipts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $supplier = Supplier::create([
            'name' => 'Pemasok Nonaktif',
            'is_active' => false,
        ]);
        $category = Category::create(['name' => 'Air Galon', 'slug' => 'air-galon']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Galon Uji',
            'description' => 'Produk pengujian.',
            'slug' => 'galon-uji',
            'price' => 21000,
            'stock' => 10,
            'unit' => 'galon',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->from(route('admin.stock-receipts.index'))
            ->post(route('admin.stock-receipts.store'), [
                'receipt_number' => 'INV-INACTIVE-SUPPLIER',
                'supplier_id' => $supplier->id,
                'quantities' => [$product->id => 2],
            ])
            ->assertRedirect(route('admin.stock-receipts.index'))
            ->assertSessionHasErrors('supplier_id');

        $this->assertDatabaseCount('stock_receipts', 0);
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_receipt_history_stays_linked_to_supplier_after_supplier_is_deactivated(): void
    {
        $supplier = Supplier::create([
            'name' => 'Pemasok Riwayat',
            'is_active' => false,
        ]);
        $receipt = StockReceipt::create([
            'receipt_number' => 'INV-OLD-SUPPLIER',
            'supplier_id' => $supplier->id,
        ]);

        $this->assertSame('Pemasok Riwayat', $receipt->supplier->name);
    }
}
