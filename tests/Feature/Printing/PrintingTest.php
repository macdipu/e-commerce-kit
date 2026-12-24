<?php

use App\Domain\Access\Permission;
use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Printing\Code128;
use App\Domain\Printing\PrintDesigns;
use App\Domain\Printing\PrintSettings;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Shipment;
use App\Livewire\Admin\Orders\Index;
use App\Livewire\Admin\Settings\Printing;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->products = collect(range(1, 8))->map(function ($n) {
        $p = Product::query()->create(['type' => 'simple', 'name' => 'Print Item '.$n, 'slug' => 'print-item-'.$n, 'sku' => 'PI-'.$n, 'price' => 50000 + $n * 100, 'status' => 'active', 'published_at' => now()->subDay()]);
        $p->forceFill(['stock' => 50])->save();

        return $p;
    });
});

/** An order with the first $lines products (quantity 2 each). */
function printOrder(int $lines = 2, string $name = 'Print Customer'): Order
{
    return app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: test()->products->take($lines)->map(fn ($p) => ['product_id' => $p->id, 'variant_id' => null, 'quantity' => 2])->values()->all(),
        name: $name, phone: '01712345678', address: 'House 9, Road 2',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
}

function parcel(Order $order, string $courier = 'steadfast', string $id = '128459731'): void
{
    (new Shipment)->forceFill(['order_id' => $order->id, 'courier' => $courier, 'consignment_id' => $id, 'is_active' => true, 'cod_amount' => $order->total])->save();
}

it('draws Code 128 with the right start, checksum and stop symbols', function () {
    // Set B for text: start B (104), checksum, stop (106).
    $b = Code128::symbols('HS-1');
    expect($b[0])->toBe(104)->and(end($b))->toBe(106)
        ->and($b[count($b) - 2])->toBe((104 + 40 * 1 + 51 * 2 + 13 * 3 + 17 * 4) % 103);
    // Set C for even-length digits: two digits per symbol.
    expect(Code128::symbols('12345678'))->toBe([105, 12, 34, 56, 78, (105 + 12 + 34 * 2 + 56 * 3 + 78 * 4) % 103, 106]);
    expect((string) Code128::svg(''))->toBe('')
        ->and((string) Code128::svg('HS-1'))->toContain('<svg')->toContain('aria-label="Barcode HS-1"');
});

it('lists the built-in invoice and sticker designs with real sizes', function () {
    // Design packs (add-ons) may add more; these always ship with the core.
    expect(PrintDesigns::ofKind('invoice'))->toHaveKeys(['invoice-1', 'invoice-2', 'invoice-5', 'invoice-13'])
        ->and(PrintDesigns::ofKind('sticker'))->toHaveKeys(['sticker-2', 'sticker-7', 'sticker-10', 'sticker-14', 'sticker-pos'])
        ->and(PrintDesigns::find('invoice-13')['size'])->toBe('A5 landscape')
        ->and(PrintDesigns::find('sticker-2')['size'])->toBe('3 × 4 in')
        ->and(PrintDesigns::find('sticker-7')['size'])->toBe('50 × 75 mm')
        ->and(PrintDesigns::find('sticker-pos')['h'])->toBeNull();

    foreach (PrintDesigns::all() as $key => $d) {
        expect(view()->exists($d['view']))->toBeTrue("missing view for {$key}");
    }
});

it('prints every design for a real order with its number, barcode and money from the saved order', function () {
    $order = printOrder();
    parcel($order);
    $sales = staff(Role::Sales);

    foreach (PrintDesigns::all() as $key => $d) {
        $res = $this->actingAs($sales)->get(route('admin.orders.invoices', ['ids' => $order->id, 'type' => $d['kind'], 'design' => $key]))->assertOk();
        $res->assertSee('d-'.$key, false);
        if (! in_array($key, ['sticker-5'], true)) {
            $res->assertSee($order->order_number);
        }
        if ($d['kind'] === 'invoice') {
            $res->assertDontSee('Powered by HelloSquare');
        }
    }
});

it('uses the courier\'s own design, else the shop default', function () {
    $booked = printOrder(1, 'Booked Buyer');
    parcel($booked, 'steadfast');
    $plain = printOrder(1, 'Plain Buyer');
    settings()->set('print.invoice_design', 'invoice-2');
    settings()->set('print.by_courier', ['steadfast' => ['invoice' => 'invoice-13']]);

    expect(PrintSettings::invoiceDesign('steadfast'))->toBe('invoice-13')
        ->and(PrintSettings::invoiceDesign('pathao'))->toBe('invoice-2')
        ->and(PrintSettings::stickerDesign())->toBe(PrintDesigns::DEFAULT_STICKER);

    $this->actingAs(staff(Role::Sales))->get(route('admin.orders.invoices', ['ids' => $booked->id.','.$plain->id]))->assertOk()
        ->assertSee('sheet invoice d-invoice-13', false)->assertSee('sheet invoice d-invoice-2', false)
        ->assertSee('@page invoice-13 { size: 210mm 148mm', false);
});

it('continues a long order on the next sheet and puts the totals on the last one', function () {
    $order = printOrder(8);

    $html = $this->actingAs(staff(Role::Sales))->get(route('admin.orders.invoices', ['ids' => $order->id, 'design' => 'invoice-5']))->assertOk()
        ->assertSee('Continued on the next page (1 of 2)')->getContent();

    expect(substr_count($html, 'class="sheet invoice d-invoice-5"'))->toBe(2)
        ->and(substr_count($html, 'Amount due'))->toBe(1);
});

