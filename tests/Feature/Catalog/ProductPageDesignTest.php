<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductRedirect;
use App\Domain\Catalog\ProductLinks;
use App\Domain\Catalog\ProductPageDesign;
use App\Livewire\Admin\Products\Form;
use App\Livewire\Admin\Products\PageDesign;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->product = Product::query()->create([
        'type' => 'simple', 'name' => 'Cotton Panjabi', 'slug' => 'cotton-panjabi', 'price' => 150000,
        'description' => '<p>Default description text</p>', 'status' => 'active', 'published_at' => now()->subDay(),
    ]);
});

function designFor(Product $product, array $design): void
{
    $product->page_design = ProductPageDesign::clean($design + ['enabled' => true]);
    $product->save();
}

// ---- Short links and old links ----------------------------------------------------

it('opens a product from its short link and uses it as the main address', function () {
    $this->product->update(['custom_path' => 'eid-panjabi']);

    expect($this->product->fresh()->url())->toBe(url('/eid-panjabi'));
    $this->get('/eid-panjabi')->assertOk()->assertSee('Cotton Panjabi')
        ->assertSee('<link rel="canonical" href="'.url('/eid-panjabi').'"', false);
    // The normal address still works.
    $this->get('/products/cotton-panjabi')->assertOk();
});

it('still shows the 404 page for unknown words and for hidden products', function () {
    $this->get('/no-such-page')->assertNotFound();
    $this->get('/a/b/c')->assertNotFound();

    $this->product->update(['custom_path' => 'secret', 'status' => 'draft']);
    $this->get('/secret')->assertNotFound();
});

it('never lets a short link take a word the shop already uses', function (string $word) {
    expect(ProductLinks::problem($word))->not->toBeNull();
})->with(['cart', 'checkout', 'shop', 'search', 'products', 'admin', 'wishlist', 'track-order', 'robots', 'storage']);

it('checks short links in the product form', function () {
    Product::query()->create(['type' => 'simple', 'name' => 'Other', 'slug' => 'other', 'price' => 100, 'status' => 'active', 'custom_path' => 'taken']);

    $form = Livewire::actingAs(staff(Role::Manager))->test(Form::class, ['product' => $this->product->fresh()]);
    $form->set('customPath', 'checkout')->call('save')->assertHasErrors('customPath');
    $form->set('customPath', 'taken')->call('save')->assertHasErrors('customPath');
    $form->set('customPath', 'Bad Link!')->call('save')->assertHasErrors('customPath');
    $form->set('customPath', 'eid-offer')->call('save')->assertHasNoErrors();

    expect($this->product->fresh()->custom_path)->toBe('eid-offer');
});

it('keeps old links working after the slug or short link changes', function () {
    $this->product->update(['custom_path' => 'old-offer']);
    $this->product->update(['slug' => 'navy-panjabi', 'custom_path' => 'new-offer']);

    $this->get('/products/cotton-panjabi')->assertRedirect(url('/new-offer'))->assertStatus(301);
    $this->get('/old-offer')->assertRedirect(url('/new-offer'))->assertStatus(301);
    $this->get('/new-offer')->assertOk();

    // A product that later takes an old address gets it for real; the old link is forgotten.
    $other = Product::query()->create(['type' => 'simple', 'name' => 'Other', 'slug' => 'cotton-panjabi', 'price' => 100, 'status' => 'active', 'published_at' => now()->subDay()]);
    expect(ProductRedirect::query()->where('path', 'products/cotton-panjabi')->exists())->toBeFalse();
    $this->get('/products/cotton-panjabi')->assertOk()->assertSee('Other');
});

// ---- Page design: cleaning -------------------------------------------------------------

it('removes scripts, event handlers, forms and unknown embeds but keeps styles and trusted embeds', function () {
    $design = ProductPageDesign::clean(['blocks' => [['type' => 'html', 'html' => '<div class="offer" style="color:red" onclick="steal()">Hi</div>'
        .'<script>alert(1)</script><form action="https://evil.test"><input name="card"></form>'
        .'<iframe src="https://evil.test/x"></iframe><iframe src="https://www.youtube.com/embed/abc"></iframe>'
        .'<a href="javascript:alert(1)">x</a><style>body{display:none}</style>']]]);
    $html = $design['blocks'][0]['html'];

    expect($html)->toContain('class="offer"')->toContain('style="color:red"')->toContain('https://www.youtube.com/embed/abc')
        ->not->toContain('onclick')->not->toContain('<script')->not->toContain('<form')->not->toContain('<input')
        ->not->toContain('evil.test')->not->toContain('javascript:')->not->toContain('<style');
});

it('keeps CSS inside its style tag and drops bad block values', function () {
    $design = ProductPageDesign::clean([
        'placement' => 'nowhere', 'css' => 'h2{color:red}</style><script>alert(1)</script>', 'hide' => ['reviews', 'nonsense'],
        'blocks' => [
            ['type' => 'image', 'path' => '../../.env', 'link' => 'javascript:alert(1)', 'width' => 'huge'],
            ['type' => 'button', 'text' => '', 'link' => '//evil.test'],
            ['type' => 'unknown'],
        ],
    ]);

    expect($design['placement'])->toBe('description')
        ->and($design['css'])->not->toContain('<')
        ->and($design['hide'])->toBe(['reviews'])
        ->and($design['blocks'])->toHaveCount(2)
        ->and($design['blocks'][0])->toMatchArray(['path' => '', 'link' => '', 'width' => 'full'])
        ->and($design['blocks'][1])->toMatchArray(['text' => 'Order now', 'link' => '#buy']);
});

