<?php

use App\Domain\Content\Models\Banner;

it('shows the fixed offer next to the headline, apart from the slider', function () {
    $banner = fn (string $placement, array $extra = []) => Banner::query()->forceCreate($extra + ['placement' => $placement, 'image_path' => 'banners/x.webp', 'link' => '/shop', 'is_active' => true]);
    $banner('home_hero', ['title' => 'A slide']);
    $this->get('/')->assertOk()->assertSee('A slide')->assertDontSee('Honey week');

    $banner('home_side', ['title' => 'Honey week']);
    $this->get('/')->assertOk()->assertSeeInOrder(['Honey week', 'A slide']);
});
