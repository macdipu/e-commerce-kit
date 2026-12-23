<?php

use App\Domain\Access\Role;
use App\Domain\Bookings\Bookings;
use App\Domain\Bookings\Models\BookingTime;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Digital\DigitalGoods;
use App\Domain\Digital\Models\ProductFile;
use App\Domain\Handover\Handover;
use App\Domain\Media\ChunkedUpload;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Gateways\MockGateway;
use App\Domain\Payments\PaymentService;
use App\Domain\Printing\PrintableOrder;
use App\Livewire\Admin\Bookings\Index;
use App\Livewire\Admin\Orders\Create;
use App\Livewire\Admin\Products\Kind;
use App\Livewire\Storefront\Checkout;
use App\Livewire\Storefront\OrderPayment;
use App\Livewire\Storefront\ProductPurchase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

/* | Products sent online, bookings and age limits. */

beforeEach(function () {
    foreach (['digital', 'bookings', 'age'] as $module) {
        settings()->set('modules.'.$module, true);
    }
    settings()->set('checkout.require_district', false);
    $this->owner = staff(Role::SuperAdmin);
    Storage::fake(ProductFile::DISK);
    $this->make = function (string $name, array $extra = []): Product {
        $product = Product::query()->create(['type' => 'simple', 'name' => $name, 'slug' => Str::slug($name), 'price' => 30000, 'track_stock' => false, 'status' => 'active', 'published_at' => now()->subDay()]);
        $product->forceFill($extra)->save();

        return $product->fresh();
    };
    $this->book = ($this->make)('E-book', ['kind' => 'online', 'online_text' => 'Read it at https://example.com/read <b>x</b>']);
    $this->file = (new ProductFile)->forceFill(['product_id' => $this->book->id, 'name' => 'Book.pdf', 'path' => 'product-files/b.pdf', 'size' => 4]);
    $this->file->save();
    Storage::disk(ProductFile::DISK)->put('product-files/b.pdf', 'BOOK');
    $this->travelTo(now()->setTime(8, 0));
    $this->cut = ($this->make)('Haircut', ['kind' => 'booking']);
    $this->ten = (new BookingTime)->forceFill(['product_id' => $this->cut->id, 'days' => [0, 1, 2, 3, 4, 5, 6], 'starts' => '11:00', 'ends' => '12:00', 'places' => 2]);
    $this->ten->save();
    $this->key = fn (int $days = 1): string => today()->addDays($days)->toDateString().'.'.$this->ten->id;
    $this->order = fn (array $items, array $more = []): Order => app(PlaceOrder::class)->handle(new OrderRequest(...$more + [
        'checkoutToken' => (string) Str::uuid(), 'items' => array_map(fn (array $i) => ['product_id' => $i[0]->id, 'variant_id' => null, 'quantity' => $i[1] ?? 1, 'answers' => $i[2] ?? []], $items),
        'name' => 'Rahim', 'phone' => '01712345678', 'address' => 'House 4', 'districtId' => null, 'thanaId' => null,
    ]))->fresh('items');
    $this->link = fn (Order $o, ?int $file = null) => route('orders.file', ['order' => $o->order_number, 'file' => $file ?? $this->file->id, 'key' => $o->tracking_key]);
    $this->pay = function (Order $o): void {
        $payment = app(PaymentService::class)->start($o, 'mock', 'full')['payment'];
        MockGateway::decide($payment->attempt_id, true);
        app(PaymentService::class)->process($payment, null, 'reconcile');
    };
});

it('opens files only after payment, and then the order is done', function () {
    $order = ($this->order)([[$this->book]]);
    expect([$order->handover, $order->status, $order->delivery_charge, $order->shipping_address])->toBe([Handover::ONLINE, OrderStatus::PaymentPending, 0, '']);
    $this->get(($this->link)($order))->assertNotFound();
    $this->get(route('orders.thanks', ['order' => $order->order_number, 'key' => $order->tracking_key]))->assertOk()->assertDontSee('example.com');
    ($this->pay)($order);
    expect($order->fresh()->status)->toBe(OrderStatus::Delivered);
    $this->get(($this->link)($order))->assertOk()->assertDownload('Book.pdf');
    $this->get(route('orders.thanks', ['order' => $order->order_number, 'key' => $order->tracking_key]))->assertSee('href="https://example.com/read"', false)->assertDontSee('<b>x</b>', false);
    // Never with a wrong key, for a file of another product, or after the money went back.
    $other = (new ProductFile)->forceFill(['product_id' => $this->cut->id, 'name' => 'x.pdf', 'path' => 'x', 'size' => 1]);
    $other->save();
    $this->get(route('orders.file', ['order' => $order->order_number, 'file' => $this->file->id, 'key' => 'wrong']))->assertNotFound();
    $this->get(($this->link)($order, $other->id))->assertNotFound();
    $order->fresh()->forceFill(['payment_status' => 'refunded', 'paid_amount' => 0])->save();
    $this->get(($this->link)($order))->assertNotFound();
});

