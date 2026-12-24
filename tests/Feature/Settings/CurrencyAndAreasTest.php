<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Import\ImportFile;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Models\OrderQuestion;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\PaymentManager;
use App\Domain\Shipping\Models\DeliveryZone;
use App\Domain\Support\Money;
use App\Livewire\Admin\OrderQuestions\Index;
use App\Livewire\Admin\Orders\Create;
use App\Livewire\Admin\Orders\Edit;
use App\Livewire\Admin\Settings\Payments;
use App\Livewire\Storefront\Checkout;
use App\Livewire\Storefront\ProductPurchase;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;

/** Other currencies, customers abroad and a shop without districts. */
function bkashReady(): void
{
    settings()->setMany('payments', ['bkash_enabled' => true, 'bkash_base_url' => 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized',
        'bkash_username' => 'u', 'bkash_password' => 'p', 'bkash_app_key' => 'k', 'bkash_app_secret' => 's']);
}

it('offers taka-only gateways only in a taka shop', function () {
    bkashReady();
    settings()->set('business.currency', 'USD');
    expect(app(PaymentManager::class)->enabled())->not->toHaveKey('bkash');
    Livewire::actingAs(staff(Role::SuperAdmin))->test(Payments::class)->assertSee('Only for shops that sell in BDT');

    settings()->set('business.currency', 'BDT');
    expect(app(PaymentManager::class)->enabled())->toHaveKey('bkash');
    Livewire::actingAs(staff(Role::SuperAdmin))->test(Payments::class)->assertDontSee('Only for shops that sell in BDT');
});

it('reads prices in any shop currency, also when the symbol is a word', function () {
    settings()->set('business.currency_symbol', 'KSh');
    expect(Money::stripCurrency('KSh 1,250'))->toBe(' 1,250')
        ->and(trim(Money::stripCurrency('1250Tk')))->toBe('1250')
        ->and(trim(Money::stripCurrency('C$ 5')))->toBe('5')
        ->and(Money::stripCurrency('KShirt'))->toBe('KShirt');

    Livewire::actingAs(staff(Role::SuperAdmin))->test(Index::class)->call('create')->set('label', 'Extras')->set('kind', 'multi')->set('place', 'product')
        ->set('choices', "Egg = KSh 20\nCheese = 30")->set('maxChoices', '2')->call('save')->assertHasNoErrors();
    expect(OrderQuestion::query()->where('label', 'Extras')->sole()->prices)->toBe(['Egg' => 2000, 'Cheese' => 3000]);
});

it('imports the price columns of its own export', function (string $code) {
    $row = ImportFile::read("Name,SKU,Price ({$code}),Compare-at price ({$code})\nShirt,S1,20,25\n")->rows[0];
    expect($row['price'])->toBe('20')->and($row['compare'])->toBe('25');
})->with(['USD', 'EUR', 'BDT']);

it('sells without districts when none are in the list', function () {
    settings()->set('fraud.mock_courier_enabled', false); // the demo history may ask for an SMS code
    DeliveryZone::query()->create(['name' => 'Everywhere', 'charge' => 500, 'is_default' => true]);

    $product = Product::query()->create(['type' => 'simple', 'name' => 'Mug', 'slug' => 'mug', 'price' => 2000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $product->forceFill(['stock' => 10])->save();
    Livewire::test(ProductPurchase::class, ['productId' => $product->id])->call('addToCart');
    Livewire::test(Checkout::class)->assertDontSeeHtml('id="district"')->assertSee('৳25')
        ->set('name', 'Ann Lee')->set('phone', '+1 415 555 2671')->set('address', '1 Market Street')
        ->call('placeOrder')->assertHasNoErrors();
    $order = Order::query()->sole();
    expect($order->shipping_phone)->toBe('14155552671')->and($order->delivery_charge)->toBe(500)->and($order->total)->toBe(2500);

    $admin = staff(Role::SuperAdmin);
    Livewire::actingAs($admin)->test(Edit::class, ['order' => $order])->set('name', 'Ann B. Lee')->call('save')->assertHasNoErrors()->assertSet('error', null);
    expect($order->refresh()->shipping_name)->toBe('Ann B. Lee')->and($order->delivery_charge)->toBe(500);
    Livewire::actingAs($admin)->test(Create::class)->call('addItem', $product->id)->set('name', 'Bo Ek')->set('phone', '+46 8 123 456 78')->set('address', 'Main road 2')
        ->call('save')->assertHasNoErrors();
    expect(Order::query()->latest('id')->value('total'))->toBe(2500);

    // Called from the order list, WhatsApp opens the number as it is.
    expect(Blade::render('<x-admin.contact-buttons :phone="$p" />', ['p' => $order->shipping_phone]))->toContain('wa.me/14155552671');
});
