<?php

namespace App\Livewire\Admin\Marketing;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Promotions\Models\CouponRedemption;
use App\Domain\Support\Money;
use App\Support\Export\CsvDownload;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Coupon codes. Whether a code works (dates, usage limit, one use per
 * customer, minimum order …) is decided only by the PricingEngine at checkout;
 * this page stores the rules and shows results from real redemptions.
 */
#[Layout('layouts::admin')]
#[Title('Coupons')]
class Coupons extends Component
{
    use WithPagination;

    #[Locked]
    public ?int $couponId = null;

    public string $code = '';

    public string $description = '';

    public string $type = 'percent';

    public string $value = '';

    public string $minSubtotal = '';

    public string $maxDiscount = '';

    public string $startsAt = '';

    public string $endsAt = '';

    public string $usageLimit = '';

    /** One use per mobile number (per_phone_limit = 1). */
    public bool $onePerCustomer = true;

    /** Uses per mobile number when "one use" is off (empty = no limit). */
    public string $perPhoneLimit = '';

    /** @var list<int|string> */
    public array $productIds = [];

    /** @var list<int|string> */
    public array $categoryIds = [];

    public ?int $landingPageId = null;

    public bool $isActive = true;

    /** The new/edit coupon popup is open. Only the view; every action checks the permission itself. */
    public bool $formOpen = false;

    public function mount(): void
    {
        $this->authorize(P::ManageCoupons->value);
    }

    public function create(): void
    {
        $this->authorize(P::ManageCoupons->value);
        $this->resetForm();
        $this->formOpen = true;
    }

    public function edit(int $id): void
    {
        $this->authorize(P::ManageCoupons->value);
        $c = Coupon::query()->findOrFail($id);
        $this->resetForm();
        $this->couponId = $c->id;
        $this->formOpen = true;
        $this->code = $c->code;
        $this->description = (string) $c->description;
        $this->type = $c->type;
        $this->value = match ($c->type) {
            'percent' => rtrim(rtrim(number_format($c->value / 100, 2, '.', ''), '0'), '.'),
            'fixed' => Money::toInput($c->value),
            default => '',
        };
        $this->minSubtotal = $c->min_subtotal ? Money::toInput($c->min_subtotal) : '';
        $this->maxDiscount = $c->max_discount ? Money::toInput($c->max_discount) : '';
        $this->startsAt = $c->starts_at?->format('Y-m-d\TH:i') ?? '';
        $this->endsAt = $c->ends_at?->format('Y-m-d\TH:i') ?? '';
        $this->usageLimit = (string) ($c->usage_limit ?? '');
        $this->onePerCustomer = $c->per_phone_limit === 1;
        $this->perPhoneLimit = $c->per_phone_limit !== null && $c->per_phone_limit !== 1 ? (string) $c->per_phone_limit : '';
        $this->productIds = (array) $c->product_ids;
        $this->categoryIds = (array) $c->category_ids;
        $this->landingPageId = $c->landing_page_id;
        $this->isActive = $c->is_active;
    }

    public function cancel(): void
    {
        $this->resetForm();
        $this->formOpen = false;
    }

