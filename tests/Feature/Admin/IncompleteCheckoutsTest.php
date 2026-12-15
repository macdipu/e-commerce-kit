<?php

use App\Domain\Access\Models\AuditLog;
use App\Domain\Access\Permission;
use App\Domain\Access\Permission as P;
use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutRecovery;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Customers\Models\Customer;
use App\Domain\Messaging\Contracts\SmsGateway;
use App\Domain\Messaging\Gateways\MockSmsGateway;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Customers\Show;
use App\Livewire\Admin\Orders\Create;
use App\Livewire\Admin\Orders\Index;
use App\Models\User;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

if (! function_exists('downloadedCsv')) {
    /** CSV text of a Livewire download. */
    function downloadedCsv(object $component): string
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

function leadSession(array $attributes = []): CheckoutSession
{
    $s = (new CheckoutSession)->forceFill([
        'uuid' => (string) Str::uuid(), 'phone' => '01811445566', 'status' => 'started', 'subtotal' => 245000,
        'items' => [['product_id' => 1, 'name' => 'Cotton panjabi', 'quantity' => 2, 'unit_price' => 122500]],
        ...$attributes,
    ]);
    $s->save();
    if (isset($attributes['updated_at']) || isset($attributes['created_at'])) {
        CheckoutSession::query()->whereKey($s->id)->toBase()->update(array_intersect_key($attributes, array_flip(['updated_at', 'created_at'])));
    }

    return $s->fresh();
}

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->dhaka = District::query()->where('name', 'Dhaka')->value('id');
});

it('works out where the customer stopped from what they typed', function () {
    $cart = leadSession(['phone' => '01711000001']);
    $address = leadSession(['phone' => '01711000002', 'name' => 'Sohel Rana']);
    $payment = leadSession(['phone' => '01711000003', 'name' => 'Tania Akter', 'address' => 'House 1', 'district_id' => $this->dhaka]);
    $ordered = leadSession(['phone' => '01711000004', 'status' => 'converted']);

    expect($cart->stoppedAt())->toBe('cart')->and($address->stoppedAt())->toBe('address')
        ->and($payment->stoppedAt())->toBe('payment')->and($payment->stoppedAtLabel())->toBe('Payment step')
        ->and($ordered->stoppedAt())->toBe('ordered')
        ->and(CheckoutSession::query()->stoppedAt('payment')->pluck('id')->all())->toBe([$payment->id])
        ->and(CheckoutSession::query()->stoppedAt('address')->pluck('id')->all())->toBe([$address->id])
        ->and(CheckoutSession::query()->stoppedAt('cart')->pluck('id')->all())->toBe([$cart->id]);

    Livewire::actingAs(staff(Role::Sales))->withQueryParams(['status' => 'incomplete'])->test(Index::class)
        ->assertSee('Payment step')->assertSee('Address step')->assertSee('Cart only')
        ->set('step', 'payment')->assertSee('Tania Akter')->assertDontSee('Sohel Rana');
});

it('counts an order as recovered only when it came after the customer left the checkout', function () {
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Oil', 'slug' => 'oil', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $product->forceFill(['stock' => 20])->save();
    $order = fn (string $phone, ?string $cartToken) => app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: [['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Arif Hossain', phone: $phone, address: 'House 1', districtId: $this->dhaka, thanaId: null, cartToken: $cartToken,
    ));

    // Finished in one go: converted, not recovered.
    $quick = leadSession(['phone' => '01711556677', 'cart_token' => 'tok-1']);
    $order('01711556677', 'tok-1');
    // Left for hours, then came back: recovered.
    $back = leadSession(['phone' => '01611998877', 'cart_token' => 'tok-2', 'updated_at' => now()->subHours(5)]);
    $o2 = $order('01611998877', 'tok-2');
    // Staff called them, then they ordered: recovered (contacted checkouts now convert too).
    $called = leadSession(['phone' => '01911223300', 'cart_token' => 'tok-3', 'status' => 'contacted']);
    $order('01911223300', 'tok-3');
    // Still open and left: counts against the rate.
    leadSession(['phone' => '01511334455', 'status' => 'abandoned', 'subtotal' => 85000, 'updated_at' => now()->subHours(3)]);

    expect($quick->fresh()->status)->toBe('converted')->and($quick->fresh()->recovered_at)->toBeNull()
        ->and($back->fresh()->recovered_at)->not->toBeNull()->and($back->fresh()->order_id)->toBe($o2->id)
        ->and($called->fresh()->status)->toBe('converted')->and($called->fresh()->recovered_at)->not->toBeNull();

    $stats = app(CheckoutRecovery::class)->stats();
    expect($stats['recovered_week'])->toBe(2)
        ->and($stats['recovered_week_value'])->toBe($o2->total * 2)
        ->and($stats['recovery_rate'])->toBe(67);

    Livewire::actingAs(staff(Role::Sales))->withQueryParams(['status' => 'incomplete'])->test(Index::class)
        ->set('step', 'recovered')->assertSee('Recovered')->assertSee('Order #'.$o2->order_number)->assertSee('67% recovered in 30 days');
});

