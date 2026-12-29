<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PaymentAccount;
use App\Models\Product;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Role;
use App\Models\User;
use App\Support\StoreSettings;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CommerceFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_storefront_and_root_category_pages_render(): void
    {
        $this->get('/')->assertOk()->assertSee('TBrand');
        $this->get('/ladies-suiting')->assertOk()->assertSee('Ladies Suiting');
    }

    public function test_standard_policy_pages_work_without_seeded_page_records(): void
    {
        \App\Models\Page::query()->delete();

        foreach (['shipping-policy', 'return-exchange-policy', 'privacy-policy', 'terms-conditions'] as $slug) {
            $this->get('/policies/'.$slug)->assertOk()->assertSee('TBrand');
        }
    }

    public function test_admin_can_publish_product_with_required_variant_fields(): void
    {
        Storage::fake('public');
        $admin = $this->owner();

        $this->actingAs($admin)
            ->postJson(route('admin.products.store'), [
                'name' => 'One Minute Product',
                'product_type' => 'variant',
                'status' => 'published',
                'meta_featured' => 1,
                'variants' => [[
                    'color' => 'Default',
                    'sku' => 'TB-ONE-MINUTE',
                    'regular_price' => 1200,
                    'stock' => 1,
                    'enabled' => 1,
                    'image' => UploadedFile::fake()->image('product.jpg'),
                ]],
            ])
            ->assertOk()
            ->assertJsonStructure(['redirect']);

        $this->assertDatabaseHas('products', [
            'name' => 'One Minute Product',
            'status' => 'published',
            'product_type' => 'variant',
            'meta_featured' => true,
            'is_featured' => false,
        ]);
    }

    public function test_admin_can_securely_update_their_profile(): void
    {
        $admin = $this->owner();
        $admin->forceFill(['password' => Hash::make('CurrentPassword!123')])->save();

        $this->actingAs($admin)->put(route('admin.settings.profile.update'), [
            'name' => 'Updated Owner',
            'username' => 'updated.owner',
            'email' => 'owner@example.com',
            'current_password' => 'CurrentPassword!123',
            'password' => 'NewSecurePassword!456',
            'password_confirmation' => 'NewSecurePassword!456',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $admin->refresh();
        $this->assertSame('Updated Owner', $admin->name);
        $this->assertSame('updated.owner', $admin->username);
        $this->assertSame('owner@example.com', $admin->email);
        $this->assertTrue(Hash::check('NewSecurePassword!456', $admin->password));
    }

    public function test_admin_seeder_updates_the_first_admin_credentials(): void
    {
        $admin = $this->owner();
        $admin->forceFill([
            'name' => 'Existing Owner',
            'username' => 'existing-owner',
            'email' => 'existing@example.com',
            'password' => Hash::make('ExistingPassword!123'),
        ])->save();

        $this->seed();

        $admin->refresh();
        $this->assertSame('Store Owner', $admin->name);
        $this->assertSame('admin', $admin->username);
        $this->assertSame('admin@admin.com', $admin->email);
        $this->assertTrue(Hash::check('admin12345678', $admin->password));
    }

    public function test_admin_seeder_can_run_standalone_on_a_fresh_database(): void
    {
        User::query()->delete();
        Role::query()->where('slug', 'owner')->delete();

        $this->seed(AdminUserSeeder::class);

        $owner = Role::query()->where('slug', 'owner')->firstOrFail();
        $admin = User::query()->firstOrFail();

        $this->assertSame($owner->id, $admin->role_id);
        $this->assertSame('admin', $admin->username);
        $this->assertTrue($admin->is_active);
        $this->assertTrue(Hash::check('admin12345678', $admin->password));
    }

    public function test_admin_can_create_product_with_one_variant_and_an_image(): void
    {
        Storage::fake('public');
        $admin = $this->owner();

        $this->actingAs($admin)->post(route('admin.products.store'), [
            'name' => 'Product With Image',
            'product_type' => 'variant',
            'status' => 'published',
            'variants' => [[
                'color' => 'Default',
                'sku' => 'TB-PRODUCT-IMAGE',
                'regular_price' => 4500,
                'stock' => 1,
                'enabled' => 1,
                'image' => UploadedFile::fake()->image('product.jpg', 580, 670),
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $product = Product::query()->where('name', 'Product With Image')->firstOrFail();
        $variant = $product->variants()->firstOrFail();
        Storage::disk('public')->assertExists(str($variant->image)->after('storage/')->toString());
    }

    public function test_admin_can_create_variant_product_and_vendor_codes_are_unique(): void
    {
        Storage::fake('public');
        $admin = $this->owner();

        $response = $this->actingAs($admin)->post(route('admin.products.store'), [
            'name' => 'Colour Test Product',
            'product_type' => 'variant',
            'status' => 'published',
            'vendor_code' => 'VENDOR-MAIN-01',
            'variants' => [[
                'color' => 'Emerald',
                'swatch' => '#0d5d45',
                'size' => 'Medium',
                'sku' => 'TB-COLOUR-EMERALD-M',
                'vendor_code' => 'VENDOR-VARIANT-01',
                'regular_price' => 2500,
                'sale_price' => 2200,
                'stock' => 6,
                'enabled' => 1,
                'image' => UploadedFile::fake()->image('emerald.jpg'),
            ]],
        ]);

        $response->assertSessionHasNoErrors()->assertRedirect();
        $product = Product::query()->where('vendor_code', 'VENDOR-MAIN-01')->firstOrFail();
        $this->assertSame('variant', $product->product_type);
        $this->assertSame(6, $product->stock);
        $this->assertDatabaseHas('product_variants', [
            'product_id' => $product->id,
            'vendor_code' => 'VENDOR-VARIANT-01',
            'sku' => 'TB-COLOUR-EMERALD-M',
            'is_enabled' => true,
        ]);

        $this->actingAs($admin)->post(route('admin.products.store'), [
            'name' => 'Duplicate Vendor Code',
            'product_type' => 'variant',
            'status' => 'draft',
            'vendor_code' => 'VENDOR-VARIANT-01',
            'variants' => [[
                'color' => 'Default',
                'sku' => 'TB-DUPLICATE-CODE',
                'regular_price' => 1000,
                'stock' => 1,
                'image' => UploadedFile::fake()->image('duplicate.jpg'),
            ]],
        ])->assertSessionHasErrors('vendor_code');
    }

    public function test_payment_account_defaults_empty_display_order_to_zero(): void
    {
        $response = $this->actingAs($this->owner())->post(route('admin.payment-accounts.store'), [
            'name' => 'JazzCash Test',
            'type' => 'jazzcash',
            'account_title' => 'Test Account',
            'account_number' => '03000000000',
            'display_order' => '',
            'is_active' => 1,
        ]);

        $response->assertSessionHasNoErrors()->assertRedirect(route('admin.payment-accounts.index'));
        $this->assertDatabaseHas('payment_accounts', ['name' => 'JazzCash Test', 'display_order' => 0]);
    }

    public function test_guest_can_checkout_with_cod(): void
    {
        $product = Product::query()->where('status', 'published')->firstOrFail();

        $this->post(route('cart.add', $product->slug), ['quantity' => 1])->assertRedirect(route('cart.index'));
        $this->post(route('checkout.store'), $this->checkoutPayload())->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('orders', [
            'customer_name' => 'Test Customer',
            'payment_method' => 'cod',
            'payment_status' => 'unpaid',
        ]);
    }

    public function test_manual_payment_upload_is_private_and_pending_verification(): void
    {
        Storage::fake('local');
        $product = Product::query()->where('status', 'published')->firstOrFail();
        $paymentAccount = PaymentAccount::query()->firstOrFail();

        $this->post(route('cart.add', $product->slug), ['quantity' => 1]);
        $this->post(route('checkout.store'), $this->checkoutPayload([
            'payment_method' => 'manual',
            'payment_account_id' => $paymentAccount->id,
            'transaction_reference' => 'TX-123',
            'payment_screenshot' => UploadedFile::fake()->image('proof.jpg'),
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('orders', ['payment_status' => 'verification_pending']);
        $this->assertDatabaseHas('payment_proofs', ['original_name' => 'proof.jpg']);
        $proofPath = Order::query()->latest()->firstOrFail()->proofs()->firstOrFail()->path;
        Storage::disk('local')->assertExists($proofPath);
    }

    public function test_vue_storefront_checkout_creates_a_real_order(): void
    {
        $product = Product::query()->where('status', 'published')->firstOrFail();

        $this->postJson(route('checkout.frontend'), [
            'full_name' => 'Vue Customer',
            'mobile' => '03001112222',
            'email' => null,
            'province' => 'Punjab',
            'city' => 'Lahore',
            'address' => '12 Storefront Street',
            'payment_method' => 'cod',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertOk()->assertJsonStructure(['order_number', 'order_id', 'confirmation_url']);

        $this->assertDatabaseHas('orders', ['customer_name' => 'Vue Customer', 'payment_method' => 'cod']);
    }

    public function test_admin_can_add_and_mark_an_order_deleted(): void
    {
        $product = Product::where('status', 'published')->firstOrFail();
        $this->actingAs($this->owner());
        $this->get(route('admin.orders.index'))->assertOk()->assertSee('Add order');
        $this->post(route('admin.orders.store'), $this->frontendCheckoutPayload($product))
            ->assertSessionHasNoErrors()->assertRedirect();

        $order = Order::latest('id')->firstOrFail();
        $this->assertSame('Order entered by admin.', $order->histories()->firstOrFail()->note);
        $order->update(['status' => 'shipped']);
        $this->get(route('admin.orders.index', ['status' => 'dispatched']))
            ->assertOk()->assertSee($order->order_number)->assertSee('Dispatched');
        $this->patch(route('admin.orders.update', $order), ['status' => 'deleted', 'payment_status' => 'unpaid'])
            ->assertSessionHasNoErrors();
        $this->assertSame('deleted', $order->fresh()->status);
        $this->assertCount(1, $order->items);
        $item = $order->items->first();
        $previousStock = $product->fresh()->stock;
        $replacement = Product::create(['name' => 'Replacement test item', 'status' => 'published', 'product_type' => 'single', 'regular_price' => 1500, 'stock' => 5]);
        $this->patch(route('admin.orders.update', $order), [
            'status' => 'new', 'payment_status' => 'unpaid',
            'item_products' => [$item->id => $replacement->id.':'],
        ])->assertSessionHasNoErrors();
        $this->assertEquals($replacement->id, $item->fresh()->product_id);
        $this->assertEquals($previousStock + $item->quantity, $product->fresh()->stock);
        $this->assertEquals(5 - $item->quantity, $replacement->fresh()->stock);
        $this->assertEquals($order->grand_total, $order->fresh()->grand_total);
    }

    public function test_meta_purchase_uses_saved_order_data_and_is_stable_on_confirmation_refresh(): void
    {
        $product = Product::query()->where('status', 'published')->firstOrFail();
        $response = $this->postJson(route('checkout.frontend'), $this->frontendCheckoutPayload($product, [
            'full_name' => 'Pixel COD Customer',
            'mobile' => '03001112224',
        ]))->assertOk();

        $confirmationUrl = $response->json('confirmation_url');
        $this->get($confirmationUrl)->assertOk()->assertSee('purchase_', false);

        $order = Order::query()->findOrFail($response->json('order_id'));
        $purchaseUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'order-confirmation.purchase', now()->addDays(30), ['order' => $order]
        );
        $first = $this->getJson($purchaseUrl)->assertOk()->assertJsonPath('ready', true);
        $second = $this->getJson($purchaseUrl)->assertOk()->assertJsonPath('ready', true);

        $this->assertSame('purchase_'.$order->order_number, $first->json('purchase.event_id'));
        $this->assertSame($first->json('purchase.event_id'), $second->json('purchase.event_id'));
        $this->assertSame((float) $order->grand_total, (float) $first->json('purchase.value'));
        $this->assertSame('PKR', $first->json('purchase.currency'));
        $this->assertSame((string) $product->id, $first->json('purchase.content_ids.0'));
        $this->assertArrayNotHasKey('customer', $first->json('purchase'));
    }

    public function test_meta_purchase_waits_for_manual_payment_verification_and_failed_checkout_creates_nothing(): void
    {
        $product = Product::query()->where('status', 'published')->firstOrFail();
        $account = PaymentAccount::query()->firstOrFail();
        $response = $this->postJson(route('checkout.frontend'), $this->frontendCheckoutPayload($product, [
            'full_name' => 'Pixel Manual Customer',
            'mobile' => '03001112225',
            'payment_method' => 'manual',
            'payment_account_id' => $account->id,
        ]))->assertOk();
        $order = Order::query()->findOrFail($response->json('order_id'));
        $purchaseUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'order-confirmation.purchase', now()->addDays(30), ['order' => $order]
        );

        $this->getJson($purchaseUrl)->assertOk()->assertJson(['ready' => false, 'purchase' => null]);
        $order->update(['payment_status' => 'verified']);
        $this->getJson($purchaseUrl)->assertOk()->assertJsonPath('ready', true)->assertJsonPath('purchase.currency', 'PKR');

        $orderCount = Order::query()->count();
        $this->postJson(route('checkout.frontend'), ['items' => []])->assertUnprocessable();
        $this->assertSame($orderCount, Order::query()->count());
    }

    public function test_storefront_checkout_accepts_an_out_of_stock_product(): void
    {
        $product = Product::query()->where('status', 'published')->firstOrFail();
        $product->update(['stock' => 0]);

        $this->postJson(route('checkout.frontend'), [
            'full_name' => 'Backorder Customer',
            'mobile' => '03001112223',
            'province' => 'Punjab',
            'city' => 'Lahore',
            'address' => '13 Storefront Street',
            'payment_method' => 'cod',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertOk();

        $this->assertDatabaseHas('orders', ['customer_name' => 'Backorder Customer']);
        $this->assertSame(-1, $product->fresh()->stock);
    }

    public function test_updating_category_pricing_reprices_its_variants(): void
    {
        $product = Product::query()->whereHas('variants')->firstOrFail();
        $category = $product->category;
        $variant = $product->variants()->firstOrFail();
        $variant->update(['cost_price' => 100, 'regular_price' => 100, 'sale_price' => null]);

        $this->actingAs($this->owner())->put(route('admin.categories.update', $category), [
            'name' => $category->name,
            'slug' => $category->slug,
            'group_name' => $category->group_name,
            'display_order' => $category->display_order,
            'margin_type' => 'flat',
            'margin_value' => 100,
            'discount_type' => 'percentage',
            'discount_value' => 0,
            'is_active' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('product_variants', ['id' => $variant->id, 'regular_price' => 200, 'sale_price' => 200]);
    }

    public function test_admin_can_delete_unused_products_and_categories(): void
    {
        $admin = $this->owner();
        $category = Category::query()->create(['name' => 'Temporary Category', 'slug' => 'temporary-category']);
        $product = Product::query()->create(['name' => 'Temporary Product', 'regular_price' => 100, 'stock' => 0, 'status' => 'draft']);

        $this->actingAs($admin)->delete(route('admin.products.destroy', $product))->assertSessionHasNoErrors();
        $this->actingAs($admin)->delete(route('admin.categories.destroy', $category))->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }

    public function test_admin_cannot_delete_a_category_that_is_in_use(): void
    {
        $admin = $this->owner();
        $product = Product::query()->whereNotNull('category_id')->firstOrFail();

        $this->actingAs($admin)->delete(route('admin.categories.destroy', $product->category_id))->assertSessionHasErrors('delete');
        $this->assertDatabaseHas('categories', ['id' => $product->category_id]);
    }

    public function test_admin_can_delete_a_collection_without_deleting_its_products(): void
    {
        $admin = $this->owner();
        $product = Product::query()->firstOrFail();
        $collection = Collection::query()->create(['name' => 'Temporary Collection', 'slug' => 'temporary-collection']);
        $collection->products()->attach($product);

        $this->actingAs($admin)->delete(route('admin.collections.destroy', $collection))->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('collections', ['id' => $collection->id]);
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_selected_category_can_be_the_root_page_while_super_store_remains_available(): void
    {
        $category = Category::query()->firstOrFail();
        StoreSettings::put('show_super_store', true, 'homepage', 'boolean');
        StoreSettings::put('homepage_category_slug', $category->slug, 'homepage');

        $this->get('/')->assertOk()->assertSee($category->name);
        $this->get('/super-store')->assertOk()->assertSee('Super Store');
    }

    public function test_super_store_can_be_disabled_for_a_single_category_store(): void
    {
        $category = Category::query()->firstOrFail();
        Category::query()->whereKeyNot($category->id)->update(['is_active' => false]);
        StoreSettings::put('show_super_store', false, 'homepage', 'boolean');
        StoreSettings::put('homepage_category_slug', null, 'homepage');

        $this->get('/')->assertOk()->assertSee($category->name);
        $this->get('/super-store')->assertNotFound();
    }

    private function checkoutPayload(array $overrides = []): array
    {
        return array_replace([
            'full_name' => 'Test Customer',
            'mobile' => '03000000000',
            'secondary_mobile' => '',
            'email' => 'customer@example.com',
            'province' => 'Punjab',
            'city' => 'Lahore',
            'address' => 'Street 1, Test Area',
            'landmark' => '',
            'notes' => '',
            'payment_method' => 'cod',
        ], $overrides);
    }

    private function frontendCheckoutPayload(Product $product, array $overrides = []): array
    {
        return array_replace([
            'full_name' => 'Frontend Customer',
            'mobile' => '03001112226',
            'email' => null,
            'province' => 'Punjab',
            'city' => 'Lahore',
            'address' => '14 Storefront Street',
            'payment_method' => 'cod',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], $overrides);
    }

    private function owner(): User
    {
        return User::query()->whereHas('role', fn ($query) => $query->where('slug', 'owner'))->firstOrFail();
    }
}
