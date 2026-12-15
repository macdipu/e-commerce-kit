<?php

use App\Domain\Access\Role;
use App\Domain\Media\UploadRules;
use App\Livewire\Admin\Profile;
use App\Livewire\Admin\Settings\Business;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    config(['hellosquare.media_disk' => 'public']);
});

it('stores a staff profile photo as a small WebP and removes the old one', function () {
    $me = staff(Role::Admin);

    Livewire::actingAs($me)->test(Profile::class)->set('photo', UploadedFile::fake()->image('me.jpg', 3000, 2000))->assertHasNoErrors();
    $first = $me->fresh()->avatar_path;
    expect($first)->toEndWith('.webp');
    Storage::disk('public')->assertExists($first);
    [$w] = getimagesizefromstring(Storage::disk('public')->get($first));
    expect($w)->toBeLessThanOrEqual(256);

    Livewire::actingAs($me->fresh())->test(Profile::class)->set('photo', UploadedFile::fake()->image('me2.png', 800, 800))->assertHasNoErrors();
    Storage::disk('public')->assertMissing($first);
});

it('refuses anything that is not a photo, and photos that are too large', function () {
    $me = staff(Role::Admin);

    Livewire::actingAs($me)->test(Profile::class)
        ->set('photo', UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'))->assertHasErrors('photo');
    Livewire::actingAs($me)->test(Profile::class)
        ->set('photo', UploadedFile::fake()->create('evil.svg', 5, 'image/svg+xml'))->assertHasErrors('photo');
    Livewire::actingAs($me)->test(Profile::class)
        ->set('photo', UploadedFile::fake()->image('huge.jpg', 5000, 5000))->assertHasErrors('photo');
    Livewire::actingAs($me)->test(Profile::class)
        ->set('photo', UploadedFile::fake()->image('heavy.jpg', 1000, 1000)->size(UploadRules::MAX_KB + 1))->assertHasErrors('photo');

    expect($me->fresh()->avatar_path)->toBeNull();
});

it('only accepts photos as temporary uploads anywhere in the project', function () {
    expect(config('livewire.temporary_file_upload.rules'))->toContain('mimes:jpg,jpeg,png,webp')
        ->and(config('livewire.temporary_file_upload.rules'))->toContain('max:'.UploadRules::MAX_KB);
});

it('converts the shop logo to WebP and the favicon to a re-encoded PNG', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Business::class)
        ->set('form.phone', '01711111111')
        ->set('logo', UploadedFile::fake()->image('logo.png', 2400, 800))
        ->set('favicon', UploadedFile::fake()->image('icon.jpg', 1024, 1024))
        ->call('save')->assertHasNoErrors();

    $logo = settings('business.logo_path');
    $favicon = settings('business.favicon_path');
    expect($logo)->toEndWith('.webp')->and($favicon)->toEndWith('.png');
    [$lw] = getimagesizefromstring(Storage::disk('public')->get($logo));
    [$fw, , $type] = getimagesizefromstring(Storage::disk('public')->get($favicon));
    expect($lw)->toBeLessThanOrEqual(800)->and($fw)->toBeLessThanOrEqual(512)->and($type)->toBe(IMAGETYPE_PNG);
});

it('uses the same photo rules for every upload', function () {
    $files = ['Admin/Categories/Index', 'Admin/Content/Banners', 'Admin/Landing/Edit', 'Admin/Products/Form', 'Admin/Profile',
        'Admin/Settings/Business', 'Admin/Settings/Storefront', 'Storefront/Account', 'Storefront/ProductReviews'];
    foreach ($files as $f) {
        $code = file_get_contents(app_path('Livewire/'.$f.'.php'));
        expect($code)->toContain('UploadRules::')->and($code)->not->toContain("'max:5120'")->and($code)->not->toContain('->store(\'avatars\'');
    }
});