it('shows abandoned today with the cart value and filters by date', function () {
    leadSession(['phone' => '01711000001', 'name' => 'Today Tania', 'subtotal' => 245000]);
    leadSession(['phone' => '01711000002', 'name' => 'Today Sohel', 'subtotal' => 125000, 'status' => 'abandoned']);
    leadSession(['phone' => '01711000003', 'name' => 'Old Arif', 'subtotal' => 85000, 'status' => 'abandoned', 'updated_at' => now()->subDays(10)]);

    $stats = app(CheckoutRecovery::class)->stats();
    expect($stats['abandoned_today'])->toBe(2)->and($stats['abandoned_today_value'])->toBe(370000);

    Livewire::actingAs(staff(Role::Sales))->withQueryParams(['status' => 'incomplete'])->test(Index::class)
        ->assertSee('2 left today (৳3,700)')->assertSee('Old Arif')
        ->set('range', '7d')->assertSee('Today Tania')->assertDontSee('Old Arif')
        ->set('search', 'sohel')->assertSee('Today Sohel')->assertDontSee('Today Tania');
});

it('texts a customer from an incomplete checkout and marks it contacted', function () {
    $sms = new MockSmsGateway;
    app()->instance(SmsGateway::class, $sms);
    $lead = leadSession(['name' => 'Tania Akter']);
    $staff = staff(Role::Sales);

    Livewire::actingAs($staff)->withQueryParams(['status' => 'incomplete'])->test(Index::class)
        ->call('openSms', 'checkout', $lead->id)->assertSet('smsText', fn ($t) => str_contains($t, 'Tania Akter'))
        ->call('sendSms')->assertHasNoErrors()->assertDispatched('hs-toast');

    expect($sms->sent[0]['phone'])->toBe('01811445566')
        ->and($lead->fresh()->status)->toBe('contacted')->and($lead->fresh()->contacted_by)->toBe($staff->id)
        ->and(AuditLog::query()->where('action', 'customer.sms_sent')->value('new_values'))->toMatchArray(['context' => 'checkout']);
});

it('never lets a user without the checkouts permission text a checkout', function () {
    app()->instance(SmsGateway::class, $sms = new MockSmsGateway);
    $lead = leadSession();

    // Support can open orders but not unfinished checkouts: no tab, no rows, no buttons.
    Livewire::actingAs(staff(Role::Support))->withQueryParams(['status' => 'incomplete'])->test(Index::class)
        ->assertDontSee('>Incomplete <', false)->assertDontSee('No name yet')
        ->call('openSms', 'checkout', $lead->id)->assertForbidden();
    Livewire::actingAs(staff(Role::Support))->test(Index::class)->call('leadDeclined', $lead->id)->assertForbidden();
    expect($lead->fresh()->status)->toBe('started');
    Livewire::actingAs(staffWith(P::ManageCustomers))->test(Show::class, ['customer' => Customer::query()->create(['phone' => '01700000000'])])
        ->call('openSms', 'checkout', $lead->id)->assertForbidden();
    expect($sms->sent)->toBe([]);
});

it('exports incomplete checkouts with the export permission and an audit entry', function () {
    leadSession(['name' => 'Tania Akter', 'address' => 'House 1', 'district_id' => $this->dhaka]);

    Livewire::actingAs(staff(Role::Sales))->withQueryParams(['status' => 'incomplete'])->test(Index::class)->assertDontSee('wire:click="exportIncomplete"', false)->call('exportIncomplete')->assertForbidden();

    $page = Livewire::actingAs(staff(Role::Manager))->withQueryParams(['status' => 'incomplete'])->test(Index::class)->call('exportIncomplete')->assertFileDownloaded();
    expect(downloadedCsv($page))->toContain('Tania Akter')->toContain('01811445566')->toContain('Payment step')->toContain('2450.00');
    expect(AuditLog::query()->where('action', 'checkouts.exported')->exists())->toBeTrue();

    $masked = Livewire::actingAs(staffWith(P::ManageOrders, P::ManageIncompleteCheckouts, P::ExportCustomers))->withQueryParams(['status' => 'incomplete'])->test(Index::class)->call('exportIncomplete');
    expect(downloadedCsv($masked))->toContain('Tania Akter')->not->toContain('01811445566');
});

it('lists incomplete checkouts on the orders page, not on a page of their own', function () {
    leadSession(['name' => 'Tania Akter']);

    $this->actingAs(staff(Role::Sales))->get(route('admin.orders.index'))->assertOk()
        ->assertSee('>Incomplete <', false)
        ->assertDontSee('incomplete-checkouts'); // no sidebar item or link to the old page
    // Old links land on the tab.
    $this->actingAs(staff(Role::Sales))->get('/'.config('hellosquare.admin_path').'/incomplete-checkouts')
        ->assertRedirect(route('admin.orders.index', ['status' => 'incomplete']));

    Livewire::actingAs(staff(Role::Sales))->test(Index::class)
        ->assertDontSee('Tania Akter')
        ->set('status', 'incomplete')->assertSee('Tania Akter')->assertSee('Confirm order')
        ->assertSee('Ask for: address, district');
});

