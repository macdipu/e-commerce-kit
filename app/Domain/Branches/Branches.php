<?php

namespace App\Domain\Branches;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\BranchStock;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\ShopTypes\Modules;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/** Which branches there are, which one a staff member is limited to, and the stock in each. */
class Branches
{
    public static function main(): Branch
    {
        return Branch::query()->where('is_main', true)->firstOrFail();
    }

    /** @return Collection<int, Branch> main first */
    public static function active(): Collection
    {
        return Branch::query()->where('is_active', true)->orderByDesc('is_main')->orderBy('name')->get();
    }

    /** The one branch this person works in, or null when they may see all (or branches are switched off). */
    public static function of(?User $user): ?Branch
    {
        return $user?->branch_id !== null && Modules::on('branches') ? $user->branch : null;
    }

    /** May this person change stock in, or sell from, this branch? */
    public static function allows(?User $user, Branch $branch): bool
    {
        $own = self::of($user);

        return $own === null || $own->is($branch);
    }

    /** They may work with the main branch: website orders and the stock on the product pages. */
    public static function atMain(?User $user): bool
    {
        return self::of($user)->is_main ?? true;
    }

    /** @return Collection<int, Branch> the branches this person can choose from */
    public static function choices(?User $user): Collection
    {
        return self::active()->filter(fn (Branch $b) => self::allows($user, $b))->values();
    }

    /** The branch behind a branch_id column (empty = main). */
    public static function find(?int $key): Branch
    {
        return $key === null ? self::main() : Branch::query()->findOrFail($key);
    }

    public static function stock(Branch $branch, Product $product, ?ProductVariant $variant, bool $lock = false): int
    {
        if ($branch->is_main) {
            return ($variant ?? $product)->stock;
        }

        return (int) BranchStock::query()->where('branch_id', $branch->id)->where('product_id', $product->id)
            ->where('product_variant_id', $variant?->id)->when($lock, fn ($q) => $q->lockForUpdate())->value('stock');
    }

    /** Units in all branches together, for the average cost price. */
    public static function everywhere(Product $product, ?ProductVariant $variant): int
    {
        return max(0, ($variant ?? $product)->stock)
            + (int) BranchStock::query()->where('product_id', $product->id)->where('product_variant_id', $variant?->id)->where('stock', '>', 0)->sum('stock');
    }

    /**
     * For showing only: put a branch's numbers on loaded products and variations. Never save these models.
     *
     * @param  iterable<Product>  $products
     * @param  iterable<ProductVariant>  $variants
     */
    public static function showStock(?Branch $branch, iterable $products, iterable $variants): void
    {
        if ($branch === null || $branch->is_main) {
            return;
        }
        $products = collect($products);
        $variants = collect($variants);
        $rows = BranchStock::query()->where('branch_id', $branch->id)->whereIn('product_id', $products->pluck('id')->merge($variants->pluck('product_id'))->unique())->get();
        $products->each(fn (Product $p) => $p->stock = (int) $rows->where('product_id', $p->id)->sum('stock'));
        $variants->each(fn (ProductVariant $v) => $v->stock = (int) $rows->where('product_variant_id', $v->id)->sum('stock'));
    }
}
