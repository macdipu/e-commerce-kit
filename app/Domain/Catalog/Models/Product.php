<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Enums\DetailKind;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\ProductLinks;
use App\Domain\Catalog\SkuGenerator;
use App\Domain\Digital\Models\ProductFile;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\ShopTypes\Modules;
use App\Domain\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A product in the catalog.
 *
 * - simple:   one price, one stock number
 * - variable: options (e.g. Size) and variants, each with its own price/stock;
 *             `price`/`stock` here are denormalised (cheapest variant / total stock)
 * - bundle:   a fixed combo with its own SKU and price; availability comes from
 *             component stock ("components" mode) or its own stock ("own" mode)
 *
 * `stock` is changed only through InventoryService and is not mass assignable.
 *
 * @property int $id
 * @property ProductType $type
 * @property string $name
 * @property string $slug
 * @property string|null $sku
 * @property string|null $short_description
 * @property string|null $description
 * @property int $price
 * @property int|null $compare_at_price
 * @property int|null $cost_price
 * @property bool $track_stock
 * @property Carbon|null $sold_out_until "Sold out today" (Restaurant)
 * @property int $stock
 * @property int $low_stock_threshold
 * @property bool $allow_backorder
 * @property string $preorder_mode off | waitlist | preorder
 * @property int $preorder_advance_percent
 * @property string|null $preorder_note
 * @property string $bundle_stock_mode
 * @property ProductStatus $status
 * @property bool $is_featured
 * @property int|null $weight_grams
 * @property string $delivery_charge_mode default | free | fixed
 * @property int|null $delivery_charge fixed charge in poisha (mode "fixed")
 * @property string|null $brand
 * @property int|null $warranty_months
 * @property string $kind goods | online (DigitalGoods) | booking (Bookings)
 * @property string|null $online_text
 * @property string $booking_at shop | customer
 * @property int $booking_days how many days ahead
 * @property int $booking_notice hours
 * @property int|null $min_age
 * @property int|null $vat_rate hundredths of a percent; null: the shop's rate (Finance\Vat)
 * @property bool $has_serials staff write down the serial number of each unit sold
 * @property string|null $unit_label
 * @property string|null $video_url
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property string|null $custom_path optional short link, e.g. "eid-panjabi" for shop.com/eid-panjabi (D-060)
 * @property array<string, mixed>|null $page_design the owner's own page design (ProductPageDesign, D-060)
 * @property int $sold_count
 * @property int $position
 * @property Carbon|null $published_at
 * @property-read int|string|null $sold_units units sold in real orders (scopeWithSoldUnits)
 */
class Product extends Model
{
    use SoftDeletes;

    public const PREORDER_OFF = 'off';

    /** Coming soon: shoppers join a waitlist; nobody can order yet. */
    public const PREORDER_WAITLIST = 'waitlist';

    /** Shoppers order now and pay an advance (50% or 100%); stock may be zero. */
    public const PREORDER_OPEN = 'preorder';

    /** Advance choices the owner can pick. */
    public const ADVANCE_CHOICES = [50, 100];

    /** Delivery charge: use the shop's delivery areas (Settings → Delivery). */
    public const DELIVERY_DEFAULT = 'default';

    /** This product ships free. */
    public const DELIVERY_FREE = 'free';

    /** The same delivery charge everywhere (delivery_charge, poisha). */
    public const DELIVERY_FIXED = 'fixed';

    public const DELIVERY_MODES = [self::DELIVERY_DEFAULT, self::DELIVERY_FREE, self::DELIVERY_FIXED];

    protected $attributes = ['kind' => 'goods', 'booking_at' => 'shop', 'booking_days' => 30, 'booking_notice' => 2];

    protected $fillable = [
        'type', 'name', 'brand', 'slug', 'sku', 'short_description', 'description',
        'price', 'compare_at_price', 'cost_price', 'track_stock', 'low_stock_threshold',
        'allow_backorder', 'preorder_mode', 'preorder_advance_percent', 'preorder_note', 'bundle_stock_mode', 'status', 'is_featured', 'weight_grams',
        'delivery_charge_mode', 'delivery_charge',
        'unit_label', 'vat_rate', 'warranty_months', 'has_serials', 'video_url', 'seo_title', 'seo_description', 'position', 'published_at',
        'custom_path',
    ];

    /** Every product gets a SKU (order management systems match by SKU, D-049). */
    protected static function booted(): void
    {
        static::saving(function (Product $product): void {
            if (trim((string) $product->sku) === '') {
                $product->sku = SkuGenerator::make('P');
            }
        });
        // Old slugs and short links keep leading here (links already shared in ads and posts).
        static::updated(fn (Product $product) => ProductLinks::remember($product));
        static::created(fn (Product $product) => ProductLinks::forgetLive($product));
    }

