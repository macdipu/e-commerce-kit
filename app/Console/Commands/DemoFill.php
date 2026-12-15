<?php

namespace App\Console\Commands;

use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Reviews\Models\Review;
use App\Domain\Reviews\ReviewService;
use App\Domain\Settings\AppMode;
use App\Domain\Shipping\Models\District;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Throwable;

/**
 * Fills a DEMO store with many products, orders and reviews so it looks busy and
 * performance/load tests measure realistic data. Refused in production.
 * Generated products reuse the demo photos (no new files).
 * Uses a fixed random seed, so every demo shop gets the same products, prices and links.
 */
#[Signature('hellosquare:demo-fill
    {--products=300 : Extra products to create}
    {--orders=1000 : Orders to place (through the real checkout logic)}
    {--reviews=600 : Approved sample reviews}
    {--seed=2026 : Random seed (same seed = same demo data everywhere)}')]
#[Description('Demo mode only: add many sample products, orders and reviews for testing and load tests.')]
class DemoFill extends Command
{
    private Randomizer $rng;

    private const PACKS = ['250 g', '500 g', '1 kg', '2 kg', '5 kg', 'Gift Box', 'Value Pack', 'Combo Pack', 'Trial Pack', 'Jar'];

    private const STYLES = ['', 'Premium', 'Organic', 'Classic', 'Gold', 'Select', 'Farm Fresh', 'Signature'];

    private const FIRST = ['Ayesha', 'Tanvir', 'Nusrat', 'Rafiq', 'Sumaiya', 'Mahmud', 'Farhana', 'Imran', 'Shirin', 'Kamal', 'Rumana', 'Sabbir', 'Tania', 'Arif', 'Lima', 'Jahid', 'Mitu', 'Rakib', 'Sadia', 'Habib'];

    private const LAST = ['Rahman', 'Hasan', 'Jahan', 'Islam', 'Akter', 'Hossain', 'Ahmed', 'Chowdhury', 'Khatun', 'Uddin', 'Begum', 'Sarkar'];

    private const REVIEWS = [
        'খুবই ভালো মানের পণ্য, আবার অর্ডার করব।', 'Fresh and well packed. Delivery was quick.', 'দাম অনুযায়ী মান চমৎকার।',
        'Exactly as described, my family loved it.', 'প্যাকেজিং সুন্দর ছিল, সময়মতো পেয়েছি।', 'Good taste and aroma, will buy again.',
        'ডেলিভারি একটু দেরি হলেও পণ্য খুব ভালো।', 'Great value for money, recommended.', 'স্বাদ একদম খাঁটি, ধন্যবাদ।',
    ];

    public function handle(PlaceOrder $placeOrder, OrderStatusService $status, ReviewService $reviews): int
    {
        if (! AppMode::isDemo()) {
            $this->components->error('Refused: this adds sample data and only runs with APP_MODE=demo.');

            return self::FAILURE;
        }

        $this->rng = new Randomizer(new Mt19937((int) $this->option('seed')));
        $templates = Product::query()->visible()->where('type', 'simple')->where('sku', 'not like', 'GEN-%')->where('name', 'not like', '%Family Pack%')
            ->has('images')->with(['images', 'categories'])->orderBy('id')->get();
        if ($templates->isEmpty()) {
            $this->components->error('Load the demo first: php artisan db:seed --class="Database\Seeders\DemoSeeder"');

            return self::FAILURE;
        }

        $this->createProducts($templates, (int) $this->option('products'));
        $this->placeOrders($placeOrder, $status, (int) $this->option('orders'));
        $this->addReviews($reviews, (int) $this->option('reviews'));

        cache()->flush();
        $this->components->info('Done. Products: '.Product::query()->count().', orders: '.Order::query()->count().', reviews: '.Review::query()->count());

        return self::SUCCESS;
    }

