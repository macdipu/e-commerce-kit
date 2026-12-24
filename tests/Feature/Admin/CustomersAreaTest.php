<?php

use App\Domain\Access\Models\AuditLog;
use App\Domain\Access\Permission;
use App\Domain\Access\Permission as P;
use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Customers\CustomerDirectory;
use App\Domain\Customers\Models\Customer;
use App\Domain\Customers\Models\WishlistItem;
use App\Domain\Fraud\Models\BlocklistEntry;
use App\Domain\Messaging\Contracts\SmsGateway;
use App\Domain\Messaging\Gateways\MockSmsGateway;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Messaging\StaffSms;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderStatusHistory;
use App\Domain\Reviews\Models\Review;
use App\Livewire\Admin\Customers\CartsWishlists;
use App\Livewire\Admin\Customers\Index;
use App\Livewire\Admin\Customers\Show;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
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

function areaCustomer(string $phone, string $name, array $counts = []): Customer
{
    $c = Customer::query()->create(['phone' => $phone, 'name' => $name]);
    $c->forceFill($counts)->save();

    return $c;
}

function areaOrder(Customer $c, string $number, string $status = 'pending', array $extra = []): Order
{
    return Order::query()->forceCreate([
        'customer_id' => $c->id, 'order_number' => $number, 'tracking_key' => Str::random(20),
        'checkout_token' => (string) Str::uuid(), 'status' => $status, 'subtotal' => 150000, 'total' => 150000,
        'shipping_name' => $c->name, 'shipping_phone' => $c->phone, 'shipping_address' => 'House 4, Road 2',
        'district_name' => 'Dhaka', 'thana_name' => 'Mirpur', 'placed_at' => now()->subDay(), ...$extra,
    ]);
}

function mockSms(bool $configured = true, bool $accept = true): MockSmsGateway
{
    $mock = new MockSmsGateway($configured, $accept);
    app()->instance(SmsGateway::class, $mock);

    return $mock;
}

it('shows customer numbers: total, new this month, repeat buyers and blocked numbers', function () {
    areaCustomer('01711000001', 'Nusrat Jahan', ['delivered_count' => 3]);
    areaCustomer('01711000002', 'Tanvir Ahmed', ['delivered_count' => 1]);
    $old = areaCustomer('01711000003', 'Old Buyer', ['delivered_count' => 2, 'is_blocked' => true, 'blocked_reason' => 'Refused']);
    $old->forceFill(['created_at' => now()->subMonths(2)])->save();
    areaCustomer('01711000004', 'Never Ordered');
    BlocklistEntry::query()->create(['type' => 'phone', 'value' => '01999000000', 'reason' => 'Fake orders']);
    BlocklistEntry::query()->create(['type' => 'phone', 'value' => '01711000003', 'reason' => 'Same number']); // counted once

    $stats = app(CustomerDirectory::class)->stats();
    expect($stats)->toBe(['total' => 4, 'new' => 3, 'repeat_percent' => 67, 'blocked' => 2]);

    Livewire::actingAs(staff(Role::Sales))->test(Index::class)
        ->assertSee('Total customers')->assertSee('67%')->assertSee('Blocked numbers');
});

it('shows each customer\'s return rate from finished orders and sorts and filters by it', function () {
    areaCustomer('01711000001', 'Reliable Rina', ['delivered_count' => 9, 'returned_count' => 0, 'orders_count' => 9]);
    areaCustomer('01711000002', 'Risky Rafi', ['delivered_count' => 3, 'returned_count' => 2, 'orders_count' => 5]);
    areaCustomer('01711000003', 'Brand New', ['orders_count' => 0]);

    expect(Customer::query()->where('name', 'Risky Rafi')->first()->returnRate())->toBe(40)
        ->and(Customer::query()->where('name', 'Risky Rafi')->first()->riskLevel())->toBe('high')
        ->and(Customer::query()->where('name', 'Brand New')->first()->returnRate())->toBeNull();

    Livewire::actingAs(staff(Role::Sales))->test(Index::class)
        ->assertSee('40%')->assertSee('0%')
        ->set('sort', 'return_rate')->assertSeeInOrder(['Risky Rafi', 'Reliable Rina', 'Brand New'])
        ->set('sort', 'orders')->assertSeeInOrder(['Reliable Rina', 'Risky Rafi'])
        ->set('sort', '')->set('filter', 'high_returns')->assertSee('Risky Rafi')->assertDontSee('Reliable Rina')
        ->set('filter', 'never')->assertSee('Brand New')->assertDontSee('Risky Rafi')
        ->set('filter', '')->set('search', 'rafi')->assertSee('Risky Rafi')->assertDontSee('Reliable Rina');
});

