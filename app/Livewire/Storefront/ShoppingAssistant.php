<?php

namespace App\Livewire\Storefront;

use App\Domain\Catalog\Models\Product;
use App\Domain\Recommendations\ShoppingAssistant as Assistant;
use App\Domain\Support\Phone;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** "Not sure what to buy? Ask us" box. Hidden unless an AI provider is set up. */
class ShoppingAssistant extends Component
{
    public string $question = '';

    #[Locked]
    public string $message = '';

    /** @var list<int> */
    #[Locked]
    public array $productIds = [];

    /** @var array<int, string> */
    #[Locked]
    public array $reasons = [];

    #[Locked]
    public bool $asked = false;

    public function ask(Assistant $assistant): void
    {
        if (! $assistant->enabled()) {
            return;
        }
        $this->validate(['question' => ['required', 'string', 'min:3', 'max:'.Assistant::MAX_QUESTION]], attributes: ['question' => __('question')]);

        $key = 'assistant:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 8)) {
            $this->addError('question', __('Please wait a few minutes before asking again.'));

            return;
        }
        // Owner's limit per customer (internet connection) per day; 0 = no daily limit.
        $daily = (int) settings('ai.daily_limit_per_customer', 20);
        $dayKey = 'assistant-day:'.request()->ip();
        if ($daily > 0 && RateLimiter::tooManyAttempts($dayKey, $daily)) {
            $this->addError('question', __('You have asked a lot today. Please try again tomorrow, or contact us.'));

            return;
        }
        RateLimiter::hit($key, 600);
        if ($daily > 0) {
            RateLimiter::hit($dayKey, 86400);
        }

        $result = $assistant->ask($this->question);
        $this->message = $result['message'];
        $this->productIds = $result['products']->pluck('id')->all();
        $this->reasons = $result['reasons'];
        $this->asked = true;
    }

    public function render(Assistant $assistant): View
    {
        $products = $this->productIds === [] ? collect() : Product::query()->visible()->forCards()
            ->whereIn('id', $this->productIds)->get()->sortBy(fn ($p) => array_search($p->id, $this->productIds, true))->values();

        // "Order on WhatsApp" after an answer (Settings → AI assistant → Hand over to WhatsApp).
        $wa = settings('ai.whatsapp_handover', true) ? Phone::normalize((string) settings('business.whatsapp')) : null;

        return view('livewire.storefront.shopping-assistant', [
            'enabled' => $assistant->enabled(),
            'products' => $products,
            'whatsappUrl' => $wa ? 'https://wa.me/'.Phone::toE164Digits($wa).'?text='.rawurlencode(__('Hi! I need help choosing: :question', ['question' => $this->question])) : null,
        ]);
    }
}
