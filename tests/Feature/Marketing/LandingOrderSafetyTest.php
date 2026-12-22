<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Landing\Edit as LandingEdit;
use App\Livewire\Storefront\LandingOrder;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
| The landing page order form keeps working while the owner edits the page, never offers a
| product shoppers cannot buy, and lets the shopper leave a note.
*/

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $make = function (string $name, string $status = 'active'): Product {
        $p = Product::query()->create(['type' => 'simple', 'name' => $name, 'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)), 'price' => 50000, 'status' => $status, 'published_at' => now()->subDay()]);
        $p->forceFill(['stock' => 50])->save();

        return $p;
    };
    $this->oil = $make('Oil');
    $this->honey = $make('Honey');
    $this->hidden = $make('Unfinished product', 'draft');
    $this->dhakaId = District::query()->where('name', 'Dhaka')->value('id');
    $this->page = LandingPage::query()->create(['title' => 'Offer', 'slug' => 'offer', 'status' => 'active']);
    $this->oilOffer = $this->page->products()->create(['product_id' => $this->oil->id, 'offer_price' => 40000, 'default_quantity' => 1, 'is_preselected' => true, 'position' => 0]);
    $this->honeyOffer = $this->page->products()->create(['product_id' => $this->honey->id, 'default_quantity' => 1, 'position' => 1]);
});

it('LND-060 keeps an open order form working when the owner saves the page', function () {
    // A shopper has the page open and has chosen what to buy.
    $form = Livewire::test(LandingOrder::class, ['pageId' => $this->page->id])
        ->call('increment', $this->honeyOffer->id)
        ->set('name', 'Landing Buyer')->set('phone', '01812345678')->set('address', 'House 5')->set('districtId', $this->dhakaId);

    // Meanwhile the owner changes a price and saves.
    Livewire::actingAs(staff(Role::Manager))->test(LandingEdit::class, ['landingPage' => $this->page])
        ->set('products.0.offer_price', '350')
        ->call('save')->assertHasNoErrors();

    expect($this->page->products()->pluck('id')->all())->toBe([$this->oilOffer->id, $this->honeyOffer->id]);

    app()->forgetScopedInstances(); // the shopper's next click is a new request
    $form->call('placeOrder')->assertHasNoErrors()->assertSet('error', null);

    $order = Order::query()->with('items')->firstOrFail();
    expect($order->items)->toHaveCount(2)
        ->and($order->items->firstWhere('product_id', $this->oil->id)->unit_price)->toBe(35000); // the new price, from the server
});

it('LND-061 keeps the rows of products that stay, and removes only the ones taken off the page', function () {
    $edit = Livewire::actingAs(staff(Role::Manager))->test(LandingEdit::class, ['landingPage' => $this->page])
        ->call('removeProduct', 0)   // Oil taken off
        ->call('addProduct')
        ->set('products.1.product_id', $this->oil->id)   // and added again at the end
        ->call('save')->assertHasNoErrors();

    $rows = $this->page->products()->get();
    expect($rows->pluck('product_id')->all())->toBe([$this->honey->id, $this->oil->id])
        ->and($rows->firstWhere('product_id', $this->honey->id)->id)->toBe($this->honeyOffer->id);
});

it('LND-062 shows the shopper the new list when a product they chose was taken off the page', function () {
    $form = Livewire::test(LandingOrder::class, ['pageId' => $this->page->id])
        ->set('name', 'Landing Buyer')->set('phone', '01812345678')->set('address', 'House 5')->set('districtId', $this->dhakaId);

    $this->oilOffer->delete(); // the only product they had chosen

    $form->call('placeOrder')
        ->assertSet('error', __('This offer has just been updated. Please check your order and press the button again.'))
        ->assertSet('quantities', [$this->honeyOffer->id => 0]);
    expect(Order::query()->count())->toBe(0);
});

it('LND-063 never offers a product that shoppers cannot buy', function () {
    $this->page->products()->create(['product_id' => $this->hidden->id, 'default_quantity' => 1, 'is_preselected' => true, 'position' => 2]);

    Livewire::test(LandingOrder::class, ['pageId' => $this->page->id])
        ->assertDontSee('Unfinished product')
        ->set('name', 'Landing Buyer')->set('phone', '01812345678')->set('address', 'House 5')->set('districtId', $this->dhakaId)
        ->call('placeOrder')->assertHasNoErrors()->assertSet('error', null);

    expect(Order::query()->firstOrFail()->items()->pluck('product_id')->all())->toBe([$this->oil->id]);
});

it('LND-064 saves the note a shopper writes on the landing form', function () {
    Livewire::test(LandingOrder::class, ['pageId' => $this->page->id])
        ->assertSeeHtml('wire:model.blur="note"')
        ->set('name', 'Landing Buyer')->set('phone', '01812345678')->set('address', 'House 5')->set('districtId', $this->dhakaId)
        ->set('note', 'Call before delivery')
        ->call('placeOrder')->assertHasNoErrors();

    expect(Order::query()->firstOrFail()->customer_note)->toBe('Call before delivery');
});

it('LND-065 hides the note box when the shop switched order notes off', function () {
    settings()->set('checkout.show_note', false);

    Livewire::test(LandingOrder::class, ['pageId' => $this->page->id])->assertDontSeeHtml('wire:model.blur="note"');
});

it('keeps the whole order form inside one Livewire root, so typed details and totals reach the server (LND-066)', function () {
    $view = file_get_contents(resource_path('views/livewire/storefront/landing-order.blade.php'));
    // The first thing the view prints must be its root element: a Blade "@if" first would make Livewire
    // adopt a smaller element inside it, and everything outside that element stops working in the browser.
    $firstOutput = collect(explode("\n", preg_replace(['/@php.*?@endphp/s', '/\{\{--.*?--\}\}/s'], '', $view)))->map(fn ($l) => trim($l))->first(fn ($l) => $l !== '');
    expect($firstOutput)->toBe('<div data-landing-order>');

    $html = $this->get('/landing/'.$this->page->slug)->assertOk()->getContent();
    expect($html)->toMatch('/<div wire:[^>]*data-landing-order|<div data-landing-order[^>]*wire:/')
        ->and(substr_count($html, 'data-landing-order'))->toBe(1);
});

it('applies the minimum order amount to landing page orders', function () {
    settings()->set('checkout.min_order_amount', 60000);
    $form = Livewire::test(LandingOrder::class, ['pageId' => $this->page->id])
        ->set('name', 'Landing Buyer')->set('phone', '01812345678')->set('address', 'House 5')->set('districtId', $this->dhakaId)
        ->call('placeOrder')->assertSee('The minimum order amount is');
    expect(Order::query()->count())->toBe(0);

    $form->call('increment', $this->oilOffer->id)->call('placeOrder')->assertSet('error', null);
    expect(Order::query()->count())->toBe(1);
});
