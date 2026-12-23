<?php

/*
|--------------------------------------------------------------------------
| Admin panel routes
|--------------------------------------------------------------------------
| Prefixed with ADMIN_PATH, named "admin.*", and protected by auth +
| staff.active (bootstrap/app.php). Every route ALSO needs a permission
| check: route middleware here, and again inside Livewire actions.
*/

use App\Domain\Access\Permission as P;
use App\Domain\Reports\Attention;
use App\Http\Controllers\Admin\AttentionController;
use App\Http\Controllers\Admin\CounterDrawerReportController;
use App\Http\Controllers\Admin\CounterReceiptController;
use App\Http\Controllers\Admin\CountSheetController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\LandingPreviewController;
use App\Http\Controllers\Admin\LandingVideoController;
use App\Http\Controllers\Admin\OrderSearchController;
use App\Http\Controllers\Admin\ProductFileController;
use App\Http\Controllers\Admin\ProductLabelsController;
use App\Http\Controllers\Admin\TableCodesController;
use App\Http\Middleware\StaffHome;
use App\Livewire\Admin;
use Illuminate\Support\Facades\Route;

// Top bar bell: read state. Each item's own permission is checked in AttentionController
// (Attention::definitions), so a person can only mark or open what they may see.
Route::middleware('throttle:60,1,admin.r1')->controller(AttentionController::class)->group(function () {
    $keys = implode('|', array_keys(Attention::definitions()));
    Route::post('/attention/read', 'readAll')->name('attention.read-all');
    Route::post('/attention/{key}/read', 'read')->where('key', $keys)->name('attention.read');
    Route::post('/attention/{key}/open', 'open')->where('key', $keys)->name('attention.open');
});

Route::livewire('/', Admin\Dashboard::class)
    ->middleware(StaffHome::class) // checks the dashboard permission too
    ->name('dashboard');

// Catalog
Route::livewire('/products', Admin\Products\Index::class)
    ->middleware('can:'.P::ManageProducts->value)
    ->name('products.index');
Route::get('/products/labels', ProductLabelsController::class)
    ->middleware('can:'.P::ManageProducts->value)
    ->name('products.labels');
Route::livewire('/products/create', Admin\Products\Form::class)
    ->middleware(['can:'.P::ManageProducts->value, 'can:'.P::CreateProducts->value])
    ->name('products.create');
Route::livewire('/products/import', Admin\ProductImport\Create::class)
    ->middleware(['can:'.P::ManageProducts->value, 'can:'.P::CreateProducts->value, 'can:'.P::EditProducts->value])
    ->name('products.import');
Route::livewire('/products/import/{import}', Admin\ProductImport\Show::class)
    ->middleware(['can:'.P::ManageProducts->value, 'can:'.P::CreateProducts->value, 'can:'.P::EditProducts->value])
    ->name('products.import.show');
Route::livewire('/products/{product}/edit', Admin\Products\Form::class)
    ->middleware(['can:'.P::ManageProducts->value, 'can:'.P::EditProducts->value])
    ->name('products.edit');
Route::middleware(['can:'.P::ManageProducts->value, 'can:'.P::EditProducts->value])->group(function () {
    Route::livewire('/products/{product}/kind', Admin\Products\Kind::class)->name('products.kind');
    // Files that customers get after paying, uploaded in small pieces.
    Route::post('/products/{product}/files', [ProductFileController::class, 'store'])
        ->middleware(['module:digital', 'throttle:240,1,admin.products.files'])->name('products.files');
});
Route::livewire('/bookings', Admin\Bookings\Index::class)->middleware(['can:'.P::ManageOrders->value, 'module:bookings'])->name('bookings');
Route::livewire('/products/{product}/page', Admin\Products\PageDesign::class)
    ->middleware(['can:'.P::ManageProducts->value, 'can:'.P::DesignProductPages->value])
    ->name('products.page');
Route::livewire('/categories', Admin\Categories\Index::class)
    ->middleware('can:'.P::ManageCategories->value)
    ->name('categories.index');
Route::livewire('/product-details', Admin\ProductDetails\Index::class)
    ->middleware('can:'.P::ManageCategories->value)
    ->name('details.index');
Route::livewire('/stock-history', Admin\Products\StockHistory::class)
    ->middleware('can:'.P::ManageInventory->value)
    ->name('stock-history');
Route::middleware('can:'.P::ManageInventory->value)->group(function () {
    Route::livewire('/stock-counts', Admin\StockCounts\Index::class)->name('stock-counts');
    Route::livewire('/stock-counts/{stockCount}', Admin\StockCounts\Show::class)->name('stock-counts.show');
    Route::get('/stock-counts/{stockCount}/sheet', CountSheetController::class)->name('stock-counts.sheet');
});