    public function save(AuditLogger $audit): void
    {
        $this->authorize(P::ManageCoupons->value);
        $this->code = Coupon::normalizeCode($this->code);
        $money = ['nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/'];

        $this->validate([
            'code' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('coupons', 'code')->ignore($this->couponId)],
            'description' => ['nullable', 'string', 'max:255'],
            'type' => ['required', Rule::in(Coupon::TYPES)],
            'value' => [$this->type === 'free_delivery' ? 'nullable' : 'required', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'minSubtotal' => $money,
            'maxDiscount' => $money,
            'startsAt' => ['nullable', 'date'],
            'endsAt' => ['nullable', 'date', 'after:startsAt'],
            'usageLimit' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'onePerCustomer' => ['boolean'],
            'perPhoneLimit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'productIds.*' => ['integer', Rule::exists('products', 'id')],
            'categoryIds.*' => ['integer', Rule::exists('categories', 'id')],
            'landingPageId' => ['nullable', 'integer', Rule::exists('landing_pages', 'id')],
            'isActive' => ['boolean'],
        ], ['code.regex' => 'Use capital letters, numbers, dashes or underscores only.']);

        if ($this->type === 'percent' && ((float) $this->value <= 0 || (float) $this->value > 100)) {
            $this->addError('value', 'A percentage must be more than 0 and at most 100.');

            return;
        }

        $coupon = $this->couponId ? Coupon::query()->findOrFail($this->couponId) : new Coupon;
        $coupon->fill([
            'code' => $this->code,
            'description' => trim($this->description) ?: null,
            'type' => $this->type,
            'value' => match ($this->type) {
                'percent' => (int) round((float) $this->value * 100),
                'fixed' => Money::toPoisha($this->value),
                default => 0,
            },
            'min_subtotal' => $this->minSubtotal !== '' ? Money::toPoisha($this->minSubtotal) : 0,
            'max_discount' => $this->type === 'percent' && $this->maxDiscount !== '' ? Money::toPoisha($this->maxDiscount) : null,
            'starts_at' => $this->startsAt ?: null,
            'ends_at' => $this->endsAt ?: null,
            'usage_limit' => $this->usageLimit !== '' ? (int) $this->usageLimit : null,
            'per_phone_limit' => $this->onePerCustomer ? 1 : ($this->perPhoneLimit !== '' ? (int) $this->perPhoneLimit : null),
            'product_ids' => array_map('intval', $this->productIds) ?: null,
            'category_ids' => array_map('intval', $this->categoryIds) ?: null,
            'landing_page_id' => $this->landingPageId ?: null,
            'is_active' => $this->isActive,
        ])->save();

        $audit->log($this->couponId ? 'coupon.updated' : 'coupon.created', $coupon, [], $coupon->only(['code', 'type', 'value', 'usage_limit', 'per_phone_limit', 'is_active']));
        $this->resetForm();
        $this->formOpen = false;
        $this->dispatch('hs-toast', message: 'Coupon saved.');
    }

    public function toggle(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::ManageCoupons->value);
        $c = Coupon::query()->findOrFail($id);
        $c->update(['is_active' => ! $c->is_active]);
        $audit->log('coupon.toggled', $c, [], ['is_active' => $c->is_active]);
    }

    /** All coupons with their real results as CSV. */
    public function export(AuditLogger $audit): StreamedResponse
    {
        $this->authorize(P::ManageCoupons->value);
        $this->authorize(P::ExportMarketing->value);
        $audit->log('coupon.exported', null, [], ['rows' => Coupon::query()->count()]);

        $given = CouponRedemption::query()->selectRaw('coupon_id, sum(discount_amount) as total')->groupBy('coupon_id')->pluck('total', 'coupon_id');

        return CsvDownload::make('coupons', ['Code', 'Note', 'Discount', 'Minimum order ('.Money::currency().')', 'Used', 'Usage limit', 'Uses per customer', 'Starts', 'Ends', 'Status', 'Discount given ('.Money::currency().')'],
            Coupon::query()->orderBy('id'),
            fn (Coupon $c) => [$c->code, $c->description, $c->describe(), CsvDownload::taka($c->min_subtotal), $c->used_count, $c->usage_limit ?? 'No limit',
                $c->per_phone_limit ?? 'No limit', $c->starts_at?->format('Y-m-d H:i'), $c->ends_at?->format('Y-m-d H:i'), str_replace('_', ' ', $c->state()),
                CsvDownload::taka((int) ($given[$c->id] ?? 0))]);
    }

    private function resetForm(): void
    {
        $this->reset(['couponId', 'code', 'description', 'type', 'value', 'minSubtotal', 'maxDiscount', 'startsAt', 'endsAt', 'usageLimit', 'onePerCustomer', 'perPhoneLimit', 'productIds', 'categoryIds', 'landingPageId', 'isActive']);
        $this->resetValidation();
    }

    /** @return array{active: int, used_month: int, given_month: int} */
    public static function stats(): array
    {
        $month = CouponRedemption::query()->where('created_at', '>=', now()->startOfMonth());

        return [
            'active' => Coupon::query()->usableNow()->count(),
            'used_month' => (clone $month)->count(),
            'given_month' => (int) (clone $month)->sum('discount_amount'),
        ];
    }

    public function render(): View
    {
        $coupons = Coupon::query()->latest('id')->paginate(10);

        return view('livewire.admin.marketing.coupons', [
            'coupons' => $coupons,
            'stats' => self::stats(),
            'products' => Product::query()->orderBy('name')->get(['id', 'name']),
            'categories' => Category::query()->ordered()->get(['id', 'name']),
            'pages' => LandingPage::query()->orderBy('title')->get(['id', 'title']),
        ]);
    }
}