    /** @param  Collection<int, Product>  $templates */
    private function createProducts($templates, int $count): void
    {
        $bar = $this->output->createProgressBar($count);
        $bar->setFormat(' Products %current%/%max% [%bar%]');
        for ($i = 0; $i < $count; $i++) {
            /** @var Product $t */
            $t = $templates[$i % $templates->count()];
            $round = intdiv($i, $templates->count());
            $pack = self::PACKS[$round % count(self::PACKS)];
            $style = self::STYLES[intdiv($round, count(self::PACKS)) % count(self::STYLES)];
            $factor = $this->rng->getInt(60, 260) / 100;
            $price = (int) (round($t->price * $factor / 1000) * 1000) ?: 10000;

            $p = $t->replicate(['slug', 'sku', 'sold_count', 'rating_avg', 'review_count']);
            $p->name = trim($style.' '.$t->name.' '.$pack);
            $p->slug = Str::slug($p->name).'-'.$this->code(4);
            $p->sku = 'GEN-'.strtoupper($this->code(8));
            $p->price = $price;
            $p->compare_at_price = $this->rng->getInt(0, 2) === 0 ? $price + $this->rng->getInt(2, 20) * 1000 : null;
            $p->unit_label = $pack;
            $p->is_featured = false;
            $p->published_at = now()->subDays($this->rng->getInt(1, 120));
            $p->save();
            $p->forceFill(['stock' => $this->rng->getInt(200, 2000), 'sold_count' => $this->rng->getInt(0, 900)])->save();
            $p->categories()->sync($t->categories->pluck('id'));
            if ($img = $t->images->first()) {
                $copy = $img->replicate();
                $copy->product_id = $p->id;
                $copy->alt = $p->name;
                $copy->save();
            }
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();
    }

    private function placeOrders(PlaceOrder $placeOrder, OrderStatusService $status, int $count): void
    {
        $districts = District::query()->with(['thanas' => fn ($q) => $q->orderBy('id')])->orderBy('id')->get();
        $flows = [
            [OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped, OrderStatus::Delivered],
            [OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped, OrderStatus::Delivered],
            [OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped, OrderStatus::Delivered],
            [OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped],
            [OrderStatus::Confirmed],
            [],
            [OrderStatus::Cancelled],
            [OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped, OrderStatus::Returned],
        ];
        $ids = Product::query()->visible()->where('type', 'simple')->where('stock', '>', 20)->pluck('id')->all();
        if ($ids === [] || $districts->isEmpty()) {
            return;
        }

        $failed = 0;
        $bar = $this->output->createProgressBar($count);
        $bar->setFormat(' Orders %current%/%max% [%bar%]');
        for ($i = 0; $i < $count; $i++) {
            $district = $districts[$this->rng->getInt(0, $districts->count() - 1)];
            $items = collect($this->rng->shuffleArray($ids))->take($this->rng->getInt(1, 3))
                ->map(fn ($id) => ['product_id' => $id, 'variant_id' => null, 'quantity' => $this->rng->getInt(1, 3)])->values()->all();
            try {
                $order = $placeOrder->handle(new OrderRequest(
                    checkoutToken: (string) Str::uuid(),
                    items: $items,
                    name: self::FIRST[$this->pick(self::FIRST)].' '.self::LAST[$this->pick(self::LAST)],
                    phone: '01'.$this->rng->getInt(3, 9).str_pad((string) $this->rng->getInt(0, 99999999), 8, '0', STR_PAD_LEFT),
                    address: 'House '.$this->rng->getInt(1, 99).', Road '.$this->rng->getInt(1, 30).', '.$district->name,
                    districtId: $district->id,
                    thanaId: $district->thanas->isNotEmpty() ? $district->thanas[$this->rng->getInt(0, $district->thanas->count() - 1)]->id : null,
                ));
                $order->forceFill(['placed_at' => now()->subDays($this->rng->getInt(0, 90))->subMinutes($this->rng->getInt(0, 1440))])->save();
                foreach ($flows[$this->pick($flows)] as $next) {
                    $status->transition($order, $next, null, 'Demo data');
                }
            } catch (Throwable) {
                $failed++;
            }
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();
        if ($failed > 0) {
            $this->components->warn("$failed orders were refused by the shop rules (stock, fraud checks): that is expected.");
        }
    }

    private function addReviews(ReviewService $reviews, int $count): void
    {
        $ids = Product::query()->visible()->orderBy('id')->pluck('id')->all();
        $ids = array_slice($this->rng->shuffleArray($ids), 0, max(1, intdiv($count, 3)));
        if ($ids === []) {
            return;
        }
        for ($i = 0; $i < $count; $i++) {
            $review = new Review;
            $review->forceFill([
                'product_id' => $ids[$this->pick($ids)],
                'name' => self::FIRST[$this->pick(self::FIRST)].' '.self::LAST[$this->pick(self::LAST)],
                'rating' => $this->rng->getInt(1, 10) > 2 ? 5 : $this->rng->getInt(3, 4),
                'body' => self::REVIEWS[$this->pick(self::REVIEWS)],
                'status' => Review::APPROVED,
                'is_verified' => $this->rng->getInt(0, 1) === 1,
                'is_demo' => true,
                'created_at' => now()->subDays($this->rng->getInt(0, 90)),
            ])->save();
        }
        Product::query()->whereIn('id', $ids)->get()->each(fn (Product $p) => $reviews->refreshRating($p));
    }

    /** @param array<array-key, mixed> $items */
    private function pick(array $items): int|string
    {
        return $this->rng->pickArrayKeys($items, 1)[0];
    }

    private function code(int $length): string
    {
        return $this->rng->getBytesFromString('abcdefghijklmnopqrstuvwxyz0123456789', $length);
    }
}
