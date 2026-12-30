<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_cart_prompts_customer_to_browse_products(): void
    {
        $this->get(route('user.cart.index'))
            ->assertOk()
            ->assertSee('Keranjang Anda masih kosong')
            ->assertSee('Lihat katalog produk')
            ->assertDontSee('Lanjut ke checkout');
    }

    public function test_cart_displays_products_quantities_and_subtotal(): void
    {
        $product = $this->createProduct([
            'name' => 'Galon Aqua',
            'price' => 21000,
            'stock' => 10,
        ]);

        $this->withSession(['cart' => [$product->id => 2]])
            ->get(route('user.cart.index'))
            ->assertOk()
            ->assertSee('Galon Aqua')
            ->assertSee('value="2"', false)
            ->assertSee('Rp42.000')
            ->assertSee('data-cart-update', false)
            ->assertSee('data-cart-subtotal', false)
            ->assertDontSee('Perbarui')
            ->assertSee('Lanjut ke checkout')
            ->assertSee(route('user.cart.update', $product->id), false)
            ->assertSee(route('user.cart.destroy', $product->id), false);
    }

    public function test_cart_quantity_can_be_saved_automatically_with_json(): void
    {
        $product = $this->createProduct([
            'price' => 21000,
            'stock' => 10,
        ]);

        $this->withSession(['cart' => [$product->id => 1]])
            ->putJson(route('user.cart.update', $product->id), ['quantity' => 3])
            ->assertOk()
            ->assertExactJson([
                'quantity' => 3,
                'cart_count' => 3,
                'unit_price' => 21000,
                'pricing_tier' => 'standard',
                'subtotal' => 63000,
            ])
            ->assertSessionHas('cart', [$product->id => 3]);
    }

    public function test_gallon_cart_uses_retail_price_below_100_and_wholesale_price_at_100(): void
    {
        $product = $this->createGallonProduct([
            'price' => 22000,
            'stock' => 500,
            'min_order' => 10,
        ]);

        $this->withSession(['cart' => [$product->id => 99]])
            ->putJson(route('user.cart.update', $product->id), ['quantity' => 100])
            ->assertOk()
            ->assertExactJson([
                'quantity' => 100,
                'cart_count' => 100,
                'unit_price' => 19800,
                'pricing_tier' => 'wholesale',
                'subtotal' => 1980000,
            ]);

        $this->withSession(['cart' => [$product->id => 100]])
            ->putJson(route('user.cart.update', $product->id), ['quantity' => 99])
            ->assertOk()
            ->assertExactJson([
                'quantity' => 99,
                'cart_count' => 99,
                'unit_price' => 22000,
                'pricing_tier' => 'retail',
                'subtotal' => 2178000,
            ]);
    }

    public function test_gallon_product_minimum_is_50_and_large_quantities_can_be_added(): void
    {
        $product = $this->createGallonProduct([
            'stock' => 500,
            'min_order' => 10,
        ]);

        $this->post(route('user.cart.store'), [
            'product_id' => $product->id,
            'quantity' => 49,
        ])
            ->assertRedirect()
            ->assertSessionHas('error', 'Minimal pemesanan 50 galon untuk Air Galon.')
            ->assertSessionMissing('cart');

        $this->post(route('user.cart.store'), [
            'product_id' => $product->id,
            'quantity' => 400,
        ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Produk berhasil ditambahkan ke keranjang.')
            ->assertSessionHas('cart', [$product->id => 400]);
    }

    public function test_non_gallon_product_can_be_added_up_to_available_stock_above_100(): void
    {
        $product = $this->createProduct([
            'stock' => 674,
            'min_order' => 10,
        ]);

        $this->post(route('user.cart.store'), [
            'product_id' => $product->id,
            'quantity' => 500,
        ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Produk berhasil ditambahkan ke keranjang.')
            ->assertSessionHas('cart', [$product->id => 500]);
    }

    public function test_case_product_minimum_is_50(): void
    {
        $product = $this->createProduct([
            'unit' => 'dus',
            'stock' => 674,
            'min_order' => 10,
        ]);

        $this->post(route('user.cart.store'), [
            'product_id' => $product->id,
            'quantity' => 49,
        ])
            ->assertRedirect()
            ->assertSessionHas('error', 'Minimal pemesanan 50 dus untuk Produk Uji.')
            ->assertSessionMissing('cart');

        $this->post(route('user.cart.store'), [
            'product_id' => $product->id,
            'quantity' => 50,
        ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Produk berhasil ditambahkan ke keranjang.')
            ->assertSessionHas('cart', [$product->id => 50]);
    }

    public function test_customer_cannot_add_less_than_minimum_order_but_can_top_up_to_the_minimum(): void
    {
        $product = $this->createProduct([
            'stock' => 20,
            'min_order' => 10,
        ]);

        $this->post(route('user.cart.store'), [
            'product_id' => $product->id,
            'quantity' => 9,
        ])
            ->assertRedirect()
            ->assertSessionHas('error', 'Minimal pemesanan 10 unit untuk Produk Uji.')
            ->assertSessionMissing('cart');

        $this->withSession(['cart' => [$product->id => 9]])
            ->post(route('user.cart.store'), [
                'product_id' => $product->id,
                'quantity' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Produk berhasil ditambahkan ke keranjang.')
            ->assertSessionHas('cart', [$product->id => 10]);
    }

    public function test_cart_quantity_cannot_be_updated_below_minimum_order(): void
    {
        $product = $this->createProduct([
            'stock' => 20,
            'min_order' => 10,
        ]);

        $this->withSession(['cart' => [$product->id => 10]])
            ->putJson(route('user.cart.update', $product->id), ['quantity' => 9])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Minimal pemesanan 10 unit untuk Produk Uji.')
            ->assertSessionHas('cart', [$product->id => 10]);
    }

    public function test_cart_quantity_can_be_saved_using_the_browser_form_method_override(): void
    {
        $product = $this->createProduct([
            'price' => 21000,
            'stock' => 10,
        ]);

        $this->withSession(['cart' => [$product->id => 1]])
            ->post(route('user.cart.update', $product->id), [
                '_token' => csrf_token(),
                '_method' => 'PUT',
                'quantity' => 3,
            ], [
                'Accept' => 'application/json',
                'X-Requested-With' => 'XMLHttpRequest',
            ])
            ->assertOk()
            ->assertExactJson([
                'quantity' => 3,
                'cart_count' => 3,
                'unit_price' => 21000,
                'pricing_tier' => 'standard',
                'subtotal' => 63000,
            ])
            ->assertSessionHas('cart', [$product->id => 3]);
    }

    public function test_automatic_cart_quantity_update_reports_stock_errors_as_json(): void
    {
        $product = $this->createProduct(['stock' => 2]);

        $this->withSession(['cart' => [$product->id => 1]])
            ->putJson(route('user.cart.update', $product->id), ['quantity' => 3])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Jumlah produk melebihi stok yang tersedia.')
            ->assertSessionHas('cart', [$product->id => 1]);
    }

    public function test_cart_update_respects_available_stock(): void
    {
        $product = $this->createProduct(['stock' => 5]);

        $this->withSession(['cart' => [$product->id => 1]])
            ->put(route('user.cart.update', $product->id), ['quantity' => 3])
            ->assertSessionHas('cart', [$product->id => 3]);

        $this->put(route('user.cart.update', $product->id), ['quantity' => 6])
            ->assertSessionHas('error', 'Jumlah produk melebihi stok yang tersedia.')
            ->assertSessionHas('cart', [$product->id => 3]);
    }

    public function test_cart_item_can_be_removed(): void
    {
        $product = $this->createProduct();

        $this->withSession(['cart' => [$product->id => 1]])
            ->delete(route('user.cart.destroy', $product->id))
            ->assertSessionHas('cart', []);
    }

    public function test_checkout_is_not_offered_when_cart_quantity_exceeds_stock(): void
    {
        $product = $this->createProduct(['stock' => 1]);

        $this->withSession(['cart' => [$product->id => 2]])
            ->get(route('user.cart.index'))
            ->assertOk()
            ->assertSee('Sesuaikan jumlah setiap produk dengan minimal pemesanan dan stok yang tersedia sebelum checkout.')
            ->assertDontSee('Lanjut ke checkout');
    }

    public function test_checkout_is_not_offered_when_cart_quantity_is_below_minimum_order(): void
    {
        $product = $this->createProduct([
            'stock' => 20,
            'min_order' => 10,
        ]);

        $this->withSession(['cart' => [$product->id => 9]])
            ->get(route('user.cart.index'))
            ->assertOk()
            ->assertSee('Minimal pemesanan 10 unit')
            ->assertSee('Sesuaikan jumlah setiap produk dengan minimal pemesanan dan stok yang tersedia sebelum checkout.')
            ->assertDontSee('Lanjut ke checkout');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createProduct(array $attributes = []): Product
    {
        $category = Category::create([
            'name' => 'Kategori Uji',
            'slug' => 'kategori-uji',
        ]);

        return Product::create(array_merge([
            'category_id' => $category->id,
            'name' => 'Produk Uji',
            'description' => 'Air minum untuk kebutuhan harian.',
            'slug' => 'produk-uji',
            'price' => 18000,
            'stock' => 8,
            'min_order' => 1,
            'unit' => 'unit',
            'is_active' => true,
        ], $attributes));
    }

    private function createGallonProduct(array $attributes = []): Product
    {
        $category = Category::create([
            'name' => 'Air Galon',
            'slug' => 'air-galon',
        ]);

        return Product::create(array_merge([
            'category_id' => $category->id,
            'name' => 'Air Galon',
            'description' => 'Air minum untuk kebutuhan harian.',
            'slug' => 'air-galon',
            'price' => 22000,
            'stock' => 500,
            'min_order' => 10,
            'unit' => 'galon',
            'is_active' => true,
        ], $attributes));
    }
}