Route::livewire('/expiry', Admin\Expiry\Index::class)->middleware(['can:'.P::ManageInventory->value, 'module:expiry'])->name('expiry');

Route::middleware(['can:'.P::ManageInventory->value, 'module:branches'])->group(function () {
    Route::livewire('/branches', Admin\Branches\Index::class)->name('branches');
    Route::livewire('/branches/transfer', Admin\Branches\Transfer::class)->name('branches.transfer');
    Route::livewire('/branches/{branch}', Admin\Branches\Show::class)->name('branches.show');
});

Route::middleware(['can:'.P::ManageWholesale->value, 'module:wholesale'])->group(function () {
    Route::livewire('/wholesale', Admin\Wholesale\Index::class)->name('wholesale');
    Route::livewire('/wholesale/{group}', Admin\Wholesale\Show::class)->name('wholesale.show');
});
Route::middleware(['can:'.P::ManageCredit->value, 'module:due'])->group(function () {
    Route::livewire('/money-owed', Admin\Credit\Index::class)->name('credit');
    Route::livewire('/money-owed/{customer}', Admin\Credit\Show::class)->name('credit.show');
});

// Buying stock from suppliers.
Route::middleware('can:'.P::ManagePurchases->value)->group(function () {
    Route::livewire('/suppliers', Admin\Suppliers\Index::class)->name('suppliers');
    Route::livewire('/suppliers/{supplier}', Admin\Suppliers\Show::class)->name('suppliers.show');
    Route::livewire('/purchases', Admin\Purchases\Index::class)->name('purchases');
    Route::livewire('/purchases/create', Admin\Purchases\Form::class)->name('purchases.create');
    Route::livewire('/purchases/{purchase}', Admin\Purchases\Show::class)->name('purchases.show');
    Route::livewire('/purchases/{purchase}/edit', Admin\Purchases\Form::class)->name('purchases.edit');
});

// Profit, and what the shop spends
Route::livewire('/profit', Admin\Finance\Profit::class)
    ->middleware('can:'.P::ViewProfit->value)
    ->name('profit');
Route::livewire('/expenses', Admin\Finance\Expenses::class)
    ->middleware('can:'.P::ManageExpenses->value)
    ->name('expenses');

// Cash the couriers collected and paid out
Route::middleware(['can:'.P::ManageSettings->value, 'module:restaurant'])->group(function () {
    Route::livewire('/tables', Admin\Tables\Index::class)->name('tables');
    Route::get('/tables/print', TableCodesController::class)->name('tables.print');
});
Route::livewire('/kitchen', Admin\Kitchen\Board::class)
    ->middleware(['can:'.P::UseKitchen->value, 'module:restaurant'])
    ->name('kitchen');
Route::livewire('/my-deliveries', Admin\Riders\MyDeliveries::class)
    ->middleware(['can:'.P::DeliverOrders->value, 'module:riders'])
    ->name('my-deliveries');
Route::livewire('/delivery-staff', Admin\Riders\Index::class)
    ->middleware(['can:'.P::ManageRiders->value, 'module:riders'])
    ->name('riders');
Route::livewire('/settings/times', Admin\Settings\Times::class)
    ->middleware('can:'.P::ManageSettings->value)
    ->name('settings.times');
Route::livewire('/counter', Admin\Counter\Sell::class)
    ->middleware(['can:'.P::SellAtCounter->value, 'module:counter'])
    ->name('counter');
Route::livewire('/counter/drawers', Admin\Counter\Drawers::class)
    ->middleware(['can:'.P::ViewReports->value, 'module:counter'])
    ->name('counter.drawers');
Route::get('/counter/drawers/{drawer}', CounterDrawerReportController::class)
    ->middleware('module:counter')
    ->name('counter.drawer');
Route::get('/counter/receipt/{order}', CounterReceiptController::class)
    ->middleware('module:counter')
    ->name('counter.receipt');
Route::livewire('/courier-cash', Admin\CourierCash\Index::class)
    ->middleware('can:'.P::ManageCourierPayouts->value)
    ->name('courier-cash.index');
Route::livewire('/courier-cash/new', Admin\CourierCash\Create::class)
    ->middleware('can:'.P::ManageCourierPayouts->value)
    ->name('courier-cash.create');
Route::livewire('/courier-cash/{payout}', Admin\CourierCash\Show::class)
    ->whereNumber('payout')
    ->middleware('can:'.P::ManageCourierPayouts->value)
    ->name('courier-cash.show');

// Orders & customers
Route::livewire('/orders', Admin\Orders\Index::class)
    ->middleware('can:'.P::ManageOrders->value)
    ->name('orders.index');
Route::livewire('/orders/create', Admin\Orders\Create::class)
    ->middleware('can:'.P::CreateOrders->value)
    ->name('orders.create');
