<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Category;
use App\Domain\Content\Models\Banner;
use App\Domain\Content\Models\Page;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Models\Order;
use App\Livewire\Admin\Categories\Index as Categories;
use App\Livewire\Admin\Content\Banners;
use App\Livewire\Admin\Content\Pages;
use App\Livewire\Admin\Customers\Show as CustomerShow;
use App\Livewire\Admin\Roles\Index as Roles;
use App\Livewire\Storefront\Account;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;

/*
 * Every list in the admin (and the shop's "My orders") shows one page at a time with
 * "Showing X of Y" and Previous / page numbers / Next, so a big shop never gets one huge page.
 */

function pagedOrder(Customer $c, int $n): Order
{
    return Order::query()->forceCreate([
        'customer_id' => $c->id, 'order_number' => 'PG'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'tracking_key' => Str::random(20),
        'checkout_token' => (string) Str::uuid(), 'status' => 'pending', 'subtotal' => 100000, 'total' => 100000,
        'shipping_name' => $c->name, 'shipping_phone' => $c->phone, 'shipping_address' => 'House 4, Road 2',
        'district_name' => 'Dhaka', 'thana_name' => 'Mirpur', 'placed_at' => now()->subMinutes(100 - $n),
    ]);
}

it('shows banners 12 to a page inside each tab', function () {
    foreach (range(1, 14) as $i) {
        (new Banner(['placement' => 'home_hero', 'title' => 'Slide '.$i, 'is_active' => true, 'position' => $i]))
            ->forceFill(['image_path' => 'banners/s'.$i.'.webp', 'image_sizes' => []])->save();
    }

    Livewire::actingAs(staff(Role::Admin))->test(Banners::class)
        ->assertSee('Homepage slider (14)')->assertSee('Showing 12 of 14 banners')
        ->assertSee('Slide 12')->assertDontSee('Slide 13')
        ->call('nextPage')
        ->assertSee('Slide 13')->assertSee('Slide 14')->assertDontSee('Slide 12')
        ->set('tab', 'home_middle')->assertSet('paginators.page', 1);
});

it('splits the pages list into pages of 15', function () {
    foreach (range(1, 17) as $i) {
        Page::query()->create(['title' => 'Info page '.$i, 'slug' => 'info-'.$i, 'body' => '<p>x</p>', 'footer_group' => 'help', 'position' => $i]);
    }

    Livewire::actingAs(staff(Role::Admin))->test(Pages::class)
        ->assertSee('Showing 15 of 17 pages')->assertDontSee('Info page 16')
        ->call('nextPage')->assertSee('Info page 16')->assertSee('Info page 17');
});

it('splits roles into pages of 12', function () {
    foreach (range(1, 15) as $i) {
        RoleModel::create(['name' => 'extra-role-'.$i, 'guard_name' => 'web']);
    }
    $total = RoleModel::query()->count();

    Livewire::actingAs(staff(Role::SuperAdmin))->test(Roles::class)
        ->assertSee('Showing 12 of '.$total.' roles')
        ->call('gotoPage', 2)->assertSee('Extra Role 15');
});

it('shows categories 24 to a page and goes back to page 1 when searching', function () {
    foreach (range(1, 26) as $i) {
        Category::query()->create(['name' => 'Cat '.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'slug' => 'cat-'.$i, 'position' => $i]);
    }

    Livewire::actingAs(staff(Role::Admin))->test(Categories::class)
        ->assertSee('Showing 24 of 26 categories')->assertDontSee('Cat 25')
        ->call('nextPage')->assertSee('Cat 25')->assertSee('Cat 26')
        ->set('search', 'Cat 0')->assertSet('paginators.page', 1)->assertSee('Cat 01');
});

it("pages a customer's order history ten at a time", function () {
    $c = Customer::query()->create(['phone' => '01711000990', 'name' => 'Regular Buyer']);
    foreach (range(1, 13) as $i) {
        pagedOrder($c, $i);
    }

    Livewire::actingAs(staff(Role::Admin))->test(CustomerShow::class, ['customer' => $c])
        ->assertSee('Showing 10 of 13 orders')
        ->assertSee('#PG0013')->assertDontSee('#PG0003')
        ->call('nextPage', 'orders')->assertSee('#PG0003')->assertSee('#PG0001');
});

it('pages the shopper’s own orders in My account', function () {
    $c = Customer::query()->create(['phone' => '01711000991', 'name' => 'Shopper']);
    foreach (range(1, 12) as $i) {
        pagedOrder($c, $i);
    }

    Livewire::actingAs($c, 'customer')->test(Account::class)
        ->assertSee('PG0012')->assertDontSee('PG0002')
        ->call('nextPage', 'orders')->assertSee('PG0002')->assertSee('PG0001');
});

it('offers a way back when the page number is past the end', function () {
    Livewire::actingAs(staff(Role::SuperAdmin))->test(Roles::class)
        ->call('gotoPage', 50)->assertSee('This page is empty')->assertSee('Go to page 1');
});