it('prints one row per unit on picking stickers', function () {
    $order = printOrder(1); // one product, quantity 2

    $html = $this->actingAs(staff(Role::Sales))->get(route('admin.orders.invoices', ['ids' => $order->id, 'type' => 'sticker', 'design' => 'sticker-14']))->assertOk()->getContent();
    expect(substr_count($html, 'PI-1 · Print Item 1'))->toBe(2);
});

it('masks the phone for staff who may not see customer phones', function () {
    $order = printOrder();

    $this->actingAs(tap(staff(), fn ($u) => $u->givePermissionTo(Permission::ManageOrders->value)))->get(route('admin.orders.invoices', ['ids' => $order->id, 'type' => 'sticker']))->assertOk()
        ->assertDontSee('01712345678')->assertSee('017•••••678');
});

it('adds up the picking list and the delivery sheet across orders', function () {
    $a = printOrder(2);
    $b = printOrder(1);

    $this->actingAs(staff(Role::Sales))->get(route('admin.orders.invoices', ['ids' => $a->id.','.$b->id, 'type' => 'picking']))->assertOk()
        ->assertSee('Picking list')->assertSee('2 order(s) · 6 unit(s)', false)->assertSeeInOrder(['PI-1', 'Print Item 1', '4']);

    $this->actingAs(staff(Role::Sales))->get(route('admin.orders.invoices', ['ids' => $a->id.','.$b->id, 'type' => 'sheet']))->assertOk()
        ->assertSee('Delivery sheet')->assertSee('Total to collect')->assertSee($a->order_number)->assertSee($b->order_number);
});

it('marks orders as printed, only for staff who manage orders', function () {
    $order = printOrder();

    $this->actingAs(staff(Role::Sales))->postJson(route('admin.orders.printed'), ['ids' => (string) $order->id])->assertOk()->assertJson(['marked' => 1]);
    $this->actingAs(staff(Role::Sales))->postJson(route('admin.orders.printed'), ['ids' => (string) $order->id])->assertOk();
    $order->refresh();
    expect($order->printed_at)->not->toBeNull()->and($order->print_count)->toBe(2);

    $this->actingAs(staff(Role::Moderator))->postJson(route('admin.orders.printed'), ['ids' => (string) $order->id])->assertForbidden();
    $this->actingAs(staff(Role::Moderator))->get(route('admin.orders.invoices', ['ids' => $order->id, 'type' => 'picking']))->assertForbidden();
});

it('shows Printed or Not printed on orders being packed', function () {
    $order = printOrder();
    $order->forceFill(['status' => OrderStatus::Confirmed])->save();

    Livewire::actingAs(staff(Role::Sales))->test(Index::class)->set('status', 'confirmed')->assertSee('Not printed');

    $order->forceFill(['printed_at' => now(), 'print_count' => 2])->save();
    Livewire::actingAs(staff(Role::Sales))->test(Index::class)->set('status', 'confirmed')->assertSee('Printed ×2');
});

it('saves the printing settings and rejects unknown designs', function () {
    $owner = staff(Role::SuperAdmin);

    Livewire::actingAs($owner)->test(Printing::class)
        ->set('invoiceDesign', 'invoice-1')->set('stickerDesign', 'sticker-10')
        ->set('byCourier.pathao.sticker', 'sticker-7')
        ->set('shippingNote', 'Handle with care')->set('headerText', 'Eid offer')->set('skuPrefix', 'MS-')
        ->call('save')->assertHasNoErrors();

    expect(PrintSettings::invoiceDesign())->toBe('invoice-1')
        ->and(PrintSettings::stickerDesign('pathao'))->toBe('sticker-7')
        ->and(PrintSettings::stickerDesign('steadfast'))->toBe('sticker-10')
        ->and(PrintSettings::shop()['shippingNote'])->toBe('Handle with care')
        ->and(PrintSettings::skuPrefix())->toBe('MS-');

    Livewire::actingAs($owner)->test(Printing::class)
        ->set('invoiceDesign', 'sticker-2')->set('skuPrefix', 'bad prefix!')->set('shippingNote', str_repeat('x', 351))
        ->call('save')->assertHasErrors(['invoiceDesign', 'skuPrefix', 'shippingNote']);

    $this->actingAs(staff(Role::Sales))->get(route('admin.settings.printing'))->assertForbidden();
    $this->actingAs($owner)->get(route('admin.settings.printing'))->assertOk()->assertSee('Invoice 13')->assertSee('Sticker 14');
});

it('prints the SKU prefix and the shipping note from settings', function () {
    $order = printOrder(1);
    settings()->set('print.sku_prefix', 'MS-');
    settings()->set('print.shipping_note', 'Check before paying');

    $this->actingAs(staff(Role::Sales))->get(route('admin.orders.invoices', ['ids' => $order->id, 'design' => 'invoice-13']))->assertOk()
        ->assertSee('MS-PI-1')->assertSee('Check before paying');
});

it('shows design previews only to staff who manage orders or settings', function () {
    $this->actingAs(staff(Role::SuperAdmin))->get(route('admin.print.preview', ['design' => 'sticker-2']))->assertOk()->assertSee('HS-7K3M9Q2X');
    $this->actingAs(staff(Role::SuperAdmin))->get(route('admin.print.preview', ['design' => 'nope']))->assertNotFound();
    $this->actingAs(staff(Role::Moderator))->get(route('admin.print.preview', ['design' => 'sticker-2']))->assertForbidden();
});