Route::get('/orders/search', OrderSearchController::class)
    ->middleware(['can:'.P::ManageOrders->value, 'throttle:120,1,admin.r2'])
    ->name('orders.search');
Route::get('/orders/invoices', InvoiceController::class)
    ->middleware('can:'.P::ManageOrders->value)
    ->name('orders.invoices');
Route::post('/orders/printed', [InvoiceController::class, 'printed'])
    ->middleware(['can:'.P::ManageOrders->value, 'throttle:60,1,admin.r3'])
    ->name('orders.printed');
Route::get('/print/preview', [InvoiceController::class, 'preview'])
    ->middleware('throttle:300,1,admin.r4')
    ->name('print.preview');
Route::livewire('/settings/order-questions', Admin\OrderQuestions\Index::class)
    ->middleware('can:'.P::ManageSettings->value)
    ->name('settings.order-questions');
Route::livewire('/settings/words', Admin\Settings\Words::class)
    ->middleware('can:'.P::ManageContent->value)
    ->name('settings.words');
Route::livewire('/settings/menu', Admin\Settings\TopMenu::class)
    ->middleware('can:'.P::ManageContent->value)
    ->name('settings.menu');
Route::livewire('/settings/shop-setup', Admin\Settings\ShopSetup::class)
    ->middleware('can:'.P::ManageSettings->value)
    ->name('settings.shop-setup');
Route::livewire('/settings/printing', Admin\Settings\Printing::class)
    ->middleware('can:'.P::ManageSettings->value)
    ->name('settings.printing');
Route::livewire('/warranty', Admin\Warranty\Index::class)
    ->middleware('can:'.P::ManageOrders->value)
    ->name('warranty');
Route::livewire('/customer-requests', Admin\OrderRequests\Index::class)
    ->middleware('can:'.P::ManageOrders->value)
    ->name('requests');
Route::livewire('/orders/{order}/edit', Admin\Orders\Edit::class)
    ->middleware('can:'.P::EditOrders->value)
    ->name('orders.edit');
Route::livewire('/orders/{order}', Admin\Orders\Show::class)
    ->middleware('can:'.P::ManageOrders->value)
    ->name('orders.show');
Route::livewire('/customers', Admin\Customers\Index::class)
    ->middleware('can:'.P::ManageCustomers->value)
    ->name('customers.index');
Route::livewire('/customers/courier-check', Admin\Customers\CourierCheck::class)
    ->middleware('can:'.P::CheckCourierRecords->value)
    ->name('customers.check');
Route::livewire('/customers/carts-wishlists', Admin\Customers\CartsWishlists::class)
    ->middleware('can:'.P::ManageCustomers->value)
    ->name('customers.carts');
Route::livewire('/customers/{customer}', Admin\Customers\Show::class)
    ->middleware('can:'.P::ManageCustomers->value)
    ->name('customers.show');
// Incomplete checkouts live on the orders page now (Incomplete tab); old links and bookmarks land there.
Route::get('/incomplete-checkouts', fn () => redirect()->route('admin.orders.index', ['status' => 'incomplete']))->name('checkouts.index');
Route::livewire('/settings/delivery', Admin\Settings\Delivery::class)
    ->middleware('can:'.P::ManageSettings->value)
    ->name('settings.delivery');

// Marketing
Route::livewire('/landing-pages', Admin\Landing\Index::class)
    ->middleware('can:'.P::ManageLandingPages->value)
    ->name('landing.index');
Route::livewire('/landing-pages/new', Admin\Landing\Create::class)
    ->middleware('can:'.P::ManageLandingPages->value)
    ->name('landing.create');
Route::livewire('/landing-pages/{landingPage:id}/edit', Admin\Landing\Edit::class)
    ->middleware('can:'.P::ManageLandingPages->value)
    ->name('landing.edit');
Route::livewire('/landing-pages/{landingPage:id}/design', Admin\Landing\Design::class)
    ->middleware('can:'.P::ManageLandingPages->value)
    ->name('landing.design');
Route::middleware('can:'.P::ManageLandingPages->value)->group(function () {
    // The builder's live preview (unsaved edits of the person editing) and template previews.
    Route::get('/landing-pages/{landingPage:id}/live-preview', [LandingPreviewController::class, 'draft'])->name('landing.live-preview');
    Route::get('/landing-pages/templates/{template}/preview', [LandingPreviewController::class, 'template'])
        ->where('template', '[a-z_]+')->name('landing.template-preview');
    // Video upload in small pieces (see LandingVideoController).
    Route::post('/landing-pages/videos', [LandingVideoController::class, 'store'])
        ->middleware('throttle:240,1,admin.landing.video')->name('landing.video');
});
Route::livewire('/coupons', Admin\Marketing\Coupons::class)
    ->middleware('can:'.P::ManageCoupons->value)
    ->name('coupons.index');