// ---- Page design: the shop page ---------------------------------------------------------

it('draws the design in its own box instead of the description', function () {
    designFor($this->product, ['placement' => 'description', 'css' => '.hs-page{background:#fff7ed}', 'blocks' => [
        ['type' => 'text', 'html' => '<h3>Why this panjabi</h3>'],
        ['type' => 'button', 'text' => 'Order now', 'link' => '#buy'],
    ]]);

    $this->get('/products/cotton-panjabi')->assertOk()
        ->assertSee('shadowrootmode="open"', false)
        ->assertSee('Why this panjabi', false)
        ->assertSee('.hs-page{background:#fff7ed}', false)
        ->assertSee('href="#buy"', false)
        ->assertSee('id="buy"', false)
        ->assertDontSee('<p>Default description text</p>', false);
});

it('keeps the default description when the design goes under it or at the top', function (string $placement) {
    designFor($this->product, ['placement' => $placement, 'blocks' => [['type' => 'text', 'html' => '<p>My own story</p>']]]);

    $this->get('/products/cotton-panjabi')->assertOk()->assertSee('My own story')->assertSee('<p>Default description text</p>', false);
})->with(['after_description', 'top']);

it('shows the default page in safe mode and when the design is off', function () {
    designFor($this->product, ['page_css' => 'body{display:none}', 'hide' => ['reviews'], 'blocks' => [['type' => 'text', 'html' => '<p>My own story</p>']]]);
    $this->get('/products/cotton-panjabi')->assertSee('My own story')->assertSee('body{display:none}', false);

    $this->get('/products/cotton-panjabi?safe-mode=1')->assertOk()
        ->assertDontSee('My own story')->assertDontSee('body{display:none}', false)->assertSee('<p>Default description text</p>', false);

    designFor($this->product, ['enabled' => false, 'blocks' => [['type' => 'text', 'html' => '<p>My own story</p>']]]);
    $this->get('/products/cotton-panjabi')->assertDontSee('My own story')->assertSee('<p>Default description text</p>', false);
});

it('hides parts of only this product page', function () {
    designFor($this->product, ['hide' => ['reviews', 'questions']]);
    expect(ProductPageDesign::shows($this->product->fresh(), 'reviews'))->toBeFalse()
        ->and(ProductPageDesign::shows($this->product->fresh(), 'related'))->toBeTrue();

    $this->get('/products/cotton-panjabi')->assertOk()->assertDontSee('Customer Reviews (', false)->assertDontSee('Questions (', false);
});

// ---- Admin screen -----------------------------------------------------------------------

it('lets the right roles open the design screen', function (Role $role, int $status) {
    $this->actingAs(staff($role))->get(adminUrl('products/cotton-panjabi/page'))->assertStatus($status);
})->with([
    'manager' => [Role::Manager, 200],
    'admin' => [Role::Admin, 200],
    'sales' => [Role::Sales, 403],
    'moderator' => [Role::Moderator, 403],
]);

it('saves a design with blocks, a picture and CSS, and tells when code was removed', function () {
    Storage::fake('public');
    config(['hellosquare.media_disk' => 'public']);

    $page = Livewire::actingAs(staff(Role::Manager))->test(PageDesign::class, ['product' => $this->product])
        ->call('addBlock', 'text')->set('blocks.0.html', '<h3>Hello</h3>')
        ->call('addBlock', 'image')->set('uploadIndex', 1)->set('upload', UploadedFile::fake()->image('a.jpg', 1200, 800))
        ->call('addBlock', 'html')->set('blocks.2.html', '<p>Hi</p><script>alert(1)</script>')
        ->call('addBlock', 'button')
        ->set('placement', 'top')->set('css', 'h3{color:red}')->set('hide', ['related'])
        ->call('moveBlock', 3, -1)
        ->call('save')->assertHasNoErrors()->assertSee('removed for safety');

    $design = ProductPageDesign::of($this->product->fresh());
    expect($design['enabled'])->toBeTrue()
        ->and($design['placement'])->toBe('top')
        ->and(array_column($design['blocks'], 'type'))->toBe(['text', 'image', 'button', 'html'])
        ->and($design['blocks'][1]['path'])->toStartWith('product-pages/')
        ->and($design['blocks'][3]['html'])->toBe('<p>Hi</p>')
        ->and($design['hide'])->toBe(['related']);
    Storage::disk('public')->assertExists($design['blocks'][1]['path']);

    // Removing the picture block deletes the file.
    $path = $design['blocks'][1]['path'];
    $page->call('removeBlock', 1)->call('save');
    Storage::disk('public')->assertMissing($path);
});

it('checks button links', function () {
    Livewire::actingAs(staff(Role::Manager))->test(PageDesign::class, ['product' => $this->product])
        ->call('addBlock', 'button')->set('blocks.0.link', 'javascript:alert(1)')
        ->call('save')->assertHasErrors('blocks.0.link');
});

it('refuses every action without the design permission', function () {
    $user = staff(Role::Manager);
    $user->roles->first()->revokePermissionTo('products.design-page');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    Livewire::actingAs($user->fresh())->test(PageDesign::class, ['product' => $this->product])->assertForbidden();
});
