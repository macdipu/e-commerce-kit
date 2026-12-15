<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Landing\LandingDesign;
use App\Domain\Landing\LandingTemplates;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Reviews\Models\Review;
use App\Livewire\Admin\Landing\Edit as LandingEdit;
use App\Livewire\Admin\Landing\Index as LandingIndex;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Mustard oil', 'slug' => 'oil-'.Str::random(4), 'price' => 150000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->page = LandingPage::query()->create(['title' => 'Oil offer', 'slug' => 'oil-offer-'.Str::lower(Str::random(4)), 'status' => 'active']);
    $this->page->products()->create(['product_id' => $this->product->id, 'default_quantity' => 1, 'is_preselected' => true]);
});

it('drops blocks in place, drags them to reorder and copies them', function () {
    $this->page->sections()->create(['type' => 'hero', 'data' => ['heading' => 'Hi'], 'position' => 0]);
    $this->page->sections()->create(['type' => 'faq', 'data' => [], 'position' => 1]);

    $edit = Livewire::actingAs(staff(Role::Manager))->test(LandingEdit::class, ['landingPage' => $this->page])
        ->call('insertSection', 'notice', 0)          // dragged to the top
        ->assertSet('openSection', 0)
        ->set('sections.0.data.text', 'Free delivery today')
        ->call('sortSection', 2, 1)                   // FAQ dragged above the hero
        ->call('duplicateSection', 0)
        ->call('insertSection', 'nope', 0);           // unknown blocks are ignored

    expect(array_column($edit->get('sections'), 'type'))->toBe(['notice', 'notice', 'faq', 'hero']);
    $edit->call('save')->assertHasNoErrors();
    expect($this->page->sections()->pluck('type')->all())->toBe(['notice', 'notice', 'faq', 'hero']);
});

it('saves design options and ignores list rows nobody filled in', function () {
    $edit = Livewire::actingAs(staff(Role::Manager))->test(LandingEdit::class, ['landingPage' => $this->page])
        ->call('addSection', 'features')                 // starts with one empty row
        ->set('sections.0.data.design.bg', 'gradient')
        ->set('sections.0.data.design.bg_color', '#064E3B')
        ->set('sections.0.data.design.bg_color2', '#10b981')
        ->set('buttonColor', '#dc2626')
        ->call('save')
        ->assertHasNoErrors();

    $data = $this->page->sections()->first()->data;
    expect($data['items'])->toBe([])
        ->and($data['design']['bg'])->toBe('gradient')
        ->and($data['design']['bg_color'])->toBe('#064e3b')
        ->and($this->page->fresh()->setting('button_color'))->toBe('#dc2626');

    $this->get('/landing/'.$this->page->slug)->assertOk()
        ->assertSee('linear-gradient(135deg,#064e3b,#10b981)', false)
        ->assertSee('--accent:#dc2626', false);
});

it('refuses colours and photos in the wrong shape', function () {
    Livewire::actingAs(staff(Role::Manager))->test(LandingEdit::class, ['landingPage' => $this->page])
        ->call('addSection', 'cta')
        ->set('sections.0.data.heading', 'Order')
        ->set('sections.0.data.design.bg', 'color')
        ->set('sections.0.data.design.bg_color', 'red;background:url(x)')
        ->set('pageBg', 'javascript:1')
        ->call('save')
        ->assertHasErrors(['sections.0.data.design.bg_color', 'pageBg'])
        ->assertSet('panel', 'design');

    Livewire::actingAs(staff(Role::Manager))->test(LandingEdit::class, ['landingPage' => $this->page])
        ->call('addSection', 'cta')
        ->set('sections.0.data.heading', 'Order')
        ->set('sections.0.data.design.bg', 'image')
        ->call('save')
        ->assertHasErrors('sections.0.data.design.bg_image');

    // Old or hand-edited data can never put its own CSS on the page.
    expect(LandingDesign::wrap(['bg' => 'color', 'bg_color' => 'red;x:y'])['style'])->toBe('background-color:#0d5652;');
});

it('shows unsaved edits in the live preview, only to staff who manage landing pages', function () {
    $this->page->sections()->create(['type' => 'hero', 'data' => ['heading' => 'Saved headline'], 'position' => 0]);
    $manager = staff(Role::Manager);

    Livewire::actingAs($manager)->test(LandingEdit::class, ['landingPage' => $this->page])
        ->set('sections.0.data.heading', 'Not saved yet');

    $this->actingAs($manager)->get(adminUrl('landing-pages/'.$this->page->id.'/live-preview'))
        ->assertOk()->assertSee('Not saved yet')->assertSee('data-lp-index="0"', false)
        ->assertDontSee('livewire:storefront.landing-order');
    expect($this->page->sections()->first()->data['heading'])->toBe('Saved headline');

    $this->actingAs(staff(Role::Sales))->get(adminUrl('landing-pages/'.$this->page->id.'/live-preview'))->assertForbidden();
});