Route::livewire('/offers', Admin\Marketing\Offers::class)
    ->middleware('can:'.P::ManageCoupons->value)
    ->name('offers.index');

Route::livewire('/settings/couriers', Admin\Settings\Couriers::class)
    ->middleware('can:'.P::ManageCourierIntegrations->value)
    ->name('settings.couriers');
Route::livewire('/settings/payments', Admin\Settings\Payments::class)
    ->middleware('can:'.P::ManagePaymentGateways->value)
    ->name('settings.payments');
Route::livewire('/settings/customer-sign-in', Admin\Settings\CustomerSignIn::class)
    ->middleware('can:'.P::ManageSettings->value)
    ->name('settings.sign-in');
Route::livewire('/settings/telegram', Admin\Settings\Telegram::class)
    ->middleware('can:'.P::ManageSms->value)
    ->name('settings.telegram');
Route::livewire('/settings/order-management', Admin\Settings\OrderManagement::class)
    ->middleware('can:'.P::ManageOrderSync->value)
    ->name('settings.order-management');
Route::livewire('/settings/sms', Admin\Settings\Sms::class)
    ->middleware('can:'.P::ManageSms->value)
    ->name('settings.sms');
Route::livewire('/settings/courier-records', Admin\Settings\CourierRecords::class)
    ->middleware('can:'.P::ManageFraudRules->value)
    ->name('settings.courier-records');
Route::livewire('/settings/fraud', Admin\Settings\Fraud::class)
    ->middleware('can:'.P::ManageFraudRules->value)
    ->name('settings.fraud');
Route::livewire('/content/pages', Admin\Content\Pages::class)
    ->middleware('can:'.P::ManageContent->value)
    ->name('content.pages');
Route::livewire('/content/pages/new', Admin\Content\PageEdit::class)
    ->middleware('can:'.P::ManageContent->value)
    ->name('content.pages.create');
Route::livewire('/content/pages/{page:id}/edit', Admin\Content\PageEdit::class)
    ->middleware('can:'.P::ManageContent->value)
    ->name('content.pages.edit');
Route::livewire('/content/banners', Admin\Content\Banners::class)
    ->middleware('can:'.P::ManageContent->value)
    ->name('content.banners');
Route::livewire('/questions', Admin\Questions\Index::class)
    ->middleware('can:'.P::ManageQuestions->value)
    ->name('questions.index');

Route::livewire('/reviews', Admin\Reviews\Index::class)
    ->middleware('can:'.P::ManageReviews->value)
    ->name('reviews.index');
Route::livewire('/settings/storefront', Admin\Settings\Storefront::class)
    ->middleware('can:'.P::ManageContent->value)
    ->name('settings.storefront');
Route::livewire('/settings/ai', Admin\Settings\Ai::class)
    ->middleware('can:'.P::ManageSettings->value)
    ->name('settings.ai');
Route::livewire('/settings/tracking', Admin\Settings\TrackingSettings::class)
    ->middleware('can:'.P::ManageTracking->value)
    ->name('settings.tracking');

Route::livewire('/profile', Admin\Profile::class)->name('profile');

Route::livewire('/employees', Admin\Employees\Index::class)
    ->middleware('can:'.P::ManageEmployees->value)
    ->name('employees.index');
Route::livewire('/employees/create', Admin\Employees\Form::class)
    ->middleware('can:'.P::ManageEmployees->value)
    ->name('employees.create');
Route::livewire('/employees/{user}/edit', Admin\Employees\Form::class)
    ->middleware('can:'.P::ManageEmployees->value)
    ->name('employees.edit');

Route::livewire('/roles', Admin\Roles\Index::class)
    ->middleware('can:'.P::ManagePermissions->value)
    ->name('roles.index');
Route::livewire('/roles/{role}', Admin\Roles\Edit::class)
    ->middleware('can:'.P::ManagePermissions->value)
    ->name('roles.edit');

Route::livewire('/updates', Admin\System\Updates::class)
    ->middleware('can:'.P::ManageUpdates->value)
    ->name('updates');
Route::livewire('/resources', Admin\System\Resources::class)
    ->middleware('can:'.P::ViewResources->value)
    ->name('resources');
Route::livewire('/settings/website', Admin\Settings\Website::class)
    ->middleware('can:'.P::ManageSettings->value)
    ->name('settings.website');
Route::livewire('/settings/email', Admin\Settings\Email::class)
    ->middleware('can:'.P::ManageSettings->value)
    ->name('settings.email');
Route::livewire('/settings/business', Admin\Settings\Business::class)
    ->middleware('can:'.P::ManageSettings->value)
    ->name('settings.business');

Route::livewire('/audit-log', Admin\AuditLogs\Index::class)
    ->middleware('can:'.P::ViewAuditLog->value)
    ->name('audit-log');