it('exports customers only with the export permission, logs it and masks numbers the user may not see', function () {
    areaCustomer('01711223344', 'Nusrat Jahan', ['delivered_count' => 3, 'returned_count' => 1, 'total_spent' => 982000]);
    areaCustomer('01811000000', '=HYPERLINK("x")');

    // Sales can manage customers but not export.
    Livewire::actingAs(staff(Role::Sales))->test(Index::class)->assertDontSee('Export list')->call('export')->assertForbidden();

    $full = Livewire::actingAs(staff(Role::Manager))->test(Index::class)->assertSee('Export list')->call('export')->assertFileDownloaded();
    $csv = downloadedCsv($full);
    expect($csv)->toContain('Nusrat Jahan')->toContain('01711223344')->toContain('9820.00')->toContain(',25,')
        ->toContain("'=HYPERLINK");
    expect(AuditLog::query()->where('action', 'customers.exported')->latest('id')->first()->new_values)
        ->toMatchArray(['rows' => 2, 'full_phone_numbers' => true]);

    $masked = Livewire::actingAs(staffWith(P::ManageCustomers, P::ExportCustomers))->test(Index::class)->call('export');
    expect(downloadedCsv($masked))->toContain('Nusrat Jahan')->not->toContain('01711223344');
});

it('exports only the ticked customers', function () {
    $a = areaCustomer('01711000001', 'Picked Person');
    areaCustomer('01711000002', 'Left Out');

    $page = Livewire::actingAs(staff(Role::Manager))->test(Index::class)
        ->set('selected', [(string) $a->id])->assertSee('1 selected')->call('export');
    expect(downloadedCsv($page))->toContain('Picked Person')->not->toContain('Left Out');
});

it('shows totals, orders and a real activity timeline on the customer page', function () {
    $c = areaCustomer('01711223344', 'Nusrat Jahan', ['orders_count' => 2, 'delivered_count' => 1, 'total_spent' => 205000]);
    $c->addresses()->forceCreate(['name' => 'Nusrat', 'phone' => '01711223344', 'address' => 'House 12, Road 5, Dhanmondi', 'is_default' => true]);
    areaOrder($c, 'HS-PEND1', 'pending', ['placed_at' => now()->subHour()]);
    $delivered = areaOrder($c, 'HS-DONE1', 'delivered', ['placed_at' => now()->subDays(10)]);
    $delivered->items()->forceCreate(['name' => 'Table lamp', 'quantity' => 2, 'unit_price' => 102500, 'line_total' => 205000]);
    OrderStatusHistory::query()->forceCreate(['order_id' => $delivered->id, 'from_status' => 'shipped', 'to_status' => 'delivered', 'created_at' => now()->subDays(8)]);
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Cotton panjabi', 'slug' => 'cotton-panjabi', 'price' => 245000, 'status' => 'active']);
    Review::query()->forceCreate(['product_id' => $product->id, 'customer_id' => $c->id, 'name' => 'Nusrat', 'rating' => 5, 'body' => 'Lovely', 'status' => 'approved', 'created_at' => now()->subDays(5)]);

    Livewire::actingAs(staff(Role::Sales))->test(Show::class, ['customer' => $c])
        ->assertSee('Customer details')->assertSee('৳2,050')->assertSee('Low fraud risk')
        ->assertSee('House 12, Road 5, Dhanmondi')->assertSee('Table lamp ×2')
        ->assertSeeInOrder(['Placed order #HS-PEND1', 'Reviewed Cotton panjabi (5 stars)', 'Order #HS-DONE1 delivered', 'Placed order #HS-DONE1']);
});

it('sends a custom SMS from the customer page through the SMS layer and logs it', function () {
    $sms = mockSms();
    $c = areaCustomer('01711223344', 'Nusrat Jahan');
    $staff = staff(Role::Sales);

    Livewire::actingAs($staff)->test(Show::class, ['customer' => $c])
        ->call('openSms', 'customer', $c->id)->assertSee('Send SMS')->assertSee('01711223344')
        ->set('smsText', 'Your parcel is ready. Call us to pick a time.')
        ->call('sendSms')->assertHasNoErrors()->assertSet('smsType', null)->assertDispatched('hs-toast');

    expect($sms->sent)->toBe([['phone' => '01711223344', 'message' => 'Your parcel is ready. Call us to pick a time.']]);
    $log = SmsMessage::query()->sole();
    expect($log->event)->toBe(StaffSms::EVENT)->and($log->status)->toBe('sent')->and($log->provider)->toBe('mock');
    $audit = AuditLog::query()->where('action', 'customer.sms_sent')->sole();
    expect($audit->user_id)->toBe($staff->id)->and($audit->auditable_id)->toBe($c->id)
        ->and($audit->new_values)->toMatchArray(['context' => 'customer', 'sms_id' => $log->id]);

    // It shows up in the timeline.
    Livewire::actingAs($staff)->test(Show::class, ['customer' => $c])->assertSee('Shop sent an SMS');
});

