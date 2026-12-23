<?php

use App\Domain\Access\Role;
use App\Domain\Branches\Models\Branch;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImport;
use App\Domain\Catalog\Models\StockCount;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Content\Models\Page;
use App\Domain\Customers\Models\Customer;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Orders\Models\Order;
use App\Domain\Purchasing\Models\Purchase;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Shipping\Models\CourierPayout;
use App\Domain\Shipping\Models\District;
use App\Domain\Wholesale\Models\CustomerGroup;
use App\Models\User;
use Database\Seeders\LocationSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;

use function Livewire\invade;

/*
| Every admin page and every button behind it, tried by people who may not use it.
| New pages and actions are picked up automatically.
*/

beforeEach(function () {
    Http::preventStrayRequests();
    Mail::fake();
    Storage::fake('public');
    $this->seed(LocationSeeder::class);
    foreach (['pickup', 'slots', 'restaurant', 'riders', 'branches', 'wholesale', 'due', 'expiry', 'digital', 'bookings', 'age', 'vat'] as $module) {
        settings()->set('modules.'.$module, true);
    }
    settings()->set('modules.counter', true); // so its screens open; staff without the permission still get 403
});

/** @return array<class-string, mixed> one record for every model an admin page can open */
function sweepRecords(): array
{
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Ghee', 'slug' => 'ghee', 'price' => 100000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $product->forceFill(['stock' => 10])->save();
    $order = app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: [['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Test Buyer', phone: '01700000000', address: 'House 1, Road 1',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
    $landing = (new LandingPage)->forceFill(['title' => 'Ghee offer', 'slug' => 'ghee-offer', 'status' => 'draft']);
    $landing->save();
    $page = (new Page)->forceFill(['title' => 'About', 'slug' => 'about-sweep', 'body' => 'Text']);
    $page->save();
    $payout = (new CourierPayout)->forceFill(['courier' => 'steadfast', 'reference' => 'SWEEP-1', 'paid_on' => now()->toDateString(), 'received_amount' => 100000]);
    $payout->save();
    $import = (new ProductImport)->forceFill(['file_name' => 'list.csv', 'items' => []]);
    $import->save();
    $supplier = Supplier::query()->create(['name' => 'Sweep Traders']);
    $purchase = Purchase::query()->create(['number' => 'PO-SWEEP', 'supplier_id' => $supplier->id, 'ordered_on' => now()->toDateString()]);

    return [
        Product::class => $product->refresh(), Order::class => $order, Customer::class => Customer::query()->findOrFail($order->customer_id),
        LandingPage::class => $landing, Page::class => $page, CourierPayout::class => $payout, ProductImport::class => $import, User::class => staff(Role::Sales), RoleModel::class => RoleModel::findByName(Role::Sales->value),
        Supplier::class => $supplier, Purchase::class => $purchase,
        CustomerGroup::class => CustomerGroup::query()->create(['name' => 'Resellers']),
        Branch::class => Branch::query()->where('is_main', true)->firstOrFail(),
        StockCount::class => StockCount::query()->create(['number' => 'SC-SWEEP', 'scope' => 'All products']),
    ];
}

it('ACC-050 opens every admin page for the roles that may see it and refuses the others', function (Role $role) {
    $records = sweepRecords();
    $ownRules = ['admin.phone.lookup']; // checks inside the controller; has its own tests
    $byName = [];
    foreach ($records as $class => $record) {
        $byName[Str::camel(class_basename($class))] = $record;
    }
    $user = staff($role);
    $wrong = [];

    foreach (Route::getRoutes() as $route) {
        $name = (string) $route->getName();
        if (! str_starts_with($name, 'admin.') || ! in_array('GET', $route->methods(), true) || in_array($name, $ownRules, true)) {
            continue;
        }
        $params = [];
        foreach ($route->parameterNames() as $parameter) {
            $record = $byName[$parameter] ?? null;
            if ($record === null) {
                continue 2; // file and template names have their own tests
            }
            $params[$parameter] = $record->{$route->bindingFieldFor($parameter) ?? $record->getRouteKeyName()};
        }
        $needs = collect($route->gatherMiddleware())->filter(fn ($m) => is_string($m) && str_starts_with($m, 'can:'))->map(fn ($m) => substr($m, 4));
        $allowed = $needs->every(fn ($permission) => $user->can($permission));

        $status = $this->actingAs($user)->get(route($name, $params))->getStatusCode();
        if ($allowed ? $status >= 400 && ! ($status === 403 && $needs->isEmpty()) && $status !== 404 : $status !== 403) {
            $wrong[] = "$name: $status, ".($allowed ? 'should open' : 'should be forbidden');
        }
    }

    expect($wrong)->toBe([]);
})->with(Role::cases());

/**
 * Actions that only change what is on the person's own screen (nothing is read from or written to
 * the shop), so they need no permission. A new action is refused by the test until it checks a
 * permission or is added here on purpose. Whatever is listed may never write to the database.
 */
const SCREEN_ONLY = [
    'AuditLogs\Index' => ['clearFilters'],
    'Branches\Index' => ['cancel'],
    'Wholesale\Show' => ['cancel'],
    'Bookings\Index' => ['cancel', 'startMove'],
    'Expiry\Index' => ['cancel', 'startThrow'],
    'Branches\Show' => ['open'],
    'Branches\Transfer' => ['removeLine'],
    'Categories\Index' => ['cancel'],
    'Content\Banners' => ['cancel'],
    'Customers\CartsWishlists' => ['openSms', 'closeSms', 'sendSms', 'smsRecipient'], // openSms checks the record's own permission; the rest need an opened record
    'Customers\Show' => ['openSms', 'closeSms', 'sendSms', 'smsRecipient'],
    'Landing\Design' => ['go', 'startPhotos'],
    'Landing\Edit' => ['addSection', 'insertSection', 'moveSection', 'sortSection', 'duplicateSection', 'removeSection', 'addListItem', 'removeListItem', 'setUploadTarget', 'addProduct', 'removeProduct', 'selectSection'],
    'Marketing\Coupons' => ['cancel'],
    'Marketing\Offers' => ['addItem', 'removeItem', 'addTier', 'removeTier', 'cancel'],
    'Finance\Expenses' => ['cancelEdit'],
    'Finance\Profit' => ['setTab'],
    'Counter\Drawers' => ['startClose', 'cancelClose'],
    'Purchases\Form' => ['removeLine'],
    'Purchases\Index' => ['setTab'],
    'Purchases\Show' => ['startReceive', 'cancelReceive', 'startPay', 'cancelPay'],
    'StockCounts\Index' => ['startNew', 'cancelNew'],
    'StockCounts\Show' => ['setTab'],
    'Suppliers\Index' => ['startEdit', 'cancelEdit'],
    'Suppliers\Show' => ['startPay', 'cancelPay'],
    'Counter\Sell' => ['changeQuantity', 'removeItem', 'clear', 'startClose', 'cancelClose', 'startReturn', 'cancelReturn'],
    'OrderQuestions\Index' => ['cancel', 'addProduct', 'removeProduct'],
    'Orders\Create' => ['removeItem'],
    'Orders\Edit' => ['removeItem', 'autoDelivery'],
    'Orders\Index' => ['openSms', 'closeSms', 'sendSms', 'smsRecipient'],
    'Orders\ProductPicker' => ['close'],
    'OrderRequests\Index' => ['setTab'],
    'Orders\Returns' => ['cancelReceive'],
    'Orders\Show' => ['stopEdit', 'cancelAsk'],
    'ProductDetails\Index' => ['cancel', 'addPasted', 'addChoice', 'removeChoice', 'moveChoice', 'addColumn', 'removeColumn', 'addRow', 'removeRow'],
    'Products\Form' => ['tableOwn', 'tableStandard', 'tableAddRow', 'tableRemoveRow', 'setColour', 'setPhotoFor', 'variantsWith', 'pickCategory', 'pickSubCategory', 'removeCategory', 'startVariations', 'addOption', 'removeOption', 'generateVariants', 'removeVariant', 'addBundleItem', 'removeBundleItem', 'removeImage', 'moveImage', 'removeUpload', 'completion'],
    'Products\Index' => ['setTab', 'closeStock'],
    'Products\PageDesign' => ['addBlock', 'moveBlock', 'duplicateBlock', 'removeBlock'],
    'Profile' => ['discard', 'saveProfile', 'removePhoto', 'changePassword', 'enableTwoFactor', 'confirmTwoFactor', 'regenerateRecoveryCodes', 'revealRecoveryCodes', 'disableTwoFactor', 'askSignOut', 'signOutDevices'], // the person's own account
    'Questions\Index' => ['cancelAdd'],
    'Reviews\Index' => ['cancelAdd'],
    'Settings\CustomerSignIn' => ['useSuggestedLimits'],
    'Settings\Delivery' => ['addZone', 'removeZone'],
    'Settings\Fraud' => ['addBand', 'removeBand'],
    'Settings\ShopSetup' => ['cancel'],
    'Settings\Storefront' => ['endPreview', 'closeBlock', 'addBlockProduct', 'removeBlockProduct'],
    'Riders\MyDeliveries' => ['startFailing'],
    'Settings\Times' => ['addSlot', 'removeSlot'],
    'Settings\Words' => ['cancel'],
];

dataset('admin components', function () {
    $root = dirname(__DIR__, 3).'/app/Livewire/Admin';
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        $class = 'App\\Livewire\\Admin\\'.str_replace(['/', '\\', '.php'], ['\\', '\\', ''], substr((string) $file, strlen($root) + 1));
        if (is_subclass_of($class, Component::class)) {
            yield class_basename(dirname(str_replace('\\', '/', $class))).'/'.class_basename($class) => [$class];
        }
    }
});

it('ACC-051 refuses every action to someone whose permissions were taken away while the page was open', function (string $class) {
    $records = sweepRecords();
    $reflection = new ReflectionClass($class);
    $mount = [];
    if ($reflection->hasMethod('mount')) {
        foreach ($reflection->getMethod('mount')->getParameters() as $parameter) {
            $record = $records[(string) ltrim((string) $parameter->getType(), '?')] ?? null;
            if ($record) {
                $mount[$parameter->getName()] = $record;
            }
        }
    }

    $page = Livewire::actingAs(staff(Role::SuperAdmin))->test($class, $mount);
    $this->actingAs(staff());

    $writes = [];
    DB::listen(function ($query) use (&$writes) {
        if (preg_match('/^\s*(insert|update|delete|replace)\b/i', $query->sql) && ! preg_match('/`(cache|cache_locks|sessions)`/', $query->sql)) {
            $writes[] = Str::limit($query->sql, 120);
        }
    });

    $open = [];
    foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        $file = str_replace('\\', '/', (string) $method->getFileName());
        if ($method->isStatic() || ! str_contains($file, '/app/Livewire/Admin/')
            || preg_match('/^(mount|render|boot|booted|hydrate|dehydrate|updat(ed|ing)[A-Z]?.*|rules|messages|validationAttributes|__.*)$/', $method->getName())) {
            continue;
        }
        $arguments = [];
        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && ! $type->isBuiltin()) {
                continue;
            }
            $arguments[] = match ((string) ltrim((string) $type, '?')) {
                'int' => 1, 'bool' => true, 'array' => [], default => 'x',
            };
        }
        $writes = [];
        try {
            $status = invade((clone $page)->call($method->getName(), ...$arguments))->lastState->getResponse()->getStatusCode();
        } catch (ModelNotFoundException) {
            $status = 404;
        } catch (Throwable $e) {
            $status = class_basename($e).': '.Str::limit($e->getMessage(), 90);
        }
        $screenOnly = in_array($method->getName(), SCREEN_ONLY[Str::after($class, 'Admin\\')] ?? [], true);
        if ($status !== 403 && (! $screenOnly || ($writes && ! str_ends_with($class, '\\Profile')))) {
            $open[] = $method->getName().' ('.$status.')'.($writes ? ' WRITES '.implode(' | ', $writes) : '');
        }
    }

    expect($open)->toBe([]);
})->with('admin components');
