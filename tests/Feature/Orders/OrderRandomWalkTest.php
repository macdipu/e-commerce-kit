<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Exceptions\InsufficientStock;
use App\Domain\Catalog\Models\InventoryMovement;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderEditor;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Payments\Gateways\MockGateway;
use App\Domain\Payments\Gateways\PaymentException;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\PaymentService;
use App\Domain\Shipping\Models\District;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;

/*
| Orders taken through random, legal and illegal, steps. After every step the stock, the money and
| the customer's counters must add up from the records themselves. The seed is in the failure text,
| so a failing walk can be repeated exactly.
*/

const WALK_STOCK = [40, 3, 15];

function walkProblems(array $products): array
{
    $bad = [];
    $orders = Order::query()->with('items')->get();

    foreach ($products as $i => $product) {
        $out = $orders->filter(fn (Order $o) => ! $o->stock_restored || $o->return_condition === 'damaged')
            ->sum(fn (Order $o) => $o->items->where('product_id', $product->id)->sum('quantity'));
        $stock = (int) $product->fresh()->stock;
        if ($stock !== WALK_STOCK[$i] - $out) {
            $bad[] = "stock of product $i is $stock, orders say ".(WALK_STOCK[$i] - $out);
        }
        if ($stock !== WALK_STOCK[$i] + (int) InventoryMovement::query()->where('product_id', $product->id)->sum('change')) {
            $bad[] = "stock history of product $i does not add up";
        }
        if ($stock < 0) {
            $bad[] = "product $i oversold";
        }
    }

    foreach ($orders as $o) {
        $n = $o->order_number.' ('.$o->status->value.')';
        $payments = Payment::query()->where('order_id', $o->id)->whereIn('status', ['paid', 'refunded'])->get();
        $money = (int) $payments->sum('amount') - (int) Refund::query()->whereIn('payment_id', $payments->pluck('id'))->where('status', '!=', 'failed')->sum('amount');
        if ($o->paid_amount !== $money) {
            $bad[] = "$n paid_amount {$o->paid_amount}, payments say $money";
        }
        if ($o->total !== $o->subtotal - $o->discount_amount + $o->delivery_charge || $o->subtotal !== (int) $o->items->sum('line_total')) {
            $bad[] = "$n totals do not add up";
        }
        $expected = $o->paid_amount >= $o->total ? ['paid'] : ($o->paid_amount > 0 ? ['partial'] : ['unpaid', 'refunded']);
        if (! in_array($o->payment_status, $expected, true)) {
            $bad[] = "$n payment status {$o->payment_status} with {$o->paid_amount} of {$o->total} paid";
        }
    }

    foreach (Customer::query()->get() as $c) {
        $own = $orders->where('customer_id', $c->id);
        $count = fn (OrderStatus ...$s) => $own->filter(fn (Order $o) => in_array($o->status, $s, true))->count();
        $expected = [
            'orders_count' => $own->count(),
            'delivered_count' => $count(OrderStatus::Delivered, OrderStatus::PartialDelivered),
            'cancelled_count' => $count(OrderStatus::Cancelled, OrderStatus::Fraud),
            'returned_count' => $count(OrderStatus::Returned, OrderStatus::Returning, OrderStatus::FailedDelivery),
            'total_spent' => (int) $own->filter(fn (Order $o) => $o->status === OrderStatus::Delivered)->sum('total'),
        ];
        foreach ($expected as $column => $value) {
            if ((int) $c->{$column} !== $value) {
                $bad[] = "customer {$c->phone} $column {$c->{$column}}, orders say $value";
            }
        }
    }

    return $bad;
}

