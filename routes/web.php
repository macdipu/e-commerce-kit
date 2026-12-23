<?php

use App\Domain\Content\StorefrontPreview;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Settings\SiteSettings;
use App\Domain\Updates\UpdateState;
use App\Http\Controllers\Storefront\CategoryController;
use App\Http\Controllers\Storefront\DemoPaymentController;
use App\Http\Controllers\Storefront\GoogleSignInController;
use App\Http\Controllers\Storefront\HomeController;
use App\Http\Controllers\Storefront\LandingController;
use App\Http\Controllers\Storefront\OrderController;
use App\Http\Controllers\Storefront\PageController;
use App\Http\Controllers\Storefront\ProductController;
use App\Http\Controllers\Storefront\QuickAddController;
use App\Http\Controllers\Storefront\SearchController;
use App\Http\Controllers\Storefront\SeoController;
use App\Http\Controllers\Storefront\TableController;
use App\Http\Controllers\Storefront\TrackEventController;
use App\Http\Controllers\Storefront\VisitBeatController;
use App\Http\Controllers\Storefront\WishlistController;
use App\Livewire\Setup\Wizard;
use Illuminate\Support\Facades\Route;

/*
| Public storefront routes. Admin routes: routes/admin.php.
*/

// Lets Settings → Website check that a domain really reaches this shop (no secrets: a keyed hash).
Route::get('/.well-known/hellosquare', fn () => response()->json(['app' => 'hellosquare', 'id' => SiteSettings::installationId()]))
    ->middleware('throttle:30,1,web.domain-check')->name('domain-check');

// Update progress for the admin "Updates" screen (works during maintenance, so it is open to everyone:
// only the status word and a fixed sentence. Error details and the version stay inside Admin → Updates).
Route::get('/.well-known/hellosquare/update', fn (UpdateState $state) => response()->json($state->publicSummary())
    ->header('Cache-Control', 'no-store'))->middleware('throttle:120,1,web.update-status')->name('update-status');

// Web setup for shared hosting (404 once setup is finished; see App\Http\Middleware\SetupMode).
Route::get('/setup', Wizard::class)->middleware('throttle:60,1,web.setup')->name('setup');

Route::get('/', HomeController::class)->name('home');
Route::get('/shop', [CategoryController::class, 'index'])->name('shop');
Route::get('/category/{category:slug}', [CategoryController::class, 'show'])->name('categories.show');
// The same product as plain Markdown, for AI assistants (linked from /llms.txt and the product page).
Route::get('/products/{slug}.md', [SeoController::class, 'productMarkdown'])->where('slug', '[^/]+?')->middleware('throttle:120,1,web.products.markdown')->name('products.markdown');
Route::get('/products/{slug}', [ProductController::class, 'show'])->name('products.show');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
Route::get('/llms.txt', [SeoController::class, 'llms'])->name('seo.llms');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');
Route::get('/feeds/products.xml', [SeoController::class, 'productFeed'])->middleware('throttle:30,1,web.seo.product-feed')->name('seo.product-feed');
Route::get('/pages/{slug}', [PageController::class, 'show'])->name('pages.show');
Route::get('/search', SearchController::class)->middleware('throttle:60,1,web.search')->name('search');
Route::get('/search/suggest', [SearchController::class, 'suggest'])->middleware('throttle:120,1,web.search.suggest')->name('search.suggest');

// Cart & checkout (Livewire components inside Blade pages)
// The QR code on a table: remembers the table for the checkout.
Route::get('/table/{token}', [TableController::class, 'sit'])->middleware(['module:restaurant', 'throttle:30,1,web.table'])->name('table');
Route::post('/table/leave', [TableController::class, 'leave'])->name('table.leave');
Route::view('/cart', 'storefront.cart')->name('cart');
Route::post('/cart/quick-add', QuickAddController::class)->middleware('throttle:30,1,web.cart.quick-add')->name('cart.quick-add');
// Ends a staff member's storefront preview (Settings → Storefront → Preview); only touches their own session.
Route::post('/preview/exit', function () {
    StorefrontPreview::clear();

    return redirect()->route('home');
})->name('storefront-preview.exit');
Route::view('/checkout', 'storefront.checkout')->name('checkout');
Route::view('/account', 'storefront.account')->middleware('throttle:60,1,web.account')->name('account');
Route::view('/account/register', 'storefront.account-register')->middleware('throttle:60,1,web.account.register')->name('account.register');
Route::view('/account/forgot-password', 'storefront.account-forgot')->middleware('throttle:60,1,web.account.forgot')->name('account.forgot');
Route::get('/account/google', [GoogleSignInController::class, 'redirect'])->middleware('throttle:20,1,web.account.google')->name('account.google');
Route::get('/account/google/callback', [GoogleSignInController::class, 'callback'])->middleware('throttle:20,1,web.account.google.callback')->name('account.google.callback');
Route::post('/account/logout', function (CustomerAccounts $accounts) {
    $accounts->guard()->logout();
    session()->regenerate();
    session()->regenerateToken();

    return redirect()->route('account');
})->name('account.logout');
Route::view('/wishlist', 'storefront.wishlist')->name('wishlist');
Route::get('/wishlist/items', WishlistController::class)->middleware('throttle:60,1,web.wishlist.items')->name('wishlist.items');
// Clicks and time on shop pages for the dashboard visitor cards (sent by the browser when a page is left).
Route::post('/visit-beat', VisitBeatController::class)->middleware('throttle:60,1,web.visit.beat')->name('visit.beat');
Route::post('/wishlist/sync', [WishlistController::class, 'sync'])->middleware('throttle:60,1,web.wishlist.sync')->name('wishlist.sync');
// Ad events that begin in the browser (wishlist heart, call / WhatsApp / Messenger taps).
Route::post('/shop-event', TrackEventController::class)->middleware('throttle:40,1,web.shop.event')->name('shop.event');
Route::view('/track-order', 'storefront.track')->middleware('throttle:60,1,web.orders.track')->name('orders.track');
Route::get('/order/{order}/file/{file}', [OrderController::class, 'file'])->whereNumber('file')->middleware('throttle:60,1,web.orders.file')->name('orders.file');
Route::get('/order/{order}/thank-you', [OrderController::class, 'thanks'])->middleware('throttle:60,1,web.orders.thanks')->name('orders.thanks');
Route::get('/landing/{landingPage}', [LandingController::class, 'show'])->name('landing.show');
Route::get('/order/{order}/pay', fn (string $order) => view('storefront.pay', ['orderNumber' => $order, 'key' => (string) request('key')]))->middleware('throttle:60,1,web.orders.pay')->name('orders.pay');

// Demo payment gateway page (demo mode only)
Route::get('/pay/demo/{attempt}', [DemoPaymentController::class, 'show'])->name('payments.mock');
Route::post('/pay/demo/{attempt}', [DemoPaymentController::class, 'decide'])->name('payments.mock.decide');

// A product's short link, e.g. /eid-panjabi (D-060). Laravel tries this only when no other page
// matched, so a short link can never hide a real page; unknown words still get the 404 page. One word only,
// so other unknown addresses (e.g. a POST to /admin/x/y) keep their usual 404.
Route::get('/{shortLink}', [ProductController::class, 'shortLink'])
    ->where('shortLink', '[a-z0-9]+(?:-[a-z0-9]+)*')->fallback()->name('products.short-link');