it('creates a working page from every template, with the product filling the photos and price', function () {
    foreach (array_keys(LandingTemplates::all()) as $key) {
        Livewire::actingAs(staff(Role::Manager))->test(LandingIndex::class)
            ->call('startCreate')->set('newTitle', 'T '.$key)->set('template', $key)->call('create')->assertHasNoErrors();
        $page = LandingPage::query()->where('title', 'T '.$key)->sole();
        $page->products()->create(['product_id' => $this->product->id, 'default_quantity' => 1, 'is_preselected' => true]);

        Livewire::actingAs(staff(Role::Manager))->test(LandingEdit::class, ['landingPage' => $page])
            ->call('publish')->assertHasNoErrors();
        $this->get('/landing/'.$page->slug)->assertOk()->assertSee('৳1,500');
    }
});

it('previews templates with a sample product', function () {
    $this->actingAs(staff(Role::Manager))->get(adminUrl('landing-pages/templates/food/preview'))
        ->assertOk()->assertSee('Template preview')->assertSee('Mustard oil')->assertSee('খাঁটি স্বাদ, পরিবারের জন্য নিশ্চিন্ত');
    $this->actingAs(staff(Role::Manager))->get(adminUrl('landing-pages/templates/nope/preview'))->assertNotFound();
    $this->actingAs(staff(Role::Sales))->get(adminUrl('landing-pages/templates/food/preview'))->assertForbidden();
});

it('shows only approved reviews and hides empty media blocks from shoppers', function () {
    foreach ([['Rahim', 'Very good oil', Review::APPROVED], ['Karim', 'Hidden one', Review::PENDING]] as [$name, $body, $status]) {
        (new Review)->forceFill(['product_id' => $this->product->id, 'name' => $name, 'body' => $body, 'rating' => 5, 'status' => $status])->save();
    }
    $this->page->sections()->create(['type' => 'reviews', 'data' => ['use_product_reviews' => true], 'position' => 0]);
    $this->page->sections()->create(['type' => 'video', 'data' => ['heading' => 'Watch it', 'source' => 'link', 'youtube_url' => ''], 'position' => 1]);
    $this->page->sections()->create(['type' => 'notice', 'data' => ['text' => 'Free delivery today', 'scroll' => true], 'position' => 2]);

    $this->get('/landing/'.$this->page->slug)->assertOk()
        ->assertSee('Very good oil')->assertDontSee('Hidden one')
        ->assertDontSee('Watch it')
        ->assertSee('lp-marquee', false);
});

it('uploads a landing video in pieces and refuses anything that is not a video', function () {
    Storage::fake(config('hellosquare.media_disk'));
    $manager = staff(Role::Manager);
    $url = adminUrl('landing-pages/videos');
    $mp4 = "\x00\x00\x00\x20ftypisom\x00\x00\x02\x00isomiso2avc1mp41".str_repeat("\x00", 4000);
    $id = str_repeat('a', 32);

    $piece = fn (string $bytes) => UploadedFile::fake()->createWithContent('part', $bytes);
    $this->actingAs($manager)->post($url, ['upload_id' => $id, 'index' => 0, 'total' => 2, 'chunk' => $piece(substr($mp4, 0, 2000))], ['Accept' => 'application/json'])
        ->assertOk()->assertJson(['done' => false]);
    $this->actingAs($manager)->post($url, ['upload_id' => $id, 'index' => 0, 'total' => 2, 'chunk' => $piece('x')], ['Accept' => 'application/json'])
        ->assertStatus(422); // out of order
    $path = $this->actingAs($manager)->post($url, ['upload_id' => $id, 'index' => 1, 'total' => 2, 'chunk' => $piece(substr($mp4, 2000))], ['Accept' => 'application/json'])
        ->assertOk()->assertJson(['done' => true])->json('path');
    expect($path)->toMatch('~^landing/videos/\d{4}/\d{2}/[a-f0-9]{20}\.mp4$~');
    Storage::disk(config('hellosquare.media_disk'))->assertExists($path);

    $this->actingAs($manager)->post($url, ['upload_id' => str_repeat('b', 32), 'index' => 0, 'total' => 1, 'chunk' => $piece('<?php echo 1;')], ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJson(['message' => 'Please choose an MP4 or WebM video.']);
    $this->actingAs(staff(Role::Sales))->post($url, ['upload_id' => str_repeat('c', 32), 'index' => 0, 'total' => 1, 'chunk' => $piece($mp4)], ['Accept' => 'application/json'])
        ->assertForbidden();

    // The uploaded video is shown on the page.
    Livewire::actingAs($manager)->test(LandingEdit::class, ['landingPage' => $this->page])
        ->call('addSection', 'video')->set('sections.0.data.source', 'upload')->set('sections.0.data.video_file', $path)
        ->call('save')->assertHasNoErrors();
    $this->get('/landing/'.$this->page->slug)->assertOk()->assertSee('<video', false);
});
