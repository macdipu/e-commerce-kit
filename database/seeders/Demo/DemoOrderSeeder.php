<?php

namespace Database\Seeders\Demo;

use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Settings\AppMode;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Sample customers and orders in different statuses, created through the
 * real PlaceOrder action so stock and counters stay consistent.
 * Names and numbers are fictional (01700-000xxx range).
 */
class DemoOrderSeeder extends Seeder
{
    public const ORDERS = 28;

    public function run(PlaceOrder $placeOrder, OrderStatusService $status): void
    {
        AppMode::assertDemo('Demo orders');

        if (Order::query()->exists() || ! Product::query()->exists()) {
            return;
        }

        $dhaka = District::query()->where('name', 'Dhaka')->first();
        $mirpur = Thana::query()->where('district_id', $dhaka?->id)->where('name', 'Mirpur')->first();
        $ctg = District::query()->where('name', 'Chattogram')->first();
        $sylhet = District::query()->where('name', 'Sylhet')->first();

        $customers = [
            ['Ayesha Rahman', '01700000101', 'House 12, Road 5, Section 10', $dhaka, $mirpur],
            ['Tanvir Hasan', '01700000102', 'Flat 4B, Agrabad C/A', $ctg, null],
            ['Nusrat Jahan', '01700000103', 'Zindabazar, near the mosque', $sylhet, null],
            ['Rafiq Islam', '01700000104', 'Holding 33, Block C, Section 2', $dhaka, $mirpur],
            ['Sumaiya Akter', '01700000105', 'Halishahar H Block', $ctg, null],
            ['Mahmud Chowdhury', '01700000106', 'House 7, Road 2, Upashahar', $sylhet, null],
            ['Farhana Begum', '01700000107', 'Flat 6C, Section 11', $dhaka, $mirpur],
            ['Imran Hossain', '01700000108', 'Nasirabad Housing, Road 3', $ctg, null],
            ['Shirin Khatun', '01700000109', 'House 41, Pallabi', $dhaka, $mirpur],
        ];
        $flows = [
            [OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped, OrderStatus::Delivered],
            [OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped, OrderStatus::Delivered],
            [OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped],
            [OrderStatus::Confirmed],
            [],
            [OrderStatus::OnHold],
            [OrderStatus::Cancelled],
            [OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped, OrderStatus::Returned],
        ];

        $products = Product::query()->visible()->with('variants')->where('type', '!=', 'bundle')->orderBy('id')->get();
        $products = $products->where('stock', '>=', 10)->values(); // the "low stock" sample must stay low, not sell out
        $rng = new Randomizer(new Mt19937(2026)); // same sample orders on every demo shop

        foreach (range(0, self::ORDERS - 1) as $i) {
            [$name, $phone, $address, $district, $thana] = $customers[$i % count($customers)];
            $items = collect($rng->shuffleArray($products->all()))->take($rng->getInt(1, 3))->map(function (Product $p) use ($rng) {
                $variant = $p->isVariable() ? $p->variants->where('stock', '>', 3)->first() : null;
                if (($p->isVariable() && ! $variant) || (! $p->isVariable() && $p->stock < 3)) {
                    return null;
                }

                return ['product_id' => $p->id, 'variant_id' => $variant?->id, 'quantity' => $rng->getInt(1, 2)];
            })->filter()->values()->all();

            if ($items === []) {
                continue;
            }

            $order = $placeOrder->handle(new OrderRequest(
                checkoutToken: (string) Str::uuid(),
                items: $items,
                name: $name,
                phone: $phone,
                address: $address,
                districtId: $district?->id,
                thanaId: $thana?->id,
                note: $i === 2 ? 'Please call before delivery' : null,
            ));

            // Spread orders over the last four weeks, oldest first.
            $order->forceFill(['placed_at' => now()->subDays(self::ORDERS - 1 - $i)->subHours($rng->getInt(1, 8))])->save();

            foreach ($flows[$i % count($flows)] as $next) {
                $status->transition($order, $next, null, 'Demo data');
            }
        }
    }
}