it('checks the SMS text, the daily limit per number and that SMS is set up', function () {
    $sms = mockSms();
    $c = areaCustomer('01711223344', 'Nusrat Jahan');
    $page = Livewire::actingAs(staff(Role::Sales))->test(Show::class, ['customer' => $c])->call('openSms', 'customer', $c->id);

    $page->set('smsText', '')->call('sendSms')->assertHasErrors('smsText');
    $page->set('smsText', str_repeat('a', StaffSms::MAX_LENGTH + 1))->call('sendSms')->assertHasErrors('smsText');
    expect($sms->sent)->toBe([]);

    foreach (range(1, StaffSms::PER_PHONE_DAY) as $i) {
        $page->call('openSms', 'customer', $c->id)->set('smsText', 'Hello '.$i)->call('sendSms')->assertHasNoErrors();
    }
    $page->call('openSms', 'customer', $c->id)->set('smsText', 'One too many')->call('sendSms')->assertHasErrors('smsText');
    expect($sms->sent)->toHaveCount(StaffSms::PER_PHONE_DAY);

    RateLimiter::clear('staff-sms:phone:01711223344');
    mockSms(configured: false);
    $page->call('openSms', 'customer', $c->id)->set('smsText', 'Hello')->call('sendSms')->assertHasErrors('smsText');
    expect(SmsMessage::query()->count())->toBe(StaffSms::PER_PHONE_DAY);
});

it('keeps Send SMS to staff who manage customers', function () {
    mockSms();
    $c = areaCustomer('01711223344', 'Nusrat Jahan');

    Livewire::actingAs(staff(Role::Moderator))->test(CartsWishlists::class)->assertForbidden();

    // A user who can open orders and checkouts but not customers cannot text a customer by id.
    Livewire::actingAs(staffWith(P::ManageOrders, P::ManageIncompleteCheckouts))->test(App\Livewire\Admin\Orders\Index::class)
        ->call('openSms', 'customer', $c->id)->assertForbidden();
    expect(SmsMessage::query()->count())->toBe(0);
});

it('blocks and unblocks a number with a reason', function () {
    $c = areaCustomer('01711223344', 'Nusrat Jahan');

    $page = Livewire::actingAs(staff(Role::Sales))->test(Show::class, ['customer' => $c])
        ->assertSee('Block number')->set('blockOpen', true)->call('toggleBlock')->assertHasErrors('blockReason');
    $page->set('blockReason', 'Refused 3 deliveries')->call('toggleBlock')->assertHasNoErrors()->assertSee('Blocked from ordering online');
    expect($c->fresh()->is_blocked)->toBeTrue()->and(AuditLog::query()->where('action', 'customer.blocked')->exists())->toBeTrue();

    $page->call('toggleBlock');
    expect($c->fresh()->is_blocked)->toBeFalse();
});

it('lists most wished products with their stock and lets staff message a shopper', function () {
    $sms = mockSms();
    $watch = Product::query()->create(['type' => 'simple', 'name' => 'Smart watch X2', 'slug' => 'smart-watch', 'price' => 649000, 'status' => 'active']);
    $watch->forceFill(['track_stock' => true, 'stock' => 20, 'low_stock_threshold' => 3])->save();
    $bag = Product::query()->create(['type' => 'simple', 'name' => 'Leather handbag', 'slug' => 'handbag', 'price' => 320000, 'status' => 'active']);
    $bag->forceFill(['track_stock' => true, 'stock' => 2, 'low_stock_threshold' => 3])->save();
    $speaker = Product::query()->create(['type' => 'simple', 'name' => 'Bluetooth speaker', 'slug' => 'speaker', 'price' => 275000, 'status' => 'active']);
    $speaker->forceFill(['track_stock' => true, 'stock' => 0, 'allow_backorder' => false])->save();

    $a = areaCustomer('01711223344', 'Nusrat Jahan');
    $b = areaCustomer('01766300400', 'Rima Akter');
    foreach ([[$a, $watch], [$b, $watch], [$b, $bag], [$a, $speaker]] as [$who, $what]) {
        WishlistItem::query()->create(['customer_id' => $who->id, 'product_id' => $what->id]);
    }

    $page = Livewire::actingAs(staff(Role::Sales))->test(CartsWishlists::class)
        ->assertSee('Most wished products')
        ->assertSeeInOrder(['Smart watch X2', 'Available'])
        ->assertSee('Only 2 left')->assertSee('Sold out')->assertSee('+1 more shopper');

    $page->set('tab', 'wishlists')->assertSee('Wishlists (2)')->assertSee('Message')
        ->call('openSms', 'customer', $b->id)->set('smsText', 'Leather handbag is back, only 2 left!')->call('sendSms')->assertHasNoErrors();
    expect($sms->sent[0]['phone'])->toBe('01766300400');
});
