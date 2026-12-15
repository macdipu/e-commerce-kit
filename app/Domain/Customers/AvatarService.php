<?php

namespace App\Domain\Customers;

use App\Domain\Catalog\Services\ImageProcessor;
use App\Domain\Customers\Models\Customer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Shopper profile pictures: re-encoded to one small square-ish WebP (also strips
 * EXIF such as GPS location), the old picture is deleted when replaced or removed.
 */
class AvatarService
{
    public const SIZE = 256;

    public function __construct(private ImageProcessor $images) {}

    public function store(Customer $customer, UploadedFile $file): void
    {
        $stored = $this->images->store($file, 'avatars', ['avatar' => self::SIZE], 80);
        $old = $customer->avatar_path;
        $customer->forceFill(['avatar_path' => $stored['path']])->save();
        $this->deleteFile($old);
    }

    public function remove(Customer $customer): void
    {
        $old = $customer->avatar_path;
        $customer->forceFill(['avatar_path' => null])->save();
        $this->deleteFile($old);
    }

    private function deleteFile(?string $path): void
    {
        if ($path) {
            Storage::disk(config('hellosquare.media_disk'))->delete($path);
        }
    }
}
