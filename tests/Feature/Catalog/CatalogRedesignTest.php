<?php

use App\Domain\Access\Models\AuditLog;
use App\Domain\Access\Permission;
use App\Domain\Access\Permission as P;
use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Models\Order;
use App\Livewire\Admin\Categories\Index as Categories;
use App\Livewire\Admin\Products\Form;
use App\Livewire\Admin\Products\Index;
use App\Models\User;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

if (! function_exists('downloadedCsv')) {
    function downloadedCsv(Testable $component): string
    {
        return (string) base64_decode((string) data_get($component->effects, 'download.content'));
    }
}

if (! function_exists('staffWith')) {
    /** Staff with exactly these permissions (no built-in role). */
    function staffWith(Permission ...$permissions): User
    {
        $user = staff();
        $user->givePermissionTo(array_map(fn ($p) => $p->value, $permissions));

        return $user;
    }
}

function catProduct(string $name, array $attributes = [], int $stock = 20): Product
{
    $p = Product::query()->create([
        'type' => 'simple', 'name' => $name, 'slug' => Str::slug($name).'-'.Str::random(4), 'price' => 50000,
        'status' => 'active', 'published_at' => now()->subDay(), 'low_stock_threshold' => 5, ...$attributes,
    ]);
    $p->forceFill(['stock' => $stock])->save();

    return $p;
}

/** A real order (with one item) in the given status. */
function catOrder(Product $product, int $quantity, string $status): Order
{
    $customer = Customer::query()->firstOrCreate(['phone' => '01711000999'], ['name' => 'Buyer']);
    $order = Order::query()->forceCreate([
        'customer_id' => $customer->id, 'order_number' => 'HS-'.Str::upper(Str::random(8)), 'tracking_key' => Str::random(20),
        'checkout_token' => (string) Str::uuid(), 'status' => $status, 'subtotal' => 50000 * $quantity, 'total' => 50000 * $quantity,
        'shipping_name' => 'Buyer', 'shipping_phone' => '01711000999', 'shipping_address' => 'House 4, Road 2',
        'district_name' => 'Dhaka', 'thana_name' => 'Mirpur', 'placed_at' => now(),
    ]);
    $order->items()->forceCreate(['product_id' => $product->id, 'name' => $product->name, 'unit_price' => 50000, 'quantity' => $quantity, 'line_total' => 50000 * $quantity]);

    return $order;
}

// ---- Products list ------------------------------------------------------------

it('counts and filters the product tabs, and ?tab=low lists low stock only', function () {
    catProduct('Plenty Panjabi', stock: 40);
    catProduct('Few Wallets', stock: 3);
    catProduct('Gone Bottle', stock: 0);
    catProduct('Draft Lamp', ['status' => 'draft'], 10);
    catProduct('Preorder Phone', ['preorder_mode' => 'preorder'], 0); // sold without stock: not "out"
    catProduct('Untracked Ebook', ['track_stock' => false], 0);

    $page = Livewire::actingAs(staff(Role::Manager))->withQueryParams(['tab' => 'low'])->test(Index::class)
        ->assertSet('tab', 'low')
        ->assertSee('Few Wallets')->assertDontSee('Plenty Panjabi')->assertDontSee('Gone Bottle');

    expect($page->viewData('counts'))->toMatchArray(['all' => 6, 'active' => 5, 'low' => 1, 'out' => 1, 'draft' => 1]);

    $page->call('setTab', 'out')->assertSee('Gone Bottle')->assertDontSee('Preorder Phone')->assertDontSee('Few Wallets')
        ->call('setTab', 'draft')->assertSee('Draft Lamp')->assertDontSee('Plenty Panjabi');
});

it('filters by category and sorts the list', function () {
    $men = Category::query()->create(['name' => 'Men', 'slug' => 'men']);
    $cheap = catProduct('Aaa Cheap Cap', ['price' => 10000]);
    catProduct('Zzz Dear Watch', ['price' => 900000]);
    $cheap->categories()->attach($men);

    Livewire::actingAs(staff(Role::Manager))->test(Index::class)
        ->set('sort', 'price_high')->assertSeeInOrder(['Zzz Dear Watch', 'Aaa Cheap Cap'])
        ->set('sort', 'name')->assertSeeInOrder(['Aaa Cheap Cap', 'Zzz Dear Watch'])
        ->set('sort', 'not-a-sort')->assertSet('sort', 'newest')
        ->set('category', (string) $men->id)->assertSee('Aaa Cheap Cap')->assertDontSee('Zzz Dear Watch');
});