it('follows up a call: no answer keeps it, not interested drops it, bring back restores it', function () {
    $lead = leadSession(['name' => 'Tania Akter']);
    $staff = staff(Role::Sales);
    $tab = fn () => Livewire::actingAs($staff)->withQueryParams(['status' => 'incomplete'])->test(Index::class);

    $tab()->call('leadNoAnswer', $lead->id)->assertDispatched('hs-toast')->assertSee('Tania Akter')->assertSee('Called by');
    expect($lead->fresh()->status)->toBe('contacted')->and($lead->fresh()->contacted_by)->toBe($staff->id);

    $tab()->call('leadDeclined', $lead->id)->assertDontSee('Tania Akter')
        ->set('lead', 'declined')->assertSee('Tania Akter')->assertSee('Not interested')
        ->call('leadReopen', $lead->id)->set('lead', 'open')->assertSee('Tania Akter');
    expect($lead->fresh()->status)->toBe('contacted')
        ->and(AuditLog::query()->whereIn('action', ['checkout.no_answer', 'checkout.declined', 'checkout.reopened'])->count())->toBe(3);
});

it('confirms a call by opening the order form with what the customer typed; missing details must be filled', function () {
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Oil', 'slug' => 'oil', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $product->forceFill(['stock' => 20])->save();
    $lead = leadSession(['name' => 'Tania Akter', 'status' => 'contacted', 'items' => [['product_id' => $product->id, 'variant_id' => null, 'name' => 'Oil', 'quantity' => 2]]]);
    $staff = staff(Role::Sales);

    $form = Livewire::actingAs($staff)->withQueryParams(['checkout' => $lead->uuid, 'confirm' => '1'])->test(Create::class)
        ->assertSet('name', 'Tania Akter')->assertSet('markConfirmed', true)
        ->assertSee('Still needed: <b>address, district</b>', false)
        ->call('save')->assertHasErrors(['address', 'districtId']);
    expect($lead->fresh()->status)->toBe('contacted');

    // Staff also corrected the number: the checkout still becomes this order.
    $form->set('address', 'House 1, Road 2')->set('districtId', $this->dhaka)->set('phone', '01911000111')->call('save')->assertHasNoErrors();
    $lead->refresh();
    expect($lead->status)->toBe('converted')->and($lead->order_id)->not->toBeNull()->and($lead->recovered_at)->not->toBeNull()
        ->and($lead->order->status->value)->toBe('confirmed');
});

it('turns a declined checkout into the order if the customer orders later', function () {
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Oil', 'slug' => 'oil', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $product->forceFill(['stock' => 5])->save();
    $lead = leadSession(['status' => 'declined']);
    $order = app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: [['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Arif Hossain', phone: '01811445566', address: 'House 1', districtId: $this->dhaka, thanaId: null,
    ));

    expect($lead->fresh()->status)->toBe('converted')->and($lead->fresh()->order_id)->toBe($order->id);
});

it('shows checkouts in the orders table columns, leaving what a checkout does not have blank', function () {
    leadSession(['name' => 'Tania Akter']); // no address or district yet
    leadSession(['name' => 'Rafiq Hasan', 'phone' => '01711223344', 'address' => 'House 4, Road 2', 'district_id' => $this->dhaka]);

    $page = Livewire::actingAs(staff(Role::Sales))->test(Index::class)->set('status', 'incomplete')
        ->assertSee('Success · Reports')->assertSee('Status · Action')
        ->assertSee('House 4, Road 2, Dhaka')
        ->assertSee('Stopped at address step')
        ->assertDontSee('COD'); // no payment yet

    $rows = $page->viewData('leadRows');
    $tania = collect($rows)->firstWhere('name', 'Tania Akter');
    $rafiq = collect($rows)->firstWhere('name', 'Rafiq Hasan');
    expect($tania['charge'])->toBeNull()->and($tania['address'])->toBe('')->and($tania['total'])->toBe('৳2,450')
        ->and($rafiq['charge'])->not->toBeNull();
});

it('checks the courier record of a checkout phone only with both permissions', function () {
    $s = leadSession();

    Livewire::actingAs(staffWith(P::ManageOrders, P::ManageIncompleteCheckouts))->test(Index::class)
        ->call('leadCheckCourier', $s->id)->assertForbidden();
    Livewire::actingAs(staffWith(P::ManageOrders, P::CheckCourierRecords))->test(Index::class)
        ->call('leadCheckCourier', $s->id)->assertForbidden();
    Livewire::actingAs(staffWith(P::ManageOrders, P::ManageIncompleteCheckouts, P::CheckCourierRecords))->test(Index::class)
        ->call('leadCheckCourier', $s->id)->assertOk();
    expect(AuditLog::query()->where('action', 'customer.courier_checked')->exists())->toBeTrue();
});
