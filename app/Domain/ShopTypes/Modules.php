<?php

namespace App\Domain\ShopTypes;

use App\Domain\Branches\Models\Branch;
use App\Domain\Catalog\Models\Product;
use App\Domain\Expiry\Models\StockBatch;
use App\Domain\Handover\Handover;
use App\Domain\Handover\Models\DiningTable;
use App\Domain\Handover\Models\TimeSlot;
use App\Domain\Orders\Models\Order;
use App\Domain\Riders\Models\RiderCash;
use App\Domain\Wholesale\Models\CustomerGroup;

/**
 * Parts only some shops need, each with one switch (Settings → Shop setup). Off: its menu item, pages,
 * permissions and boxes are hidden, in the admin and in the shop. Nothing is deleted, so switching on again
 * brings all back. Only list a module here when it is built. Routes use the "module:<key>" middleware.
 * (Size charts were the first; since 2026-12-23 they are Table specifications, which every shop has.)
 */
class Modules
{
    /** @var array<string, array{name: string, about: string, default: bool}> default: on or off in a shop that never chose */
    public const LIST = [
        'counter' => ['name' => 'Counter sales', 'about' => 'Sell to people who walk into your shop: scan or search, take cash, bKash or card, print a receipt. Uses the same stock as the website.', 'default' => false],
        'pickup' => ['name' => 'Collect from the shop', 'about' => 'Customers can choose to collect their order from your shop, without a delivery charge. You mark it ready, then handed over.', 'default' => false],
        'slots' => ['name' => 'Delivery and pickup times', 'about' => 'Customers choose a day and time from the times you set, each with a limit on orders if you like.', 'default' => false],
        'restaurant' => ['name' => 'Restaurant', 'about' => 'Opening hours, “sold out today”, tables with a QR code to order from, and a kitchen screen.', 'default' => false],
        'riders' => ['name' => 'Own delivery staff', 'about' => 'Your own people bring orders: they see their deliveries on their phone, and you see the cash each of them holds.', 'default' => false],
        'branches' => ['name' => 'Branches and warehouses', 'about' => 'Stock for each place, moving goods between them, and staff who only see their own branch. The website sells from the main branch.', 'default' => false],
        'expiry' => ['name' => 'Expiry dates', 'about' => 'For food, medicine and cosmetics: note the date and batch of goods that come in, and see what expires soon.', 'default' => false],
        'digital' => ['name' => 'Products sent online', 'about' => 'E-books, courses, software or designs: files or a link that customers get on their order page as soon as they paid. No address or courier.', 'default' => false],
        'bookings' => ['name' => 'Bookings', 'about' => 'Services with a time, such as a haircut, a class or a repair visit: customers choose a free time, and you see who comes when.', 'default' => false],
        'age' => ['name' => 'Age limits', 'about' => 'Products only for people from a certain age: customers confirm it when they order, and invoices say to check it.', 'default' => false],
        'vat' => ['name' => 'VAT', 'about' => 'Shows how much of your prices is VAT, on invoices and the Profit page, with rates you enter. Prices and totals stay the same. Ask your accountant which rates apply.', 'default' => false],
        'wholesale' => ['name' => 'Wholesale prices', 'about' => 'Groups of customers with their own prices: a percentage off, or a price per product and quantity. They see them after signing in.', 'default' => false],
        'due' => ['name' => 'Buying on account', 'about' => 'Customers you approve take goods now and pay later, up to a limit you set. You see who owes what and record what they pay.', 'default' => false],
    ];

    /** @return array<string, array{name: string, about: string, default: bool}> */
    public static function list(): array
    {
        return self::LIST;
    }

    public static function on(string $key): bool
    {
        $module = self::list()[$key] ?? null;

        return $module !== null && (bool) settings('modules.'.$key, $module['default']);
    }

    /** Does the shop already have something in it? */
    public static function inUse(string $key): bool
    {
        return match ($key) {
            'counter' => Order::query()->where('source', Order::COUNTER)->exists(),
            'pickup' => Order::query()->where('handover', Handover::PICKUP)->exists(),
            'slots' => TimeSlot::query()->exists(),
            'restaurant' => DiningTable::query()->exists(),
            'riders' => RiderCash::query()->exists() || Order::query()->whereNotNull('rider_id')->exists(),
            'branches' => Branch::query()->where('is_main', false)->exists(),
            'expiry' => StockBatch::query()->exists(),
            'digital' => Product::query()->where('kind', 'online')->exists(),
            'bookings' => Product::query()->where('kind', 'booking')->exists(),
            'age' => Product::query()->whereNotNull('min_age')->exists(),
            'vat' => (int) settings('vat.rate', 0) > 0 || Product::query()->where('vat_rate', '>', 0)->exists(),
            'wholesale' => CustomerGroup::query()->exists(),
            'due' => Order::query()->where('payment_method', Order::ACCOUNT)->exists(),
            default => false,
        };
    }
}