it('takes the full price for something sent online, also when the fraud check asks for an advance', function () {
    $order = ($this->order)([[$this->book]], ['riskDecision' => 'advance_delivery', 'riskScore' => 60]);
    expect(OrderPayment::purposeFor($order))->toBe('full');
    $goods = ($this->order)([[($this->make)('Cup')]], ['riskDecision' => 'advance_delivery', 'riskScore' => 60]);
    expect(OrderPayment::purposeFor($goods))->toBe('advance_delivery');
    $order->forceFill(['status' => OrderStatus::Confirmed, 'paid_amount' => $order->total, 'is_preorder' => true]);
    expect(DigitalGoods::open($order))->toBeFalse();
});

it('gives a free download at once, and opens a mixed order when it is delivered', function () {
    $this->book->update(['price' => 0]);
    $free = ($this->order)([[$this->book]]);
    expect([$free->fresh()->status, DigitalGoods::open($free->fresh())])->toBe([OrderStatus::Delivered, true]);
    $this->book->update(['price' => 30000]);
    $mixed = ($this->order)([[$this->book], [($this->make)('Mug')]]);
    expect([$mixed->handover, $mixed->status, DigitalGoods::open($mixed)])->toBe([Handover::DELIVERY, OrderStatus::Pending, false]);
    $mixed->forceFill(['status' => OrderStatus::Delivered])->save();
    expect(DigitalGoods::open($mixed))->toBeTrue();
});

it('asks for no address and no cash on delivery at checkout for something sent online', function () {
    app(CartService::class)->add($this->book, null, 1);
    Livewire::test(Checkout::class)->assertSet('handover', 'online')->assertSet('paymentMethod', 'mock')->assertViewHas('codEnabled', false)->assertDontSee('id="address"', false)
        ->set('name', 'Rahim')->set('phone', '01712345678')->call('placeOrder')->assertHasNoErrors()->assertSet('error', null);
    expect(Order::query()->sole()->status)->toBe(OrderStatus::PaymentPending);
});

it('books a time, counts places and gives them back', function () {
    expect(fn () => app(CartService::class)->add($this->cut, null, 1))->toThrow(InvalidArgumentException::class)
        ->and(fn () => ($this->order)([[$this->cut]]))->toThrow(CheckoutException::class);
    $first = ($this->order)([[$this->cut, 2, ['booking' => ($this->key)()]]]);
    expect([$first->handover, $first->items[0]->booked_from->format('H:i'), $first->items[0]->answers[0]['id']])->toBe([Handover::VISIT, '11:00', Bookings::ANSWER])
        ->and(fn () => ($this->order)([[$this->cut, 1, ['booking' => ($this->key)()]]]))->toThrow(CheckoutException::class)
        ->and(($this->order)([[$this->cut, 1, ['booking' => ($this->key)(2)]]])->id)->toBeGreaterThan($first->id);
    $first->forceFill(['status' => OrderStatus::Cancelled])->save();
    expect(($this->order)([[$this->cut, 1, ['booking' => ($this->key)()]]])->id)->toBeGreaterThan($first->id);
    // Too soon, too far ahead, and nonsense.
    foreach ([today()->subDay()->toDateString().'.'.$this->ten->id, ($this->key)(31), '2026-99-99.1', 'x', ['a']] as $bad) {
        expect(Bookings::find($this->cut, $bad))->toBeNull();
    }
    $this->travelTo(now()->setTime(10, 0)); // less than two hours before
    expect(Bookings::find($this->cut, ($this->key)(0)))->toBeNull()->and(Bookings::find($this->cut, ($this->key)(0), staff: true))->not->toBeNull();
});

it('lets shoppers choose a time on the product page and pay at the shop', function () {
    Livewire::test(ProductPurchase::class, ['productId' => $this->cut->id])->call('addToCart')->assertSet('added', false)
        ->set('answers.booking', ($this->key)())->call('addToCart')->assertSet('added', true);
    Livewire::test(Checkout::class)->assertSet('handover', 'visit')->assertSee('11:00')->set('name', 'Rahim')->set('phone', '01712345678')->call('placeOrder')->assertHasNoErrors()->assertSet('error', null);
    $order = Order::query()->sole();
    expect([$order->status, $order->amountDue()])->toBe([OrderStatus::Pending, 30000]);
    $this->get(route('orders.thanks', ['order' => $order->order_number, 'key' => $order->tracking_key]))->assertOk();
});