it('shows units sold from real orders only, and sorts by best selling', function () {
    $panjabi = catProduct('Panjabi Seller');
    $wallet = catProduct('Wallet Seller');
    catOrder($panjabi, 2, 'pending');
    catOrder($panjabi, 3, 'delivered');
    catOrder($panjabi, 7, 'cancelled');  // void: not counted
    catOrder($panjabi, 4, 'returned');   // void: not counted
    catOrder($wallet, 1, 'confirmed');

    $sold = Product::query()->withSoldUnits()->pluck('sold_units', 'id');
    expect((int) $sold[$panjabi->id])->toBe(5)->and((int) $sold[$wallet->id])->toBe(1);

    Livewire::actingAs(staff(Role::Manager))->test(Index::class)
        ->set('sort', 'best_selling')->assertSeeInOrder(['Panjabi Seller', 'Wallet Seller']);
});

it('shows or hides a product from the list switch, with an audit entry', function () {
    $product = catProduct('Switch Shirt');

    Livewire::actingAs(staff(Role::Manager))->test(Index::class)->call('toggleVisible', $product->id)->assertHasNoErrors();
    expect($product->fresh()->status->value)->toBe('draft');
    $this->assertDatabaseHas('audit_logs', ['action' => 'product.visibility_changed', 'auditable_id' => $product->id]);

    Livewire::actingAs(staff(Role::Manager))->test(Index::class)->call('toggleVisible', $product->id);
    expect($product->fresh()->status->value)->toBe('active');
});

it('does not let staff without the edit permission flip the switch', function () {
    $product = catProduct('Locked Shirt');

    Livewire::actingAs(staffWith(P::ManageProducts))->test(Index::class)->call('toggleVisible', $product->id)->assertForbidden();
    expect($product->fresh()->status->value)->toBe('active');
});

it('exports products only with the export permission and logs it', function () {
    catProduct('Jamdani Saree', ['brand' => 'Aarong']);
    catProduct('=HYPERLINK("x")');

    Livewire::actingAs(staffWith(P::ManageProducts))->test(Index::class)->assertDontSee('Export')->call('export')->assertForbidden();

    $download = Livewire::actingAs(staff(Role::Manager))->test(Index::class)->call('export')->assertFileDownloaded();
    $csv = downloadedCsv($download);
    expect($csv)->toContain('Jamdani Saree')->toContain('Aarong')->toContain('500.00')->toContain("'=HYPERLINK")
        ->and(AuditLog::query()->where('action', 'products.exported')->exists())->toBeTrue();
});

// ---- Product form ---------------------------------------------------------------

it('saves brand, tags and a fixed delivery charge from the form', function () {
    Livewire::actingAs(staff(Role::Manager))->test(Form::class)
        ->set('name', 'Navy Panjabi')->set('brand', 'Deshi Tant')->set('price', '1,250')->set('stock', '5')
        ->set('tags', 'panjabi, eid, Panjabi')
        ->set('deliveryChargeMode', 'fixed')->set('deliveryCharge', '')
        ->call('publish')->assertHasErrors('deliveryCharge')
        ->set('deliveryCharge', '80')
        ->call('publish')->assertHasNoErrors();

    $product = Product::query()->where('name', 'Navy Panjabi')->firstOrFail();
    expect($product->brand)->toBe('Deshi Tant')
        ->and($product->status->value)->toBe('active')
        ->and($product->delivery_charge_mode)->toBe('fixed')
        ->and($product->delivery_charge)->toBe(8000)
        ->and($product->tags->pluck('name')->all())->toBe(['panjabi', 'eid']);

    // Back to the shop default: the fixed amount is cleared.
    Livewire::actingAs(staff(Role::Manager))->test(Form::class, ['product' => $product])
        ->assertSet('deliveryCharge', '80')
        ->set('deliveryChargeMode', 'default')->call('save')->assertHasNoErrors();
    expect($product->fresh()->delivery_charge)->toBeNull();
});

