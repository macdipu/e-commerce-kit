<?php

namespace App\Domain\Catalog\Import;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Actions\SaveProduct;
use App\Domain\Catalog\Jobs\FetchProductPhotos;
use App\Domain\Catalog\Jobs\ImportProducts;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImport;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\InventoryService;
use App\Domain\Support\Slugger;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/** Reads a file into an import, starts it, and saves its products one by one (each in its own transaction). */
class ImportRunner
{
    public const MAX_PROBLEMS = 500;

    public function __construct(private SaveProduct $save, private InventoryService $inventory, private AuditLogger $audit) {}

    public static function planner(?User $user, string $newStatus): ImportPlanner
    {
        return new ImportPlanner((bool) $user?->can(P::ManageInventory->value), (bool) $user?->can(P::ManageCategories->value), $newStatus);
    }

    public static function mayImport(?User $user): bool
    {
        return $user !== null && $user->is_active && $user->can(P::ManageProducts->value) && $user->can(P::CreateProducts->value) && $user->can(P::EditProducts->value);
    }

    /** Keep the file's rows for the preview. Nothing in the shop changes. */
    public function open(string $raw, string $fileName, User $user): ProductImport
    {
        $file = ImportFile::read($raw);
        $items = self::planner($user, 'draft')->group($file->rows);

        ProductImport::query()->where('status', ProductImport::PREVIEW)->where('created_at', '<', now()->subWeek())->delete();
        $import = new ProductImport;
        $import->forceFill(['user_id' => $user->id, 'file_name' => mb_substr($fileName, 0, 120) ?: 'products.csv', 'items' => $items, 'unused' => array_slice($file->unused, 0, 50), 'total' => count($items)])->save();

        return $import;
    }

    /** @return bool false when it was started already (two clicks, two people) */
    public function start(ProductImport $import, string $newStatus, User $user): bool
    {
        $started = ProductImport::query()->whereKey($import->id)->where('status', ProductImport::PREVIEW)
            ->update(['status' => ProductImport::RUNNING, 'new_status' => $newStatus === 'active' ? 'active' : 'draft', 'user_id' => $user->id]) === 1;
        if ($started) {
            $this->audit->log('products.import_started', $import, [], ['file' => $import->file_name, 'products' => $import->total]);
            ImportProducts::dispatch($import->id);
        }

        return $started;
    }

    /** Save the next product of the import. @return bool true when there is more to do */
    public function next(int $importId): bool
    {
        $user = ProductImport::query()->findOrFail($importId)->user;
        if (! self::mayImport($user)) {
            ProductImport::query()->whereKey($importId)->where('status', ProductImport::RUNNING)->update(['status' => ProductImport::STOPPED, 'finished_at' => now()]);

            return false;
        }

        try {
            return $this->step($importId, $user);
        } catch (Throwable $e) {
            // This product was rolled back: note why and go on with the next one.
            if (! $e instanceof InvalidArgumentException) {
                report($e);
            }

            return $this->step($importId, $user, 'This product could not be saved. Try it on the product page.');
        }
    }

    private function step(int $importId, User $user, ?string $failed = null): bool
    {
        return DB::transaction(function () use ($importId, $user, $failed) {
            // The place in the file moves in the same transaction, so a repeated job never does a product twice.
            $import = ProductImport::query()->lockForUpdate()->findOrFail($importId);
            $item = $import->items[$import->position] ?? null;
            if ($import->status !== ProductImport::RUNNING) {
                return false;
            }
            if ($item !== null) {
                $plan = self::planner($user, $import->new_status)->prepare([$item])->plan($item);
                if ($failed !== null) {
                    $plan = ['action' => 'error', 'errors' => [$failed]] + $plan;
                }
                match ($plan['action']) {
                    'create' => $this->create($plan, $import),
                    'update' => $this->update($plan, $import),
                    default => null,
                };
                $counter = ['create' => 'created_count', 'update' => 'updated_count', 'same' => 'same_count', 'error' => 'failed_count'][$plan['action']];
                $import->{$counter}++;
                if ($plan['action'] === 'error') {
                    $import->problems = self::noted($import->problems, $plan['line'], $plan['name'] ?: (string) $plan['sku'], implode(' ', $plan['errors']));
                }
                $import->position++;
            }
            $more = $import->position < $import->total;
            if (! $more) {
                $import->forceFill(['status' => ProductImport::DONE, 'finished_at' => now(), 'items' => null]);
                $this->audit->log('products.imported', $import, [], Arr::only($import->getAttributes(), ['file_name', 'created_count', 'updated_count', 'same_count', 'failed_count']));
            }
            $import->save();

            return $more;
        });
    }

