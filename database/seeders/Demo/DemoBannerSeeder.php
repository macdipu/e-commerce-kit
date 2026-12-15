<?php

namespace Database\Seeders\Demo;

use App\Domain\Catalog\Services\ImageProcessor;
use App\Domain\Content\Models\Banner;
use App\Domain\Settings\AppMode;
use Illuminate\Database\Seeder;

/** Home page banners (top slider + promo row) with real public-domain photos (photos/CREDITS.md). */
class DemoBannerSeeder extends Seeder
{
    public function run(ImageProcessor $images): void
    {
        AppMode::assertDemo('Demo banners');

        if (Banner::query()->exists()) {
            return; // never touch banners a shop already made
        }

        $banners = [
            // Picture-only slides (shops usually upload banners with their own text designed in).
            ['home_hero', 'hero-honey', null, null, null, '/products/sundarbans-wild-honey'],
            ['home_hero', 'hero-family', null, null, null, '/shop'],
            ['home_side', 'side-cooking', null, null, null, '/shop'],
            ['home_middle', 'promo-market', 'ঘরে বসেই বাজার', 'Fresh groceries delivered across Bangladesh', 'এখনই কিনুন', '/shop'],
            ['home_middle', 'promo-honey', 'মধু ও গুড়', null, null, '/category/honey'],
            ['home_middle', 'promo-pantry', 'খেজুর ও বাদাম', null, null, '/category/dates-nuts'],
        ];

        foreach ($banners as $i => [$placement, $photo, $title, $subtitle, $button, $link]) {
            $file = __DIR__.'/photos/banners/'.$photo.'.jpg';
            if (! is_file($file)) {
                continue;
            }
            $stored = $images->store($file, 'banners', Banner::SIZES, 82);
            $banner = new Banner([
                'placement' => $placement, 'title' => $title, 'subtitle' => $subtitle,
                'button_text' => $button, 'link' => $link, 'position' => $i, 'is_active' => true,
            ]);
            $banner->forceFill(['image_path' => $stored['path'], 'image_sizes' => $stored['sizes'], 'width' => $stored['width'], 'height' => $stored['height']]);
            $banner->save();
        }
    }
}