it('asks for an address when the shop goes to the customer', function () {
    $this->cut->forceFill(['booking_at' => 'customer'])->save();
    expect(($this->order)([[$this->cut, 1, ['booking' => ($this->key)()]]])->handover)->toBe(Handover::DELIVERY);
});

it('lets staff book without a time, and set or change it later', function () {
    Livewire::actingAs($this->owner)->test(Create::class)->call('addItem', $this->cut->id)->assertSee('Comes to the shop')
        ->set('name', 'Karim')->set('phone', '01811111111')->call('save')->assertHasNoErrors()->assertSet('error', null);
    $item = Order::query()->sole()->items()->sole();
    expect($item->booked_from)->toBeNull();
    ($this->order)([[$this->cut, 2, ['booking' => ($this->key)()]]]);
    Livewire::test(Index::class)->assertSee('Still without a time')->call('startMove', $item->id)
        ->set('timeKey', ($this->key)())->call('move')->assertHasErrors('timeKey')
        ->set('timeKey', ($this->key)(3))->call('move')->assertHasNoErrors()->assertDontSee('Still without a time');
    expect($item->fresh()->booked_from->toDateString())->toBe(today()->addDays(3)->toDateString())->and($item->fresh()->answers)->toHaveCount(1);
});

it('sells products with an age limit only to people who confirm it', function () {
    $knife = ($this->make)('Knife', ['min_age' => 18]);
    expect(fn () => ($this->order)([[$knife]]))->toThrow(CheckoutException::class, '18');
    $order = ($this->order)([[$knife]], ['ageConfirmed' => true]);
    expect($order->min_age)->toBe(18)->and(PrintableOrder::fromOrder($order, true)->note)->toContain('CHECK AGE: 18+');
    app(CartService::class)->add($knife, null, 1);
    Livewire::test(Checkout::class)->set('name', 'Rahim')->set('phone', '01712345678')->set('address', 'House 4, Road 2')->call('placeOrder')->assertHasErrors('ageConfirmed')
        ->set('ageConfirmed', true)->call('placeOrder')->assertHasNoErrors()->assertSet('error', null);
    settings()->set('modules.age', false);
    expect(($this->order)([[$knife]])->min_age)->toBeNull();
});

it('does not sell an e-book or a booking while its part is switched off', function () {
    settings()->set('modules.digital', false);
    settings()->set('modules.bookings', false);
    expect(fn () => ($this->order)([[$this->book]]))->toThrow(CheckoutException::class)
        ->and(fn () => ($this->order)([[$this->cut]]))->toThrow(CheckoutException::class);
});

it('sets up how a product is sold', function () {
    Livewire::actingAs($this->owner)->test(Kind::class, ['product' => ($this->make)('Class')])
        ->set('kind', 'booking')->set('minAge', '16')->call('save')->assertHasNoErrors()
        ->set('starts', '10:00')->set('ends', '13:00')->set('length', '60')->set('places', '4')->call('addTimes')->assertHasNoErrors()
        ->set('length', '500')->call('addTimes')->assertHasErrors('length');
    $class = Product::query()->where('slug', 'class')->sole();
    expect([$class->kind, $class->min_age, BookingTime::query()->where('product_id', $class->id)->pluck('starts')->all()])->toBe(['booking', 16, ['10:00', '11:00', '12:00']]);
});

it('uploads a file in pieces, only for staff, and refuses programs', function () {
    $send = fn (string $name, int $i, string $id, string $text) => $this->postJson(route('admin.products.files', $this->book), ['upload_id' => $id, 'index' => $i, 'total' => 2, 'name' => $name, 'chunk' => UploadedFile::fake()->createWithContent('part', $text)]);
    $send('a.pdf', 0, str_repeat('a', 32), 'ONE')->assertUnauthorized();
    $this->actingAs($this->owner);
    $send('../evil.php', 0, str_repeat('b', 32), 'ONE')->assertUnprocessable();
    $send('../Guide.pdf', 0, str_repeat('c', 32), 'ONE')->assertOk()->assertJson(['done' => false]);
    $send('../Guide.pdf', 1, str_repeat('c', 32), 'TWO')->assertOk()->assertJson(['done' => true]);
    $file = ProductFile::query()->latest('id')->first();
    expect($file->name)->not->toContain('/')->toContain('Guide.pdf')->and(Storage::disk(ProductFile::DISK)->get($file->path))->toBe('ONETWO')->and(glob(ChunkedUpload::dir().'/*'.str_repeat('c', 32).'*'))->toBe([]);
});
