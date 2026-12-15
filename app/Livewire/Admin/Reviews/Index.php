<?php

namespace App\Livewire\Admin\Reviews;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Models\Product;
use App\Domain\Media\UploadRules;
use App\Domain\Reviews\Enums\FeedbackSource;
use App\Domain\Reviews\Models\Review;
use App\Domain\Reviews\ReviewService;
use App\Domain\Support\Phone;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('layouts::admin')]
#[Title('Reviews')]
class Index extends Component
{
    use WithFileUploads;
    use WithPagination;

    #[Url]
    public string $status = 'pending';

    #[Url]
    public string $search = '';

    public ?int $replyingTo = null;

    public string $reply = '';

    /** "Add review" popup: a real review the customer gave on Facebook, WhatsApp, by phone... */
    public bool $formOpen = false;

    public ?int $productId = null;

    public string $name = '';

    public int $rating = 5;

    public string $body = '';

    public string $source = 'facebook';

    public string $sourceLink = '';

    public string $phone = '';

    public string $givenOn = '';

    /** @var UploadedFile|null */
    public $screenshot = null;

    /** @var UploadedFile|null */
    public $avatar = null;

    /** @var list<UploadedFile> */
    public array $photos = [];

    public bool $reviewsEnabled = true;

    public bool $requirePurchase = false;

    public bool $autoApproveVerified = false;

    public function mount(): void
    {
        $this->authorize(P::ManageReviews->value);
        $this->reviewsEnabled = (bool) settings('reviews.enabled', true);
        $this->requirePurchase = (bool) settings('reviews.require_purchase', false);
        $this->autoApproveVerified = (bool) settings('reviews.auto_approve_verified', false);
    }

