<?php

namespace App\Domain\Catalog\Jobs;

use App\Domain\Catalog\Import\ImportException;
use App\Domain\Catalog\Import\ImportRunner;
use App\Domain\Catalog\Import\RemotePhoto;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\ImageProcessor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Arr;
use Throwable;

/** Downloads the photos of one imported product. A photo that fails is noted on the import; the product stays. */
class FetchProductPhotos implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 80;

    /** @param list<string> $urls */
    public function __construct(public int $productId, public array $urls, public int $importId)
    {
        $this->afterCommit();
    }

    public function handle(RemotePhoto $remote, ImageProcessor $images, ImportRunner $runner): void
    {
        $product = Product::query()->find($this->productId);
        if (! $product || $product->images()->exists()) {
            return;
        }
        foreach ($this->urls as $position => $url) {
            $file = null;
            try {
                $file = $remote->fetch($url);
                $stored = $images->store($file, 'products');
                $product->images()->create([...Arr::only($stored, ['path', 'sizes', 'width', 'height']), 'alt' => $product->name, 'position' => $position]);
            } catch (Throwable $e) {
                if (! $e instanceof ImportException) {
                    report($e);
                }
                $runner->photoProblem($this->importId, $product->name, 'Photo '.($position + 1).': '.($e instanceof ImportException ? $e->getMessage() : 'it could not be read.'));
            } finally {
                if ($file !== null) {
                    @unlink($file);
                }
            }
        }
    }
}
