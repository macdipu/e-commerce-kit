<?php

namespace Database\Seeders\Demo;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\ImageProcessor;
use App\Domain\Content\Models\Banner;
use App\Domain\Settings\AppMode;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;

/** Home page banners (top slider, side and promo row), drawn like the products. */
class DemoBannerSeeder extends Seeder
{
    public function run(ImageProcessor $images): void
    {
        AppMode::assertDemo('Demo banners');

        if (Banner::query()->exists()) {
            return; // never touch banners a shop already made
        }

        if (Product::query()->where('sku', DemoShop::marketing()['main'][0])->doesntExist()) {
            return; // the catalog is of another shop, the links would lead nowhere
        }
        foreach (DemoShop::banners() as $i => $data) {
            $file = (string) tempnam(sys_get_temp_dir(), 'demo');
            [$width, $height] = $data['size'];
            try {
                $stored = $images->store(DemoImageFactory::banner($width, $height, $data['background'], $data['items'], $file), 'banners', Banner::SIZES, 82);
            } finally {
                @unlink($file);
            }
            $this->add($stored, ['button_text' => $data['button'], 'position' => $i] + Arr::only($data, ['placement', 'title', 'subtitle', 'link']));
        }
    }

    /**
     * @param  array{path: string, sizes: array<string, string>, width: int, height: int}  $stored
     * @param  array<string, mixed>  $attributes
     */
    private function add(array $stored, array $attributes): void
    {
        $banner = new Banner($attributes + ['is_active' => true]);
        $banner->forceFill(['image_path' => $stored['path'], 'image_sizes' => $stored['sizes'], 'width' => $stored['width'], 'height' => $stored['height']]);
        $banner->save();
    }
}
