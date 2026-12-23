<?php

namespace App\Livewire\Admin\Products;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Bookings\Models\BookingTime;
use App\Domain\Catalog\Models\Product;
use App\Domain\Digital\Models\ProductFile;
use App\Domain\ShopTypes\Modules;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** How one product is sold: goods, sent online, or booked for a time; and from what age. */
#[Layout('layouts::admin')]
class Kind extends Component
{
    public const DAYS = [6 => 'Sat', 0 => 'Sun', 1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri'];

    #[Locked]
    public int $productId;

    public string $kind = 'goods';

    public string $onlineText = '';

    public string $bookingAt = 'shop';

    public string $bookingDays = '30';

    public string $bookingNotice = '2';

    public string $minAge = '';

    /** @var list<int|string> */
    public array $days = [6, 0, 1, 2, 3, 4];

    public string $starts = '10:00';

    public string $ends = '18:00';

    public string $length = '60';

    public string $places = '1';

    public function mount(Product $product): void
    {
        $this->allow();
        $this->productId = $product->id;
        $this->kind = $product->kind;
        $this->onlineText = (string) $product->online_text;
        $this->bookingAt = $product->booking_at;
        $this->bookingDays = (string) $product->booking_days;
        $this->bookingNotice = (string) $product->booking_notice;
        $this->minAge = (string) $product->min_age;
    }

    protected function allow(): void
    {
        $this->authorize(P::ManageProducts->value);
        $this->authorize(P::EditProducts->value);
        abort_unless(Modules::on('digital') || Modules::on('bookings') || Modules::on('age'), 404);
    }

    private function product(): Product
    {
        return Product::query()->findOrFail($this->productId);
    }

    /** @return array<string, string> */
    private function kinds(Product $product): array
    {
        return ['goods' => 'Goods']
            + ($product->kind === 'online' || (Modules::on('digital') && ! $product->isBundle()) ? ['online' => 'Sent online'] : [])
            + ($product->kind === 'booking' || (Modules::on('bookings') && ! $product->isBundle()) ? ['booking' => 'Booked for a time'] : []);
    }

    public function save(AuditLogger $audit): void
    {
        $this->allow();
        $product = $this->product();
        $this->validate([
            'kind' => ['required', Rule::in(array_keys($this->kinds($product)))],
            'onlineText' => ['nullable', 'string', 'max:5000'],
            'bookingAt' => ['required', Rule::in(['shop', 'customer'])],
            'bookingDays' => ['required', 'integer', 'min:0', 'max:180'],
            'bookingNotice' => ['required', 'integer', 'min:0', 'max:720'],
            'minAge' => ['nullable', 'integer', 'min:1', 'max:99'],
        ], ['minAge.*' => 'Enter an age like 18, or leave it empty.', 'bookingDays.*' => 'Enter 0 to 180 days.', 'bookingNotice.*' => 'Enter 0 to 720 hours.']);
        $new = ['kind' => $this->kind, 'online_text' => trim($this->onlineText) ?: null, 'booking_at' => $this->bookingAt,
            'booking_days' => (int) $this->bookingDays, 'booking_notice' => (int) $this->bookingNotice, 'min_age' => (int) $this->minAge ?: null];
        $old = $product->only(array_keys($new));
        $product->forceFill($new)->save();
        $audit->log('product.kind_changed', $product, $old, $new);
        $this->dispatch('hs-toast', message: 'Saved.');
    }

    public function removeFile(int $id, AuditLogger $audit): void
    {
        $this->allow();
        $file = ProductFile::query()->where('product_id', $this->productId)->findOrFail($id);
        $file->delete();
        Storage::disk(ProductFile::DISK)->delete($file->path);
        $audit->log('product.file_removed', $this->product(), ['file' => $file->name]);
    }

    /** One time, or a row of them: "10:00 to 18:00, every 60 minutes". */
    public function addTimes(AuditLogger $audit): void
    {
        $this->allow();
        $this->validate([
            'days' => ['required', 'array', 'min:1', 'max:7'],
            'days.*' => ['integer', 'between:0,6', 'distinct'],
            'starts' => ['required', 'date_format:H:i'],
            'ends' => ['required', 'date_format:H:i', 'after:starts'],
            'length' => ['nullable', 'integer', 'min:5', 'max:1440'],
            'places' => ['required', 'integer', 'min:1', 'max:10000'],
        ], ['days.*' => 'Choose at least one day.', 'ends.after' => 'The end must be later than the start.', 'length.*' => 'Enter 5 minutes or more, or leave it empty for one time.', 'places.*' => 'Enter 1 or more.']);
        $until = CarbonImmutable::parse($this->ends);
        $from = CarbonImmutable::parse($this->starts);
        $rows = [];
        do {
            $to = (int) $this->length > 0 ? $from->addMinutes((int) $this->length) : $until;
            if ($to > $until || ! $to->isSameDay($from)) {
                break;
            }
            $rows[] = [$from->format('H:i'), $to->format('H:i')];
            $from = $to;
        } while ($from < $until);
        if ($rows === [] || BookingTime::query()->where('product_id', $this->productId)->count() + count($rows) > 200) {
            $this->addError('length', $rows === [] ? 'This is longer than the time from start to end.' : 'A service can have at most 200 times.');

            return;
        }
        foreach ($rows as [$starts, $ends]) {
            (new BookingTime)->forceFill(['product_id' => $this->productId, 'days' => array_map('intval', $this->days), 'starts' => $starts, 'ends' => $ends, 'places' => (int) $this->places])->save();
        }
        $audit->log('product.booking_times_added', $this->product(), [], ['times' => count($rows)]);
        $this->dispatch('hs-toast', message: count($rows).' '.(count($rows) === 1 ? 'time' : 'times').' added.');
    }

    public function removeTime(int $id): void
    {
        $this->allow();
        BookingTime::query()->where('product_id', $this->productId)->findOrFail($id)->delete();
    }

    public function removeAllTimes(): void
    {
        $this->allow();
        BookingTime::query()->where('product_id', $this->productId)->delete();
    }

    public function render(): View
    {
        $product = $this->product();

        return view('livewire.admin.products.kind', [
            'product' => $product,
            'kinds' => $this->kinds($product),
            'files' => $product->files()->orderBy('id')->get(),
            'times' => BookingTime::query()->where('product_id', $product->id)->orderBy('starts')->orderBy('id')->get(),
        ])->title('How it is sold: '.$product->name);
    }
}
