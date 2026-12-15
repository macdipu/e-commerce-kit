<?php

use App\Domain\Access\Models\AuditLog;
use App\Domain\Access\Role;
use App\Domain\Customers\Models\Customer;
use App\Domain\Fraud\Models\BlocklistEntry;
use App\Domain\Fraud\Models\TrustedPhone;
use App\Domain\Fraud\RiskDecision;
use App\Domain\Fraud\RiskEngine;
use App\Domain\Orders\Models\Order;
use App\Livewire\Admin\Customers\CourierCheck;
use Illuminate\Support\Str;
use Livewire\Livewire;

it('blocks a number from the fraud check page so the next order needs a manual review', function () {
    Livewire::actingAs(staff(Role::Admin))->test(CourierCheck::class)
        ->set('phone', '01712345671')->call('check')
        ->assertSee('Block this number')
        ->set('listNote', 'Refused three parcels')->call('blockNumber')
        ->assertHasNoErrors()->assertSee('Unblock');

    $entry = BlocklistEntry::query()->where('type', 'phone')->where('value', '01712345671')->first();
    expect($entry)->not->toBeNull()->and($entry->reason)->toBe('Refused three parcels')
        ->and(AuditLog::query()->where('action', 'blocklist.added')->exists())->toBeTrue();

    $r = app(RiskEngine::class)->assess('01712345671', 50000);
    expect($r->decision)->toBe(RiskDecision::ManualReview)->and($r->score)->toBe(100);
});

it('marks a number as trusted so checkout treats it as a normal cash-on-delivery order', function () {
    expect(app(RiskEngine::class)->assess('01712345671', 50000)->decision)->toBe(RiskDecision::Otp); // demo courier: poor record

    Livewire::actingAs(staff(Role::Admin))->test(CourierCheck::class)
        ->set('phone', '01712345671')->call('check')
        ->set('listNote', 'Regular customer, pays on time')->call('trustNumber')
        ->assertHasNoErrors()->assertSee('Remove trust');

    expect(TrustedPhone::has('01712345671'))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'fraud.number_trusted')->exists())->toBeTrue();

    $r = app(RiskEngine::class)->assess('01712345671', 50000);
    expect($r->decision)->toBe(RiskDecision::Allow)->and($r->score)->toBe(0)
        ->and(implode(' ', $r->reasons))->toContain('Marked as trusted');

    Livewire::actingAs(staff(Role::Admin))->test(CourierCheck::class)
        ->set('phone', '01712345671')->call('check')->call('untrustNumber');
    expect(TrustedPhone::has('01712345671'))->toBeFalse();
});

it('will not trust a blocked number until it is unblocked', function () {
    BlocklistEntry::query()->create(['type' => 'phone', 'value' => '01712345671', 'reason' => 'Fake orders']);

    Livewire::actingAs(staff(Role::Admin))->test(CourierCheck::class)
        ->set('phone', '01712345671')->call('check')
        ->call('trustNumber')->assertHasErrors('listNote');
    expect(TrustedPhone::has('01712345671'))->toBeFalse();

    // Blocking a trusted number removes the trust.
    TrustedPhone::query()->create(['phone' => '01712345672']);
    Livewire::actingAs(staff(Role::Admin))->test(CourierCheck::class)
        ->set('phone', '01712345672')->call('check')->call('blockNumber');
    expect(TrustedPhone::has('01712345672'))->toBeFalse()
        ->and(BlocklistEntry::query()->where('value', '01712345672')->exists())->toBeTrue();
});

it('lets only staff who manage fraud rules block or trust numbers', function () {
    Livewire::actingAs(staff(Role::Sales))->test(CourierCheck::class)
        ->set('phone', '01712345671')->call('check')
        ->assertDontSee('Block this number')->assertDontSee('Mark as trusted')
        ->call('blockNumber')->assertForbidden();

    Livewire::actingAs(staff(Role::Sales))->test(CourierCheck::class)
        ->set('phone', '01712345671')->call('check')->call('trustNumber')->assertForbidden();

    expect(BlocklistEntry::query()->count())->toBe(0)->and(TrustedPhone::query()->count())->toBe(0);
});

it('still applies the repeat-order limit to a trusted number', function () {
    TrustedPhone::query()->create(['phone' => '01712345672', 'user_id' => staff(Role::Admin)->id]);
    $customer = Customer::query()->create(['phone' => '01712345672', 'name' => 'Rahim']);
    foreach (range(1, 3) as $n) {
        Order::query()->forceCreate([
            'customer_id' => $customer->id, 'order_number' => 'HS-TR'.$n, 'tracking_key' => Str::random(20),
            'checkout_token' => (string) Str::uuid(), 'status' => 'pending', 'subtotal' => 50000, 'total' => 50000,
            'shipping_name' => 'Rahim', 'shipping_phone' => '01712345672', 'shipping_address' => 'House 1',
            'district_name' => 'Dhaka', 'thana_name' => 'Mirpur', 'placed_at' => now()->subHour(),
        ]);
    }

    $r = app(RiskEngine::class)->assess('01712345672', 50000);
    expect($r->score)->toBeGreaterThan(0)
        ->and(implode(' ', $r->reasons))->toContain('Marked as trusted')->toContain('orders from this phone in 24 hours');
});
