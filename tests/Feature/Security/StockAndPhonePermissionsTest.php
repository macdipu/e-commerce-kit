<?php

use App\Domain\Access\Models\AuditLog;
use App\Domain\Access\Permission as P;
use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Models\District;
use App\Domain\Support\Phone;
use App\Livewire\Admin\Orders\Create as OrderCreate;
use App\Livewire\Admin\Orders\Edit as OrderEdit;
use App\Livewire\Admin\Products\Form as ProductForm;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->dhakaId = District::query()->where('name', 'Dhaka')->value('id');

    $this->honey = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->honey->forceFill(['stock' => 10])->save();

    $this->order = app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 2]],
        name: 'Edit Customer', phone: '01712345679', address: 'Old address',
        districtId: $this->dhakaId, thanaId: null,
    ));
    // Two units are in the order above, so eight are left.
    $this->stockLeft = 8;
});

/*
| Product form: stock changes need the "Adjust stock" permission (inventory.manage).
*/

it('ignores the stock typed by staff who may edit products but not adjust stock', function () {
    $editor = tap(staff())->givePermissionTo(P::EditProducts->value);

    Livewire::actingAs($editor)->test(ProductForm::class, ['product' => $this->honey->fresh()])
        ->assertSee('stock is not changed from here')
        ->set('name', 'Sundarban Honey')
        ->set('stock', '9999')
        ->call('save')
        ->assertHasNoErrors();

    $product = $this->honey->fresh();
    expect($product->name)->toBe('Sundarban Honey')
        ->and($product->stock)->toBe($this->stockLeft);
    $this->assertDatabaseMissing('inventory_movements', ['product_id' => $product->id, 'reason' => 'manual']);
});

it('does not even check the stock value of staff who cannot adjust stock', function () {
    $editor = tap(staff())->givePermissionTo(P::EditProducts->value);

    Livewire::actingAs($editor)->test(ProductForm::class, ['product' => $this->honey->fresh()])
        ->set('stock', '-5000000')
        ->call('save')
        ->assertHasNoErrors();

    expect($this->honey->fresh()->stock)->toBe($this->stockLeft);
});

it('starts a new product at zero stock for staff who cannot adjust stock', function () {
    $creator = tap(staff())->givePermissionTo(P::CreateProducts->value);

    Livewire::actingAs($creator)->test(ProductForm::class)
        ->set('name', 'Mustard Oil')
        ->set('price', '850')
        ->set('stock', '500')
        ->call('save')
        ->assertHasNoErrors();

    expect(Product::query()->where('name', 'Mustard Oil')->firstOrFail()->stock)->toBe(0);
});

it('lets staff with the adjust stock permission set stock from the product form', function () {
    Livewire::actingAs(staff(Role::Manager))->test(ProductForm::class, ['product' => $this->honey->fresh()])
        ->assertDontSee('stock is not changed from here')
        ->set('stock', '25')
        ->call('save')
        ->assertHasNoErrors();

    expect($this->honey->fresh()->stock)->toBe(25);
});

it('keeps the stock of existing variations and starts new ones at zero without the permission', function () {
    // A manager builds the product with stock for two sizes.
    Livewire::actingAs(staff(Role::Manager))->test(ProductForm::class)
        ->set('type', 'variable')
        ->set('name', 'Ghee Jar')
        ->set('price', '100')
        ->set('options', [['name' => 'Size', 'values' => 'S, M']])
        ->call('generateVariants')
        ->assertCount('variants', 2)
        ->set('variants.0.stock', '5')
        ->set('variants.1.stock', '7')
        ->call('save')
        ->assertHasNoErrors();

    $product = Product::query()->where('name', 'Ghee Jar')->firstOrFail();
    expect($product->variants()->orderBy('position')->pluck('stock', 'title')->map(fn ($s) => (int) $s)->all())->toBe(['S' => 5, 'M' => 7]);

    // An editor without "Adjust stock" changes the numbers and adds a size.
    $editor = tap(staff())->givePermissionTo(P::EditProducts->value);
    Livewire::actingAs($editor)->test(ProductForm::class, ['product' => $product->fresh()])
        ->assertCount('variants', 2)
        ->set('variants.0.stock', '999')
        ->set('variants.1.stock', '0')
        ->set('options', [['name' => 'Size', 'values' => 'S, M, L']])
        ->call('generateVariants')
        ->assertCount('variants', 3)
        ->set('variants.2.stock', '50')
        ->call('save')
        ->assertHasNoErrors();

    expect($product->variants()->orderBy('position')->pluck('stock', 'title')->map(fn ($s) => (int) $s)->all())->toBe(['S' => 5, 'M' => 7, 'L' => 0])
        ->and($product->fresh()->stock)->toBe(12);
});