    public function updating(string $name): void
    {
        if (in_array($name, ['status', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function saveSettings(AuditLogger $audit): void
    {
        $this->authorize(P::ManageReviews->value);
        settings()->set('reviews.enabled', $this->reviewsEnabled);
        settings()->set('reviews.require_purchase', $this->requirePurchase);
        settings()->set('reviews.auto_approve_verified', $this->autoApproveVerified);
        $audit->log('settings.reviews_updated', null, [], ['enabled' => $this->reviewsEnabled, 'require_purchase' => $this->requirePurchase, 'auto_approve_verified' => $this->autoApproveVerified]);
        $this->dispatch('hs-toast', message: 'Review settings saved.');
    }

    public function openAdd(): void
    {
        $this->authorize(P::ManageReviews->value);
        $this->resetAddForm();
        $this->givenOn = now()->toDateString();
        $this->formOpen = true;
    }

    public function cancelAdd(): void
    {
        $this->resetAddForm();
    }

    /** Save a review the customer gave outside the website. It is published at once, with where it came from. */
    public function addReview(ReviewService $reviews, AuditLogger $audit): void
    {
        $this->authorize(P::ManageReviews->value);
        $this->validate([
            'productId' => ['required', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:80'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'body' => ['required', 'string', 'min:2', 'max:2000'],
            'source' => ['required', Rule::enum(FeedbackSource::class)],
            'sourceLink' => ['nullable', 'url:http,https', 'max:500'],
            'phone' => ['nullable', 'string', 'max:20', fn ($attr, $value, $fail) => filled($value) && ! Phone::normalize((string) $value) ? $fail('Enter a valid Bangladeshi mobile number, or leave it empty.') : null],
            'givenOn' => ['nullable', 'date', 'after:2000-01-01', 'before_or_equal:today'],
            'screenshot' => UploadRules::photo(),
            'avatar' => UploadRules::photo(),
            'photos' => UploadRules::photos(3)[0],
            'photos.*' => UploadRules::photos(3)[1],
        ], array_merge(UploadRules::messages('screenshot'), UploadRules::messages('avatar'), UploadRules::messages('photos.*'), [
            'productId.required' => 'Choose the product the customer reviewed.',
            'givenOn.before_or_equal' => 'The date cannot be in the future.',
        ]), ['productId' => 'product', 'name' => 'customer name', 'body' => 'review text', 'sourceLink' => 'link', 'givenOn' => 'date']);

        $review = $reviews->addFromOutside(Product::query()->findOrFail($this->productId), [
            'name' => $this->name,
            'rating' => $this->rating,
            'body' => $this->body,
            'source' => FeedbackSource::from($this->source),
            'source_link' => $this->sourceLink ?: null,
            'phone' => $this->phone ?: null,
            'given_on' => $this->givenOn !== '' ? Carbon::parse($this->givenOn) : null,
        ], Auth::user(), $this->photos, $this->screenshot, $this->avatar);

        $audit->log('review.added', $review, [], ['source' => $review->source?->value, 'rating' => $review->rating, 'name' => $review->name]);
        $this->resetAddForm();
        $this->status = Review::APPROVED;
        $this->resetPage();
        $this->dispatch('hs-toast', message: $review->is_verified ? 'Review added with a Verified purchase badge.' : 'Review added. It shows on the product page.');
    }

    private function resetAddForm(): void
    {
        $this->reset('formOpen', 'productId', 'name', 'rating', 'body', 'source', 'sourceLink', 'phone', 'givenOn', 'screenshot', 'avatar', 'photos');
        $this->resetValidation();
    }

    public function approve(int $id, ReviewService $reviews, AuditLogger $audit): void
    {
        $this->authorize(P::ManageReviews->value);
        $review = Review::query()->findOrFail($id);
        $reviews->approve($review, Auth::user());
        $audit->log('review.approved', $review);
        $this->dispatch('hs-toast', message: 'Review approved. It now shows on the product page.');
    }

    public function reject(int $id, ReviewService $reviews, AuditLogger $audit): void
    {
        $this->authorize(P::ManageReviews->value);
        $review = Review::query()->findOrFail($id);
        $reviews->reject($review, Auth::user());
        $audit->log('review.rejected', $review);
        $this->dispatch('hs-toast', message: 'Review rejected.');
    }

    public function delete(int $id, ReviewService $reviews, AuditLogger $audit): void
    {
        $this->authorize(P::ManageReviews->value);
        $review = Review::query()->findOrFail($id);
        $audit->log('review.deleted', $review, ['product_id' => $review->product_id, 'rating' => $review->rating, 'name' => $review->name]);
        $reviews->delete($review);
    }

    public function startReply(int $id): void
    {
        $this->authorize(P::ManageReviews->value);
        $this->replyingTo = $id;
        $this->reply = (string) Review::query()->whereKey($id)->value('reply');
    }

    public function saveReply(ReviewService $reviews, AuditLogger $audit): void
    {
        $this->authorize(P::ManageReviews->value);
        $this->validate(['reply' => ['nullable', 'string', 'max:1000']]);
        $review = Review::query()->findOrFail($this->replyingTo);
        $reviews->reply($review, $this->reply, Auth::user());
        $audit->log(filled($review->reply) ? 'review.replied' : 'review.reply_removed', $review);
        $this->reset('replyingTo', 'reply');
        $this->dispatch('hs-toast', message: 'Reply saved.');
    }

    public function render(): View
    {
        $reviews = Review::query()
            ->with(['product:id,name,slug', 'order:id,order_number', 'adder:id,name', 'customer:id,avatar_path'])
            ->when(in_array($this->status, [Review::PENDING, Review::APPROVED, Review::REJECTED], true), fn ($q) => $q->where('status', $this->status))
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$this->search.'%')
                ->orWhere('body', 'like', '%'.$this->search.'%')
                ->orWhereHas('product', fn ($p) => $p->where('name', 'like', '%'.$this->search.'%'))))
            ->latest('id')
            ->paginate(10);

        return view('livewire.admin.reviews.index', [
            'reviews' => $reviews,
            'pendingCount' => Review::query()->where('status', Review::PENDING)->count(),
            'counts' => Review::query()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all(),
            'canOpenOrders' => Auth::user()->can(P::ManageOrders->value),
            'canSeePhone' => Auth::user()->can(P::ViewCustomerPhone->value),
            'products' => $this->formOpen ? Product::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'sources' => FeedbackSource::options(),
        ]);
    }
}
