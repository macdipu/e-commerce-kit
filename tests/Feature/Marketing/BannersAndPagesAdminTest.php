<?php

use App\Domain\Access\Role;
use App\Domain\Content\Models\Banner;
use App\Domain\Content\Models\Page;
use App\Livewire\Admin\Content\Banners;
use App\Livewire\Admin\Content\PageEdit;
use App\Livewire\Admin\Content\Pages;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function contentBanner(string $placement, string $title, array $attrs = []): Banner
{
    $banner = new Banner(array_merge(['placement' => $placement, 'title' => $title, 'is_active' => true, 'position' => 1], $attrs));
    $banner->forceFill(['image_path' => 'banners/'.$title.'.webp', 'image_sizes' => []])->save();

    return $banner;
}

it('lists banners in tabs by placement and switches one off', function () {
    Storage::fake(config('hellosquare.media_disk'));
    $slide = contentBanner('home_hero', 'Eid collection');
    contentBanner('home_middle', 'Free delivery strip');

    $component = Livewire::actingAs(staff(Role::Admin))->test(Banners::class)
        ->assertSee('Homepage slider (1)')->assertSee('Wide banners (1)')
        ->assertSee('Eid collection')->assertDontSee('Free delivery strip')
        ->set('tab', 'home_middle')
        ->assertSee('Free delivery strip')->assertDontSee('Eid collection')
        ->set('tab', 'nonsense')->assertSet('tab', 'home_hero');

    $component->call('toggle', $slide->id);
    expect($slide->fresh()->is_active)->toBeFalse();
    $this->assertDatabaseHas('audit_logs', ['action' => 'banner.toggled']);

    $component->set('tab', 'home_middle')->call('create')->assertSet('placement', 'home_middle');
});

it('saves the announcement bar and shows it above the shop header', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Banners::class)
        ->set('tab', 'announcement')
        ->set('announcement', 'Free delivery on orders over ৳2,500')
        ->set('announcementLink', 'javascript:alert(1)')
        ->call('saveAnnouncement')->assertHasErrors('announcementLink')
        ->set('announcementLink', '/shop')
        ->set('announcementOn', true)
        ->call('saveAnnouncement')->assertHasNoErrors();

    $this->get('/')->assertOk()->assertSee('Free delivery on orders over ৳2,500')->assertSee('href="/shop"', false);

    Livewire::actingAs(staff(Role::Admin))->test(Banners::class)
        ->assertSet('announcement', 'Free delivery on orders over ৳2,500')
        ->set('announcementOn', false)->call('saveAnnouncement')->assertHasNoErrors();
    $this->get('/')->assertOk()->assertDontSee('Free delivery on orders over ৳2,500');

    // Turning it on needs a message.
    Livewire::actingAs(staff(Role::Admin))->test(Banners::class)
        ->set('announcement', '')->set('announcementOn', true)->call('saveAnnouncement')->assertHasErrors('announcement');
    expect(settings('storefront.announcement'))->toBe('Free delivery on orders over ৳2,500');
});

it('limits the announcement bar to staff who manage content', function () {
    Livewire::actingAs(staff(Role::Sales))->test(Banners::class)->assertForbidden();
});

it('lists pages, opens each one in its own full-page editor and keeps it open after saving', function () {
    $about = Page::query()->create(['title' => 'About us', 'slug' => 'about', 'body' => '<p>Hello</p>', 'footer_group' => 'help', 'position' => 1]);
    Page::query()->create(['title' => 'Contact', 'slug' => 'contact', 'body' => '<p>Call</p>', 'is_published' => false, 'footer_group' => 'help', 'position' => 2]);
    $admin = staff(Role::Admin);

    $this->actingAs($admin)->get(route('admin.content.pages'))->assertOk()
        ->assertSee('Contact')->assertSee('Draft')
        ->assertSee(route('admin.content.pages.create'), false)
        ->assertSee(route('admin.content.pages.edit', $about->id), false);
    $this->get(route('admin.content.pages.create'))->assertOk()->assertSee('New page');
    $this->get(route('admin.content.pages.edit', $about->id))->assertOk()->assertSee('About us')->assertSee('Delete page');

    Livewire::actingAs($admin)->test(PageEdit::class, ['page' => $about])
        ->assertSet('pageId', $about->id)
        ->set('title', 'Our story')
        ->call('save')->assertHasNoErrors()->assertNoRedirect()
        ->assertSet('pageId', $about->id)->assertDispatched('hs-toast');
    expect($about->fresh()->title)->toBe('Our story');

    // A new page moves to its own address after the first save.
    Livewire::actingAs($admin)->test(PageEdit::class)
        ->call('save')->assertHasErrors('title')
        ->set('title', 'Returns')->call('save')->assertHasNoErrors()
        ->assertRedirect(route('admin.content.pages.edit', Page::query()->where('slug', 'returns')->value('id')));

    // Delete from the editor goes back to the list; delete from the list stays there.
    Livewire::actingAs($admin)->test(PageEdit::class, ['page' => $about])->call('delete')->assertRedirect(route('admin.content.pages'));
    Livewire::actingAs($admin)->test(Pages::class)->call('delete', Page::query()->where('slug', 'contact')->value('id'))->assertDispatched('hs-toast');
    expect(Page::query()->pluck('slug')->all())->toBe(['returns']);
    $this->assertDatabaseHas('audit_logs', ['action' => 'page.deleted']);
});