it('does not take the stock of another product through a borrowed variation id', function () {
    Livewire::actingAs(staff(Role::Manager))->test(ProductForm::class)
        ->set('type', 'variable')->set('name', 'Ghee Jar')->set('price', '100')
        ->set('options', [['name' => 'Size', 'values' => 'S']])
        ->call('generateVariants')
        ->set('variants.0.stock', '40')
        ->call('save')
        ->assertHasNoErrors();
    $otherVariantId = Product::query()->where('name', 'Ghee Jar')->firstOrFail()->variants()->value('id');

    $creator = tap(staff())->givePermissionTo(P::CreateProducts->value);
    Livewire::actingAs($creator)->test(ProductForm::class)
        ->set('type', 'variable')->set('name', 'Oil Bottle')->set('price', '100')
        ->set('options', [['name' => 'Size', 'values' => '1L']])
        ->call('generateVariants')
        ->set('variants.0.id', $otherVariantId)
        ->set('variants.0.stock', '40')
        ->call('save')
        ->assertHasNoErrors();

    expect((int) Product::query()->where('name', 'Oil Bottle')->firstOrFail()->variants()->value('stock'))->toBe(0);
});

/*
| Order edit page: the full phone number is only for staff who may see it.
*/

it('does not send the full phone number to staff who may not see it', function () {
    $editor = tap(staff())->givePermissionTo(P::EditOrders->value);

    Livewire::actingAs($editor)->test(OrderEdit::class, ['order' => $this->order])
        ->assertSet('phone', '')
        ->assertSee(Phone::mask('01712345679'))
        ->assertDontSee('01712345679');
});

it('shows the full phone number to staff with the view phone permission', function () {
    Livewire::actingAs(staff(Role::Sales))->test(OrderEdit::class, ['order' => $this->order])
        ->assertSet('phone', '01712345679');
});

it('keeps the saved number when the phone box is left empty', function () {
    $editor = tap(staff())->givePermissionTo(P::EditOrders->value);
    $customerId = $this->order->fresh()->customer_id;

    Livewire::actingAs($editor)->test(OrderEdit::class, ['order' => $this->order])
        ->set('address', 'New address, Road 5')
        ->call('save')
        ->assertHasNoErrors();

    $order = $this->order->fresh();
    expect($order->shipping_phone)->toBe('01712345679')
        ->and($order->shipping_address)->toBe('New address, Road 5')
        ->and($order->customer_id)->toBe($customerId);
});

it('replaces the number when staff without the view permission type a new one', function () {
    $editor = tap(staff())->givePermissionTo(P::EditOrders->value);

    Livewire::actingAs($editor)->test(OrderEdit::class, ['order' => $this->order])
        ->set('phone', '+880 1812-345678')
        ->call('save')
        ->assertHasNoErrors();

    expect($this->order->fresh()->shipping_phone)->toBe('01812345678');
});

it('still checks a newly typed number, and needs one from staff who can see it', function () {
    $editor = tap(staff())->givePermissionTo(P::EditOrders->value);

    Livewire::actingAs($editor)->test(OrderEdit::class, ['order' => $this->order])
        ->set('phone', '12345')
        ->call('save')
        ->assertHasErrors('phone');

    // Staff who see the full number cannot blank it.
    Livewire::actingAs(staff(Role::Sales))->test(OrderEdit::class, ['order' => $this->order])
        ->set('phone', '')
        ->call('save')
        ->assertHasErrors('phone');

    expect($this->order->fresh()->shipping_phone)->toBe('01712345679');
});

