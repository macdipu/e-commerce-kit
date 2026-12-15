<?php

namespace App\Livewire\Storefront;

use App\Domain\Catalog\Models\Product;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Questions\Models\ProductQuestion;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Questions" tab on the product page: answered questions for everyone; signed-in shoppers can ask
 * and see their own questions while they wait for the shop's reply.
 */
class ProductQuestions extends Component
{
    #[Locked]
    public int $productId;

    public string $question = '';

    public bool $asked = false;

    public int $shown = 5;

    public function mount(int $productId): void
    {
        $this->productId = $productId;
    }

    public function more(): void
    {
        $this->shown = min($this->shown + 10, 100);
    }

    public function ask(CustomerAccounts $accounts): void
    {
        $customer = $accounts->current();
        if (! $customer) {
            $this->addError('question', __('Please sign in to ask a question.'));

            return;
        }
        $this->validate(['question' => ['required', 'string', 'min:5', 'max:500']], attributes: ['question' => __('question')]);
        $key = 'product-question:'.$customer->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('question', __('You have asked many questions. Please wait a while before asking again.'));

            return;
        }
        RateLimiter::hit($key, 3600);

        $product = Product::query()->visible()->findOrFail($this->productId);
        ProductQuestion::query()->create(['product_id' => $product->id, 'customer_id' => $customer->id, 'question' => trim($this->question)]);
        $this->reset('question');
        $this->asked = true;
    }

    public function render(CustomerAccounts $accounts): View
    {
        $customer = $accounts->current();
        $published = ProductQuestion::query()->published()->where('product_id', $this->productId);
        $slug = (string) Product::query()->whereKey($this->productId)->value('slug');

        return view('livewire.storefront.product-questions', [
            'questions' => (clone $published)->with('customer:id,name')->latest('answered_at')->limit($this->shown)->get(),
            'total' => $published->count(),
            'mine' => $customer ? ProductQuestion::query()->where('product_id', $this->productId)->where('customer_id', $customer->id)
                ->whereNull('answered_at')->where('is_hidden', false)->latest('id')->limit(20)->get() : collect(),
            'signedIn' => $customer !== null,
            'signInUrl' => route('account', ['back' => parse_url(route('products.show', $slug), PHP_URL_PATH).'#questions']),
        ]);
    }
}
