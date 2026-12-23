<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Models\Product;
use App\Domain\Digital\Models\ProductFile;
use App\Domain\Media\ChunkedUpload;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Upload of a file that customers get after they paid, in small pieces (ChunkedUpload), to the private disk. */
class ProductFileController extends Controller
{
    public const MAX_FILES = 20;

    public static function maxBytes(): int
    {
        return (int) config('hellosquare.product_file_max_mb', 200) * 1024 * 1024;
    }

    public function store(Request $request, Product $product, AuditLogger $audit): JsonResponse
    {
        Gate::authorize(P::ManageProducts->value);
        Gate::authorize(P::EditProducts->value);
        $name = mb_substr(trim((string) preg_replace('/[\x00-\x1F\/\\\\:*?"<>|]+/u', ' ', (string) $request->input('name'))), -160);
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (! in_array($extension, ProductFile::TYPES, true)) {
            throw ValidationException::withMessages(['name' => 'This kind of file cannot be sold. Put it in a ZIP file first.']);
        }
        if (ProductFile::query()->where('product_id', $product->id)->count() >= self::MAX_FILES) {
            throw ValidationException::withMessages(['name' => 'A product can have at most '.self::MAX_FILES.' files. Put them in one ZIP file.']);
        }
        $part = ChunkedUpload::receive($request, 'product-file', self::maxBytes(), 'The file is too large (at most '.(self::maxBytes() / 1024 / 1024).' MB).');
        if ($part === null) {
            return response()->json(['done' => false]);
        }
        $path = 'product-files/'.$product->id.'/'.bin2hex(random_bytes(16)).'.'.$extension;
        $size = (int) filesize($part);
        $stream = fopen($part, 'rb');
        $saved = $stream !== false && Storage::disk(ProductFile::DISK)->put($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }
        @unlink($part);
        if (! $saved) {
            throw ValidationException::withMessages(['name' => 'The file could not be saved. Is the disk full?']);
        }
        $file = (new ProductFile)->forceFill(['product_id' => $product->id, 'name' => $name, 'path' => $path, 'size' => $size]);
        $file->save();
        $audit->log('product.file_added', $product, [], ['file' => $name]);

        return response()->json(['done' => true]);
    }
}