it('writes masked phone numbers to the order edit audit entry', function () {
    Livewire::actingAs(staff(Role::Sales))->test(OrderEdit::class, ['order' => $this->order])
        ->set('phone', '01812345678')
        ->call('save')
        ->assertHasNoErrors();

    $entry = AuditLog::query()->where('action', 'order.edited')->latest('id')->firstOrFail();

    expect($entry->old_values['phone'])->toBe(Phone::mask('01712345679'))
        ->and($entry->new_values['phone'])->toBe(Phone::mask('01812345678'))
        ->and(json_encode($entry->old_values))->not->toContain('01712345679')
        ->and(json_encode($entry->new_values))->not->toContain('01812345678');
    // The order history still says that the phone changed.
    expect($this->order->history()->reorder()->latest('id')->first()->note)->toContain('phone changed');
});

/*
| New phone order started from an incomplete checkout.
*/

/** An incomplete checkout with one honey in it. */
function securityTestLead(): CheckoutSession
{
    $lead = (new CheckoutSession)->forceFill([
        'uuid' => (string) Str::uuid(),
        'phone' => '01912345670',
        'name' => 'Lead Customer',
        'address' => 'House 9, Road 4',
        'district_id' => test()->dhakaId,
        'items' => [['product_id' => test()->honey->id, 'variant_id' => null, 'quantity' => 1]],
        'status' => 'started',
        'subtotal' => 50000,
    ]);
    $lead->save();

    return $lead;
}

it('keeps the checkout number on the server for staff who may not see full numbers', function () {
    $lead = securityTestLead();
    $staff = tap(staff())->givePermissionTo([P::CreateOrders->value, P::ManageIncompleteCheckouts->value]);

    $page = Livewire::actingAs($staff)->withQueryParams(['checkout' => $lead->uuid])->test(OrderCreate::class)
        ->assertSet('phone', '')
        ->assertSet('name', 'Lead Customer')
        ->assertSet('prefillCheckout', $lead->uuid)
        ->assertSee(Phone::mask('01912345670'))
        ->assertDontSee('01912345670');

    // Saving with the box left empty uses the number kept on the server.
    $page->call('save')->assertHasNoErrors();

    $order = Order::query()->where('shipping_name', 'Lead Customer')->firstOrFail();
    expect($order->shipping_phone)->toBe('01912345670')
        ->and($order->created_by)->toBe($staff->id);
});

it('uses a newly typed number instead of the checkout number', function () {
    $lead = securityTestLead();
    $staff = tap(staff())->givePermissionTo([P::CreateOrders->value, P::ManageIncompleteCheckouts->value]);

    Livewire::actingAs($staff)->withQueryParams(['checkout' => $lead->uuid])->test(OrderCreate::class)
        ->set('phone', '01812345671')
        ->call('save')
        ->assertHasNoErrors();

    expect(Order::query()->where('shipping_name', 'Lead Customer')->firstOrFail()->shipping_phone)->toBe('01812345671');
});

it('prefills the full checkout number for staff who may see it', function () {
    $lead = securityTestLead();

    Livewire::actingAs(staff(Role::Sales))->withQueryParams(['checkout' => $lead->uuid])->test(OrderCreate::class)
        ->assertSet('phone', '01912345670')
        ->assertSet('prefillCheckout', null);
});

it('does not let the browser point the order at another checkout', function () {
    $lead = securityTestLead();
    $staff = tap(staff())->givePermissionTo([P::CreateOrders->value, P::ManageIncompleteCheckouts->value]);

    $page = Livewire::actingAs($staff)->test(OrderCreate::class);

    expect(fn () => $page->set('prefillCheckout', $lead->uuid))->toThrow(CannotUpdateLockedPropertyException::class);
});

it('still needs a phone number for a phone order that did not start from a checkout', function () {
    $staff = tap(staff())->givePermissionTo(P::CreateOrders->value);

    Livewire::actingAs($staff)->test(OrderCreate::class)
        ->call('addItem', $this->honey->id)
        ->set('name', 'Phone Buyer')
        ->set('address', 'Road 3')
        ->set('districtId', $this->dhakaId)
        ->call('save')
        ->assertHasErrors('phone');

    expect(Order::query()->where('shipping_name', 'Phone Buyer')->exists())->toBeFalse();
});
