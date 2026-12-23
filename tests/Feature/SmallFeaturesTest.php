<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\StockCount;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Finance\Models\Expense;
use App\Domain\Messaging\Mail\OrderMail;
use App\Domain\Messaging\Models\EmailMessage;
use App\Livewire\Admin\Finance\Expenses;
use App\Livewire\Admin\Finance\Profit;
use App\Livewire\Admin\Settings\Email;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;

/* | Count sheet, monthly expenses, CSV files, review e-mail, own e-mail texts, brand link. */

beforeEach(function () {
    $this->owner = staff(Role::SuperAdmin);
    settings()->set('checkout.require_district', false);
    $this->soap = Product::query()->create(['type' => 'simple', 'name' => 'Rose Soap', 'slug' => 'rose-soap', 'sku' => 'RS-1', 'brand' => 'Lux & Co', 'price' => 10000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->soap->forceFill(['stock' => 37])->save();
});

it('prints a count sheet without the stock in the system, for staff who may count', function () {
    $count = StockCount::query()->forceCreate(['number' => 'SC-1', 'scope' => 'All products', 'status' => 'open']);
    $count->items()->create(['product_id' => $this->soap->id, 'name' => 'Rose Soap', 'sku' => 'RS-1', 'expected' => 37]);
    $url = route('admin.stock-counts.sheet', $count);
    $this->get($url)->assertRedirect();
    $this->actingAs(staff(Role::Support))->get($url)->assertForbidden();
    $this->actingAs($this->owner)->get($url)->assertOk()->assertSee('Rose Soap')->assertDontSee('37');
});

it('offers last month\'s monthly expenses once', function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-28 12:00'));
    $rent = Expense::query()->create(['kind' => 'rent', 'amount' => 500000, 'spent_on' => '2027-01-31', 'monthly' => true]);
    Expense::query()->create(['kind' => 'ads', 'amount' => 100, 'spent_on' => '2027-01-05']);
    $page = Livewire::actingAs($this->owner)->test(Expenses::class)->assertSee('Add them')->call('addMonthly')->assertDontSee('Add them');
    $copy = Expense::query()->where('copied_from', $rent->id)->sole();
    expect([$copy->spent_on->toDateString(), $copy->amount, $copy->monthly])->toBe(['2027-02-28', 500000, true]);
    $page->call('addMonthly');
    expect(Expense::query()->count())->toBe(3);
    Livewire::actingAs(staff(Role::Support))->test(Expenses::class)->assertForbidden();
});

it('downloads expenses and profit as a CSV file', function () {
    Expense::query()->create(['kind' => 'rent', 'amount' => 500050, 'spent_on' => now()->toDateString(), 'note' => '=1+1']);
    $csv = base64_decode(data_get(Livewire::actingAs($this->owner)->test(Expenses::class)->call('export')->effects, 'download.content'));
    expect($csv)->toContain('5000.5')->toContain("'=1+1");
    Livewire::actingAs($this->owner)->test(Profit::class)->call('export')->assertFileDownloaded();
});

it('asks for a review some days after delivery, once, and not after a return', function () {
    Mail::fake();
    $make = function (int $days, ?string $email = 'buyer@example.com') {
        $order = app(PlaceOrder::class)->handle(new OrderRequest(checkoutToken: (string) Str::uuid(), items: [['product_id' => $this->soap->id, 'variant_id' => null, 'quantity' => 1]],
            name: 'Rahim', phone: '01712345678', address: 'House 4', email: $email, districtId: null, thanaId: null));
        $order->forceFill(['status' => 'delivered', 'delivered_at' => now()->subDays($days)])->save();

        return $order;
    };
    $due = $make(4);
    $make(1);
    $make(30);
    $make(4, null);
    $this->artisan('hellosquare:ask-for-reviews');
    Mail::assertNothingSent();
    settings()->set('mail.notify_review_request', true);
    $this->artisan('hellosquare:ask-for-reviews');
    $this->artisan('hellosquare:ask-for-reviews');
    Mail::assertSentCount(1);
    Mail::assertSent(OrderMail::class, fn (OrderMail $mail) => $mail->order->id === $due->id && str_contains($mail->render(), $this->soap->url()));
    expect(EmailMessage::query()->where('event', 'review_request')->count())->toBe(1);
});

it('uses the owner\'s own words in an e-mail, as plain text', function () {
    Mail::fake();
    Livewire::actingAs($this->owner)->test(Email::class)->set('notify.order_placed', true)->set('texts.order_placed', 'Call us any time <b>now</b>')->call('save')->assertHasNoErrors()
        ->set('texts.order_placed', str_repeat('x', 501))->call('save')->assertHasErrors('texts.order_placed');
    settings()->setMany('mail', ['mailer' => 'smtp', 'host' => 'mail.example.com']);
    app(PlaceOrder::class)->handle(new OrderRequest(checkoutToken: (string) Str::uuid(), items: [['product_id' => $this->soap->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Rahim', phone: '01712345678', address: 'House 4', email: 'buyer@example.com', districtId: null, thanaId: null));
    Mail::assertSent(OrderMail::class, fn (OrderMail $mail) => str_contains($mail->render(), 'Call us any time &lt;b&gt;now&lt;/b&gt;'));
});

it('links the brand to all products of that brand', function () {
    Product::query()->create(['type' => 'simple', 'name' => 'Other Soap', 'slug' => 'other-soap', 'brand' => 'Dove', 'price' => 10000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $url = route('shop', ['brand' => ['Lux & Co']]);
    $this->get($this->soap->url())->assertOk()->assertSee($url);
    $this->get($url)->assertOk()->assertSee('Rose Soap')->assertDontSee('Other Soap');
});