it('ORD-090 keeps stock, money and counters right through random steps', function (int $seed) {
    $this->seed(LocationSeeder::class);
    $dhaka = (int) District::query()->where('name', 'Dhaka')->value('id');
    $rand = new Randomizer(new Mt19937($seed));
    $pick = fn (array $list) => $list[$rand->getInt(0, count($list) - 1)];
    $by = staff(Role::Admin);
    $this->actingAs($by);

    $products = [];
    foreach (WALK_STOCK as $i => $stock) {
        $p = Product::query()->create(['type' => 'simple', 'name' => "Item $i", 'slug' => "item-$i", 'price' => 50000 + $i * 12345, 'status' => 'active', 'published_at' => now()->subDay()]);
        $p->forceFill(['stock' => $stock])->save();
        $products[] = $p;
    }
    $phones = ['01700000001', '01700000002', '01700000003'];
    $trail = [];

    for ($step = 0; $step < (int) (getenv('WALK_STEPS') ?: 70); $step++) {
        $order = Order::query()->with('items')->orderBy('id')->get()->pipe(fn ($all) => $all->isEmpty() ? null : $all[$rand->getInt(0, $all->count() - 1)]);
        $do = $order ? $pick(['place', 'status', 'status', 'status', 'fix', 'edit', 'edit', 'pay', 'pay', 'refund', 'refund']) : 'place';
        $what = $do;
        try {
            switch ($do) {
                case 'place':
                    $lines = [];
                    foreach ($products as $p) {
                        if ($rand->getInt(0, 1)) {
                            $lines[] = ['product_id' => $p->id, 'variant_id' => null, 'quantity' => $rand->getInt(1, 3)];
                        }
                    }
                    app(PlaceOrder::class)->handle(new OrderRequest(checkoutToken: (string) Str::uuid(), items: $lines, name: 'Walk', phone: $pick($phones), address: 'House 1, Road 1', districtId: $dhaka, thanaId: null, awaitingPayment: (bool) $rand->getInt(0, 1)));
                    break;
                case 'status':
                case 'fix':
                    $to = $pick(OrderStatus::cases());
                    $condition = $pick(OrderStatusService::RETURN_CONDITIONS);
                    $what = "{$order->id} {$order->status->value} $do {$to->value} $condition";
                    app(OrderStatusService::class)->transition($order, $to, $by, null, $do === 'fix', now()->addDay(), $condition);
                    break;
                case 'edit':
                    $rows = [];
                    foreach ($order->items as $item) {
                        if ($rand->getInt(0, 3)) {
                            $rows[] = ['item_id' => $item->id, 'product_id' => $item->product_id, 'variant_id' => null, 'quantity' => $rand->getInt(1, 4)];
                        }
                    }
                    if ($rows === [] || $rand->getInt(0, 2) === 0) {
                        $rows[] = ['item_id' => null, 'product_id' => $pick($products)->id, 'variant_id' => null, 'quantity' => $rand->getInt(1, 3)];
                    }
                    $what = "{$order->id} edit";
                    app(OrderEditor::class)->update($order, $rows, ['name' => 'Walk', 'phone' => $pick($phones), 'address' => 'House 2, Road 2', 'district_id' => $dhaka, 'thana_id' => null, 'note' => null], $rand->getInt(0, 12) * 1000, $rand->getInt(0, 5) * 1000, $by);
                    break;
                case 'pay':
                    $what = "{$order->id} pay";
                    // Two payment pages open at once, both paid: the shop must know it owes money back.
                    $open = array_map(fn () => app(PaymentService::class)->start($order, 'mock', $pick(['full', 'advance_delivery']))['payment'], range(1, $rand->getInt(1, 2)));
                    foreach ($open as $payment) {
                        MockGateway::decide($payment->attempt_id, (bool) $rand->getInt(0, 3));
                        app(PaymentService::class)->process($payment, null, 'return');
                        app(PaymentService::class)->process($payment->fresh(), null, 'reconcile');
                    }
                    break;
                case 'refund':
                    $payment = Payment::query()->where('order_id', $order->id)->whereIn('status', ['paid', 'refunded'])->first();
                    if ($payment) {
                        $amount = $rand->getInt(0, 1) ? $payment->amount : $rand->getInt(1, $payment->amount + 100);
                        $what = "{$order->id} refund $amount";
                        app(PaymentService::class)->refund($payment, $amount, 'walk', $by, (bool) $rand->getInt(0, 1));
                    }
                    break;
            }
            $trail[] = $what;
        } catch (CheckoutException|InvalidArgumentException|InsufficientStock|PaymentException $e) {
            $trail[] = "$what (refused)";
        }
        $problems = walkProblems($products);
        if ($problems) {
            $this->fail("Seed $seed, step $step: ".implode('; ', $problems)."\nLast steps: ".implode(' > ', array_slice($trail, -8)));
        }
    }

    expect(count(array_filter($trail, fn ($t) => ! str_contains($t, 'refused'))))->toBeGreaterThan(10);
})->with(fn () => range(1, (int) (getenv('WALK_SEEDS') ?: 6)));