    /** A photo that could not be fetched, noted beside the import's other problems. */
    public function photoProblem(int $importId, string $product, string $text): void
    {
        DB::transaction(function () use ($importId, $product, $text) {
            $import = ProductImport::query()->lockForUpdate()->find($importId);
            $import?->forceFill(['problems' => self::noted($import->problems, 0, $product, $text)])->save();
        });
    }

    /**
     * @param  list<array{line: int, name: string, text: string}>|null  $problems
     * @return list<array{line: int, name: string, text: string}>
     */
    private static function noted(?array $problems, int $line, string $name, string $text): array
    {
        return array_slice([...($problems ?? []), ['line' => $line, 'name' => mb_substr($name, 0, 120), 'text' => mb_substr($text, 0, 500)]], 0, self::MAX_PROBLEMS);
    }

    /** @param array<string, mixed> $plan */
    private function create(array $plan, ProductImport $import): void
    {
        $set = $plan['set'];
        $product = $this->save->handle(null, ['category_ids' => $this->categoryIds($set['categories'])] + $set);
        $this->fetchPhotos($product, $set['photos'], $import);
        $this->audit->log('product.created', $product, [], $product->only(['name', 'price', 'status', 'stock']));
    }

    /** @param array<string, mixed> $plan */
    private function update(array $plan, ProductImport $import): void
    {
        $set = $plan['set'];
        /** @var Product $product */
        $product = Product::query()->lockForUpdate()->findOrFail($plan['product']->id);
        $old = $product->only(['name', 'price', 'status', 'stock']);

        if ($plan['variant']) {
            /** @var ProductVariant $variant */
            $variant = ProductVariant::query()->lockForUpdate()->findOrFail($plan['variant']->id);
            $variant->fill($set['attributes'] ?? [])->save();
            if (isset($set['stock'])) {
                $this->inventory->set($product, $variant, $set['stock'], 'manual', 'Set from a product file');
            }
            $this->save->refreshFromVariants($product->refresh());
        } else {
            $attributes = $set['attributes'] ?? [];
            if (($attributes['status'] ?? null) === 'active' && ! $product->published_at) {
                $attributes['published_at'] = now();
            }
            $product->fill($attributes)->save();
            if (isset($set['stock'])) {
                $this->inventory->set($product, null, $set['stock'], 'manual', 'Set from a product file');
            }
            if (isset($set['categories'])) {
                $product->categories()->sync($this->categoryIds($set['categories']));
            }
            if (isset($set['tags'])) {
                $this->save->syncTags($product, $set['tags']);
            }
            if (isset($set['details'])) {
                $this->save->changeDetails($product, $set['details']);
            }
            $this->fetchPhotos($product, $set['photos'] ?? [], $import);
        }
        $this->audit->log('product.updated', $product, $old, $product->refresh()->only(['name', 'price', 'status', 'stock']));
    }

    /**
     * The categories of a plan, making the ones that are missing, each with the main categories above it.
     *
     * @param  list<array{id: int|null, path: list<string>}>  $categories
     * @return list<int>
     */
    private function categoryIds(array $categories): array
    {
        $ids = [];
        foreach ($categories as $category) {
            $parent = null;
            if ($category['id'] === null) {
                foreach ($category['path'] as $name) {
                    $found = Category::query()->where('parent_id', $parent)->where('name', $name)->first()
                        ?? Category::query()->create(['name' => $name, 'slug' => Slugger::unique(Category::class, $name), 'parent_id' => $parent,
                            'position' => (int) Category::query()->max('position') + 1, 'is_active' => true]);
                    $parent = $found->id;
                }
            }
            for ($id = $category['id'] ?? $parent; $id !== null && ! in_array($id, $ids, true); $id = Category::query()->find($id)?->parent_id) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /** @param list<string> $urls */
    private function fetchPhotos(Product $product, array $urls, ProductImport $import): void
    {
        if ($urls !== []) {
            FetchProductPhotos::dispatch($product->id, $urls, $import->id);
        }
    }
}