it('refuses more than ten tags and unknown delivery modes', function () {
    Livewire::actingAs(staff(Role::Manager))->test(Form::class)
        ->set('name', 'Tag Heavy')->set('price', '100')
        ->set('tags', implode(', ', range(1, 11)))
        ->set('deliveryChargeMode', 'teleport')
        ->call('save')->assertHasErrors(['tags', 'deliveryChargeMode']);
});

it('saves as draft or publishes from the form buttons', function () {
    Livewire::actingAs(staff(Role::Manager))->test(Form::class)
        ->set('name', 'Draft Kurti')->set('price', '900')->set('status', 'active')
        ->call('saveDraft')->assertHasNoErrors();
    $product = Product::query()->where('name', 'Draft Kurti')->firstOrFail();
    expect($product->status->value)->toBe('draft')->and($product->published_at)->toBeNull();

    Livewire::actingAs(staff(Role::Manager))->test(Form::class, ['product' => $product])->call('publish')->assertHasNoErrors();
    expect($product->fresh()->status->value)->toBe('active')->and($product->fresh()->published_at)->not->toBeNull();
});

it('works out how complete a product is', function () {
    $category = Category::query()->create(['name' => 'Men', 'slug' => 'men']);

    $form = Livewire::actingAs(staff(Role::Manager))->test(Form::class)->set('name', 'Half Done')->set('price', '500');
    expect($form->instance()->completion()['percent'])->toBe(29) // title + price of 7 steps
        ->and($form->instance()->completion()['missing'])->toContain('Photo', 'Category', 'Description');

    $form->set('categoryIds', [$category->id])->set('shortDescription', 'Soft cotton')->set('stock', '4')->set('tags', 'cotton');
    expect($form->instance()->completion()['percent'])->toBe(86)
        ->and($form->instance()->completion()['missing'])->toBe(['Photo']);
});

it('still needs the create permission to save as draft', function () {
    Livewire::actingAs(staffWith(P::ManageProducts))->test(Form::class)->assertForbidden();
});

// ---- Categories ---------------------------------------------------------------

it('shows categories as cards with sub-category and product counts, search and sort', function () {
    $men = Category::query()->create(['name' => 'Men', 'slug' => 'men']);
    Category::query()->create(['name' => 'Panjabi', 'slug' => 'panjabi', 'parent_id' => $men->id]);
    Category::query()->create(['name' => 'Shirts', 'slug' => 'shirts', 'parent_id' => $men->id]);
    $kids = Category::query()->create(['name' => 'Kids', 'slug' => 'kids']);
    catProduct('Kid Cap')->categories()->attach($kids);
    catProduct('Kid Shoe')->categories()->attach($kids);

    Livewire::actingAs(staff(Role::Manager))->test(Categories::class)
        ->assertSee('2 sub-categories · 0 products')
        ->assertSee('0 sub-categories · 2 products')
        ->assertSee('In Men')
        ->set('sort', 'products')->assertSeeInOrder(['Kids', 'Men'])
        ->set('search', 'pan')->assertSee('Panjabi')->assertDontSee('Kids');
});

it('adds and edits a category in the modal', function () {
    $page = Livewire::actingAs(staff(Role::Manager))->test(Categories::class)
        ->call('create')->assertSet('editing', true)
        ->set('name', 'Home decor')->call('save')->assertHasNoErrors()->assertSet('editing', false);

    $category = Category::query()->where('name', 'Home decor')->firstOrFail();
    $page->call('edit', $category->id)->assertSet('name', 'Home decor')
        ->set('name', 'Home & decor')->call('save')->assertHasNoErrors();
    expect($category->fresh()->name)->toBe('Home & decor');
});

it('exports categories only with the export permission and logs it', function () {
    $men = Category::query()->create(['name' => 'Men', 'slug' => 'men']);
    Category::query()->create(['name' => 'Panjabi', 'slug' => 'panjabi', 'parent_id' => $men->id]);

    Livewire::actingAs(staffWith(P::ManageCategories))->test(Categories::class)->assertDontSee('Export list')->call('export')->assertForbidden();

    $csv = downloadedCsv(Livewire::actingAs(staff(Role::Manager))->test(Categories::class)->call('export')->assertFileDownloaded());
    expect($csv)->toContain('Panjabi,Men')->toContain('/category/men')
        ->and(AuditLog::query()->where('action', 'categories.exported')->exists())->toBeTrue();
});
