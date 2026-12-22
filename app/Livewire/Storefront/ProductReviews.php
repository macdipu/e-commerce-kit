<?php

namespace App\Livewire\Storefront;

use App\Domain\Catalog\Models\Product;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Media\UploadRules;
use App\Domain\Reviews\Models\Review;
use App\Domain\Reviews\ReviewException;
use App\Domain\Reviews\ReviewService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class ProductReviews extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $productId;

    public int $shown = 5;

    public bool $showForm = false;

    public bool $submitted = false;

    /** Shown with the review; filled from the shopper's account. */
    public string $name = '';

    public int $rating = 5;

    public string $body = '';

    /** @var array<int, mixed> */
    public array $photos = [];

    public function mount(int $productId, CustomerAccounts $accounts): void
    {
        $this->productId = $productId;
        $this->name = (string) $accounts->current()?->name;
    }

    public function more(): void
    {
        $this->shown = min($this->shown + 10, 100);
    }

    /** Only signed-in shoppers review, like questions: the phone comes from their account. */
    public function submit(ReviewService $reviews, CustomerAccounts $accounts): void
    {
        $customer = $accounts->current();
        if (! $customer) {
            $this->addError('body', __('Please sign in to write a review.'));

            return;
        }

        if (! $customer->phone) { // signed in with Google, number not added yet
            $this->addError('body', __('Please add your mobile number in My account first, then write your review.'));

            return;
        }

        $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'body' => ['required', 'string', 'min:10', 'max:2000'],
            'photos' => UploadRules::photos(3)[0],
            'photos.*' => UploadRules::photos(3)[1],
        ], attributes: ['body' => __('review')]);

        $product = Product::query()->visible()->findOrFail($this->productId);

        try {
            $reviews->submit($product, $this->name, $customer->phone, $this->rating, $this->body, $this->photos, request()->ip());
        } catch (ReviewException $e) {
            $this->addError('body', $e->getMessage());

            return;
        }

        $this->reset('body', 'photos', 'showForm');
        $this->rating = 5;
        $this->submitted = true;
    }

    public function render(CustomerAccounts $accounts): View
    {
        $product = Product::query()->findOrFail($this->productId, ['id', 'slug', 'rating_avg', 'review_count']);
        $query = Review::query()->published()->where('product_id', $this->productId);

        return view('livewire.storefront.product-reviews', [
            'product' => $product,
            'reviews' => (clone $query)->with('customer:id,avatar_path')->latest('id')->limit($this->shown)->get(),
            'total' => $query->count(),
            // rating => number of published reviews, 5 down to 1
            'breakdown' => collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($r) => [$r => 0])
                ->replace((clone $query)->reorder()->selectRaw('rating, COUNT(*) as c')->groupBy('rating')->pluck('c', 'rating')->all()),
            'enabled' => (bool) settings('reviews.enabled', true),
            'signedIn' => $accounts->current() !== null,
            'signInUrl' => route('account', ['back' => parse_url(route('products.show', $product->slug), PHP_URL_PATH).'#reviews']),
        ]);
    }
}