    protected function casts(): array
    {
        return [
            'type' => ProductType::class,
            'status' => ProductStatus::class,
            'price' => 'integer',
            'compare_at_price' => 'integer',
            'cost_price' => 'integer',
            'delivery_charge' => 'integer',
            'warranty_months' => 'integer',
            'booking_days' => 'integer',
            'booking_notice' => 'integer',
            'min_age' => 'integer',
            'vat_rate' => 'integer',
            'has_serials' => 'boolean',
            'stock' => 'integer',
            'track_stock' => 'boolean',
            'sold_out_until' => 'datetime',
            'allow_backorder' => 'boolean',
            'preorder_advance_percent' => 'integer',
            'is_featured' => 'boolean',
            'low_stock_threshold' => 'integer',
            'sold_count' => 'integer',
            'position' => 'integer',
            'published_at' => 'datetime',
            'page_design' => 'array',
        ];
    }

    // ---- Relations -------------------------------------------------------

    /** @return BelongsToMany<Category, $this> */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    /** @return BelongsToMany<Tag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    /** @return HasMany<ProductImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasOne<ProductImage, $this> */
    public function primaryImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)->ofMany(['position' => 'min', 'id' => 'min']);
    }

    /** @return HasMany<ProductOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(ProductOption::class)->orderBy('position');
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<BundleItem, $this> */
    public function bundleItems(): HasMany
    {
        return $this->hasMany(BundleItem::class, 'bundle_product_id');
    }

    /**
     * "Frequently bought together" products picked by the shop (see FrequentlyBoughtTogether).
     *
     * @return BelongsToMany<Product, $this>
     */
    public function pairedProducts(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_pairings', 'product_id', 'paired_product_id')
            ->withPivot('position')->withTimestamps()->orderByPivot('position');
    }

    /** @return HasMany<ProductDetailValue, $this> */
    public function detailValues(): HasMany
    {
        return $this->hasMany(ProductDetailValue::class);
    }

    /**
     * The details to show ("Age: 3–5 years, 6–8 years"), in the owner's order.
     * Load detailValues.detail and detailValues.choice first when there are many products.
     *
     * @return array<string, string> name => value
     */
    public function detailRows(): array
    {
        $rows = [];
        foreach ($this->detailGroups() as $group) {
            $rows += $group; // + keeps names that look like numbers
        }

        return $rows;
    }

    /**
     * The Table specifications this product shows (size chart, nutrition facts…), in the owner's order: its own
     * table, else the standard table of a specification asked for in its categories. Tables without values are left out.
     *
     * @return list<array{name: string, near_sizes: bool, columns: list<string>, rows: list<list<string>>, note: string|null}>
     */
    public function specTables(): array
    {
        $specs = ProductDetail::query()->where('kind', DetailKind::Table->value)->ordered()->with('categories:id')->get();
        if ($specs->isEmpty()) {
            return [];
        }
        $this->loadMissing(['detailValues', 'categories:id']);
        $own = $this->detailValues->whereNotNull('table_value')->keyBy('product_detail_id');
        $parentOf = $specs->contains(fn (ProductDetail $d) => $d->categories->isNotEmpty()) ? Category::query()->pluck('parent_id', 'id') : collect();
        $categoryIds = $this->categories->pluck('id')->map(fn ($id) => (int) $id)->all();

        $tables = [];
        foreach ($specs as $spec) {
            $table = $own->get($spec->id)->table_value ?? ($spec->appliesTo($categoryIds, $parentOf) ? $spec->standard_table : null);
            if (ProductDetail::tableFilledIn($table)) {
                $tables[] = ['name' => $spec->name, 'near_sizes' => $spec->near_sizes, 'columns' => $table['columns'], 'rows' => $table['rows'], 'note' => $table['note'] ?? null];
            }
        }

        return $tables;
    }

    /**
     * The same, under the owner's group headings ("Display", "Battery"); details without a group come first, under "".
     *
     * @return array<string, array<string, string>> group => name => value
     */
    public function detailGroups(): array
    {
        $this->loadMissing(['detailValues.detail', 'detailValues.choice']);

        $rows = $this->detailValues->filter(fn (ProductDetailValue $v) => $v->detail !== null)
            ->sortBy([
                fn (ProductDetailValue $a, ProductDetailValue $b) => [$a->detail?->position, $a->product_detail_id, $a->choice?->position, $a->id]
                    <=> [$b->detail?->position, $b->product_detail_id, $b->choice?->position, $b->id],
            ])
            ->groupBy('product_detail_id')
            ->map(fn ($values) => [
                'group' => (string) $values->first()->detail->group,
                'name' => $values->first()->detail->name,
                'value' => $values->map(fn (ProductDetailValue $v) => $v->display($v->detail))->filter(fn (string $s) => $s !== '')->implode(', '),
            ])
            ->filter(fn (array $row) => $row['value'] !== '');

        $groups = ['' => []]; // ungrouped first
        foreach ($rows as $row) {
            $groups[$row['group']][$row['name']] = $row['value'];
        }

        return array_filter($groups);
    }

    /** @return HasMany<InventoryMovement, $this> */
    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class)->latest('id');
    }

    // ---- Scopes ----------------------------------------------------------

    /**
     * Products customers may see: active and published.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->where('status', ProductStatus::Active->value)
            ->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    /**
     * Eager loads needed by product cards (avoid N+1 queries).
     *
     * @param  Builder<Product>  $query
     */
    /**
     * Relations a product card needs (bundle parts compute bundle availability).
     *
     * @return array<int|string, mixed>
     */
    public static function cardRelations(): array
    {
        return [
            'primaryImage',
            'variants' => fn ($q) => $q->where('is_active', true),
            'bundleItems.component', 'bundleItems.componentVariant',
        ];
    }

    public function scopeForCards(Builder $query): void
    {
        $query->with(self::cardRelations());
    }

    /**
     * Products whose stock number matters to customers: tracked, not sold without stock
     * (no back-orders or pre-orders) and not a bundle that uses its parts' stock.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeStockCounted(Builder $query): void
    {
        $query->where('track_stock', true)->where('allow_backorder', false)->where('preorder_mode', self::PREORDER_OFF)
            ->where(fn ($q) => $q->where('type', '!=', ProductType::Bundle->value)->orWhere('bundle_stock_mode', 'own'));
    }

    /**
     * Low stock: still in stock, but at or below the product's alert level, or one of its
     * variations is at or below the alert level set for that variation.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeLowStock(Builder $query): void
    {
        $query->stockCounted()->belowAlertLevel();
    }

    /**
     * Out of stock: nothing left to sell.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeOutOfStock(Builder $query): void
    {
        $query->stockCounted()->where('stock', '<=', 0);
    }

    /**
     * Can be bought now (the "In stock" filter): has stock, or is sold without stock. A bundle
     * that uses its parts' stock needs every part.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeAvailable(Builder $query): void
    {
        $query->whereNot(fn (Builder $q) => $q->outOfStock())
            ->when(Modules::on('restaurant'), fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('sold_out_until')->orWhere('sold_out_until', '<=', now())))
            ->whereNot(fn (Builder $q) => $q->where('type', ProductType::Bundle->value)->where('bundle_stock_mode', 'components')
                ->whereHas('bundleItems', fn (Builder $item) => $item
                    ->whereHas('component', fn (Builder $c) => $c->stockCounted())
                    ->whereRaw('bundle_items.quantity > COALESCE((SELECT v.stock FROM product_variants v WHERE v.id = bundle_items.component_variant_id), (SELECT p.stock FROM products p WHERE p.id = bundle_items.component_product_id))')));
    }

    /**
     * Adds `sold_units`: units sold in real orders. Cancelled, returned, duplicate
     * and fraud orders do not count.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeWithSoldUnits(Builder $query): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select('products.*');
        }
        $query->selectSub(
            OrderItem::query()->selectRaw('COALESCE(SUM(order_items.quantity), 0)')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->whereColumn('order_items.product_id', 'products.id')
                ->whereNotIn('orders.status', OrderStatus::voidValues()),
            'sold_units'
        );
    }

    /** Fixed delivery charge for this product in poisha, or null when it uses the shop default. */
    public function deliveryChargeOverride(): ?int
    {
        return match ($this->delivery_charge_mode) {
            self::DELIVERY_FREE => 0,
            self::DELIVERY_FIXED => max(0, (int) $this->delivery_charge),
            default => null,
        };
    }

    // ---- Helpers ---------------------------------------------------------

    public function isVariable(): bool
    {
        return $this->type === ProductType::Variable;
    }

    /** Sent online: files or a text, after payment. */
    public function isOnline(): bool
    {
        return $this->kind === 'online' && Modules::on('digital');
    }

    /** A service with a time to choose. */
    public function isBooking(): bool
    {
        return $this->kind === 'booking' && Modules::on('bookings');
    }

    /** False while the part of the shop that sells this kind of product is switched off. */
    public function kindIsOn(): bool
    {
        return $this->kind === 'goods' || $this->isOnline() || $this->isBooking();
    }

    public function minAge(): ?int
    {
        return $this->min_age !== null && Modules::on('age') ? $this->min_age : null;
    }

    /** @return HasMany<ProductFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(ProductFile::class);
    }

    public function isBundle(): bool
    {
        return $this->type === ProductType::Bundle;
    }

    public function isVisible(): bool
    {
        return $this->status === ProductStatus::Active
            && ($this->published_at === null || $this->published_at->isPast());
    }

    /** The 11-character video id from a YouTube link (watch, youtu.be, shorts, embed, live), or null. */
    public static function youtubeIdFrom(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '' || ! preg_match('~^https?://(?:www\.|m\.)?(?:youtube\.com|youtube-nocookie\.com|youtu\.be)/~i', $url)) {
            return null;
        }

        return preg_match('~(?:youtu\.be/|[?&]v=|/shorts/|/embed/|/live/)([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])~', $url, $m) ? $m[1] : null;
    }

    public function youtubeId(): ?string
    {
        return self::youtubeIdFrom($this->video_url);
    }

    public function discountPercent(): int
    {
        return Money::discountPercent($this->price, $this->compare_at_price);
    }

    /**
     * Units customers can buy right now (null = unlimited / not tracked).
     * Requires `variants` (variable) or `bundleItems.component(.variants)` (bundle) to be loaded for accuracy.
     */
    public function availableStock(): ?int
    {
        if ($this->isSoldOutToday()) {
            return 0;
        }
        if ($this->sellsWithoutStock()) {
            return null;
        }

        if ($this->isBundle() && $this->bundle_stock_mode === 'components') {
            $available = null;
            foreach ($this->bundleItems as $item) {
                $component = $item->componentVariant ?? $item->component;
                if ($component instanceof Product && ! $component->track_stock) {
                    continue;
                }
                $units = intdiv(max(0, (int) $component?->stock), max(1, $item->quantity));
                $available = $available === null ? $units : min($available, $units);
            }

            return $available ?? 0;
        }

        return max(0, $this->stock);
    }

    /** Marked "sold out today" by staff: back by itself the next morning. Its stock number does not change. */
    public function isSoldOutToday(): bool
    {
        return $this->sold_out_until !== null && $this->sold_out_until->isFuture() && Modules::on('restaurant');
    }

    /** Can this variation be bought now? */
    public function hasVariantInStock(ProductVariant $variant): bool
    {
        return ! $this->isSoldOutToday() && ($this->sellsWithoutStock() || $variant->stock > 0);
    }

    /** Orders are taken even with no stock: stock not tracked, "keep selling", or pre-order open. */
    public function sellsWithoutStock(): bool
    {
        return ! $this->track_stock || $this->allow_backorder || $this->isPreorder();
    }

    /** Pre-order is open: order now, pay an advance. */
    public function isPreorder(): bool
    {
        return $this->preorder_mode === self::PREORDER_OPEN;
    }

    /** Coming soon: only the waitlist, no orders. */
    public function isWaitlist(): bool
    {
        return $this->preorder_mode === self::PREORDER_WAITLIST;
    }

    /** Advance a pre-order asks for (50 or 100). */
    public function advancePercent(): int
    {
        return in_array($this->preorder_advance_percent, self::ADVANCE_CHOICES, true) ? $this->preorder_advance_percent : 100;
    }

    public function inStock(): bool
    {
        $available = $this->availableStock();

        return $available === null || $available > 0;
    }

    /** @param  Builder<Product>  $query */
    public function scopeBelowAlertLevel(Builder $query): void
    {
        $query->where('products.stock', '>', 0)->where(fn (Builder $q) => $q
            ->whereColumn('products.stock', '<=', 'products.low_stock_threshold')
            ->orWhereHas('variants', fn (Builder $v) => $v->where('is_active', true)
                ->whereColumn('product_variants.stock', '<=', 'product_variants.low_stock_threshold')));
    }

    /**
     * Variations at or below their own alert level (needs "variants" loaded).
     *
     * @return Collection<int, ProductVariant>
     */
    public function lowVariations(): Collection
    {
        return $this->sellsWithoutStock() || ! $this->isVariable() ? new Collection
            : $this->variants->filter(fn (ProductVariant $v) => $v->is_active && $v->low_stock_threshold !== null && $v->stock <= $v->low_stock_threshold)->values();
    }

    public function isLowStock(): bool
    {
        $available = $this->availableStock();

        return $available !== null && $available > 0 && $available <= $this->low_stock_threshold;
    }

    /** Lowest and highest active variant price (for "৳500 – ৳2,400" display). */
    public function priceRange(): array
    {
        if (! $this->isVariable() || $this->variants->isEmpty()) {
            return [$this->price, $this->price];
        }
        $prices = $this->variants->where('is_active', true)->pluck('price');

        return $prices->isEmpty() ? [$this->price, $this->price] : [(int) $prices->min(), (int) $prices->max()];
    }

    /** The product's address: its short link when it has one (D-060), else /products/{slug}. */
    public function url(): string
    {
        // Lists that load only a few columns (id, name, slug) get the /products/ link, which also works.
        $short = $this->attributes['custom_path'] ?? null;

        return filled($short) ? url('/'.$short) : route('products.show', $this->slug);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
