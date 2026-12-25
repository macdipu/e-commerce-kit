<?php

// Preview before saving (Settings → Storefront → Preview): the unsaved choices show on the shop
// only for the staff member previewing, never for customers, never in the database or the admin.

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\HomeLayout;
use App\Domain\Content\StorefrontPreview;
use App\Livewire\Admin\Settings\Storefront;
use Livewire\Livewire;

function previewProducts(): void
{
    for ($i = 1; $i <= 3; $i++) {
        Product::query()->forceCreate(['type' => 'simple', 'name' => "Item {$i}", 'slug' => "item-{$i}", 'price' => 10000,
            'status' => 'active', 'published_at' => now()->subDays($i), 'sold_count' => 10 - $i]);
    }
}

it('shows the unsaved choices to the staff member who previews, and saves nothing', function () {
    previewProducts();
    $admin = staff(Role::Admin);

    Livewire::actingAs($admin)->test(Storefront::class)
        ->set('titles.all_products', 'Preview heading')->call('moveSection', array_search('all_products', array_keys(HomeLayout::SECTIONS), true), 0)
        ->call('preview')->assertHasNoErrors()->assertReturned(true);

    // Nothing saved.
    expect(settings('storefront.home_titles'))->toBeNull()->and(settings('storefront.home_order'))->toBeNull();

    // The staff member sees the draft, with the preview bar.
    $html = $this->actingAs($admin)->get('/')->assertOk()
        ->assertSee('Preview heading')->assertSee('Only you can see them')->getContent();
    expect(strpos($html, 'id="all-heading"'))->toBeLessThan(strpos($html, 'id="top-heading"'));
});

it('never shows a preview to customers', function () {
    previewProducts();
    // A customer whose session somehow carries a draft (not signed in as staff) still sees the saved shop.
    $this->withSession([StorefrontPreview::SESSION_KEY => ['at' => now()->timestamp, 'values' => ['storefront.home_titles' => ['all_products' => 'Leaked']]]])
        ->get('/')->assertOk()->assertDontSee('Leaked')->assertDontSee('Only you can see them');

    // Staff without storefront rights don't get it either.
    $this->actingAs(staff(Role::Sales))
        ->withSession([StorefrontPreview::SESSION_KEY => ['at' => now()->timestamp, 'values' => ['storefront.home_titles' => ['all_products' => 'Leaked']]]])
        ->get('/')->assertOk()->assertDontSee('Leaked');
});

it('ends after an hour, and only previews storefront settings', function () {
    previewProducts();
    $admin = staff(Role::Admin);

    $this->actingAs($admin)
        ->withSession([StorefrontPreview::SESSION_KEY => ['at' => now()->subMinutes(61)->timestamp, 'values' => ['storefront.home_titles' => ['all_products' => 'Old draft']]]])
        ->get('/')->assertOk()->assertDontSee('Old draft')->assertSessionMissing(StorefrontPreview::SESSION_KEY);

    // Other settings in a draft are ignored (e.g. the shop name).
    $this->actingAs($admin)
        ->withSession([StorefrontPreview::SESSION_KEY => ['at' => now()->timestamp, 'values' => ['business.name' => 'Hijacked shop']]])
        ->get('/')->assertOk()->assertDontSee('Hijacked shop');
});

it('does not change what the admin pages show', function () {
    $admin = staff(Role::Admin);
    settings()->set('storefront.buy_buttons', 'both');

    $this->actingAs($admin)
        ->withSession([StorefrontPreview::SESSION_KEY => ['at' => now()->timestamp, 'values' => ['storefront.buy_buttons' => 'buy']]])
        ->get(route('admin.settings.storefront'))->assertOk();

    // Opening the settings page starts from the saved values (and ends the old preview).
    expect(session()->has(StorefrontPreview::SESSION_KEY))->toBeFalse();
    Livewire::actingAs($admin)->test(Storefront::class)->assertSet('buyButtons', 'both');
});

it('ends the preview on save, on close and from the shop bar', function () {
    $admin = staff(Role::Admin);

    $c = Livewire::actingAs($admin)->test(Storefront::class)->call('preview');
    expect(session()->has(StorefrontPreview::SESSION_KEY))->toBeTrue();
    $c->call('endPreview');
    expect(session()->has(StorefrontPreview::SESSION_KEY))->toBeFalse();

    $c->call('preview')->call('save');
    expect(session()->has(StorefrontPreview::SESSION_KEY))->toBeFalse();

    $this->actingAs($admin)->withSession([StorefrontPreview::SESSION_KEY => ['at' => now()->timestamp, 'values' => []]])
        ->post(route('storefront-preview.exit'))->assertRedirect(route('home'))->assertSessionMissing(StorefrontPreview::SESSION_KEY);
});

it('refuses to preview wrong values, like Save', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Storefront::class)
        ->set('counts.all_products', 999)->call('preview')->assertHasErrors(['counts.all_products']);

    expect(session()->has(StorefrontPreview::SESSION_KEY))->toBeFalse();
});

it('previews unsaved custom CSS only for staff who may edit it', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Storefront::class)->set('customCss', '.pv{color:red}')->call('preview');
    expect(session(StorefrontPreview::SESSION_KEY)['values'])->toHaveKey('storefront.custom_css', '.pv{color:red}');

    Livewire::actingAs(staff(Role::Moderator))->test(Storefront::class)->set('customCss', '.pv{color:red}')->call('preview');
    expect(session(StorefrontPreview::SESSION_KEY)['values'])->not->toHaveKey('storefront.custom_css');
});

it('keeps working for the shop when there is no request session', function () {
    expect(StorefrontPreview::overrides())->toBe([])
        ->and(HomeLayout::order())->toBe(array_keys(HomeLayout::SECTIONS));
});

it('stays closed when a page that was still loading writes the old session back', function () {
    previewProducts();
    $admin = staff(Role::Admin);
    $form = Livewire::actingAs($admin)->test(Storefront::class)->set('titles.all_products', 'Preview heading')->call('preview');
    $late = session(StorefrontPreview::SESSION_KEY);
    $form->call('endPreview');

    $this->actingAs($admin)->withSession([StorefrontPreview::SESSION_KEY => $late])->get('/')->assertOk()->assertDontSee('Preview heading');
    // A new preview works again.
    $form->call('preview');
    $this->actingAs($admin)->get('/')->assertSee('Preview heading');
});
