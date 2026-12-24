<?php

namespace App\Livewire\Admin\CourierCash;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Shipping\Cash\CourierCash;
use App\Domain\Shipping\CourierManager;
use App\Domain\Shipping\Models\CourierPayout;
use App\Domain\Shipping\Models\Shipment;
use App\Domain\Support\Money;
use App\Support\Export\CsvDownload;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Cash on delivery the couriers still owe the shop, and the payouts they made. */
#[Layout('layouts::admin')]
#[Title('Courier cash')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $courier = '';

    #[Url(except: false)]
    public bool $late = false;

    public string $countFrom = '';

    public function mount(): void
    {
        $this->authorize(P::ManageCourierPayouts->value);
        $this->countFrom = CourierCash::countFrom()?->toDateString() ?? '';
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['courier', 'late'], true)) {
            $this->resetPage('parcels');
        }
    }

    public function saveCountFrom(SettingsRepository $settings, AuditLogger $audit): void
    {
        $this->authorize(P::ManageCourierPayouts->value);
        $this->validate(['countFrom' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today']], [], ['countFrom' => 'date']);
        $old = (string) settings('couriers.cash_from', '');
        $settings->set('couriers.cash_from', $this->countFrom);
        $audit->log('courier_payout.start_changed', null, ['from' => $old], ['from' => $this->countFrom]);
        $this->resetPage('parcels');
        $this->dispatch('hs-toast', message: 'Saved.');
    }

    /** The list to send to the courier: which parcels are not paid yet. */
    public function export(AuditLogger $audit, CourierManager $couriers): StreamedResponse
    {
        $this->authorize(P::ManageCourierPayouts->value);
        $audit->log('courier_payout.exported', null, [], ['courier' => $this->courier ?: 'all']);
        $names = self::names($couriers);

        $cur = Money::currency();

        return CsvDownload::make('courier-cash-owed', ['Courier', 'Parcel', 'Order', 'Delivered', "Cash ($cur)", "Not paid yet ($cur)"],
            $this->parcels()->with('order:id,order_number')->orderByRaw(CourierCash::DATE_SQL)->get(),
            fn (Shipment $s) => [$names[$s->courier] ?? $s->courier, $s->consignment_id, $s->order?->order_number, $s->delivered_at?->format('Y-m-d'),
                CsvDownload::taka($s->cod_amount), CsvDownload::taka((int) $s->getAttribute('owed'))]);
    }

    /** @return Builder<Shipment> */
    private function parcels(): Builder
    {
        return CourierCash::owed()
            ->when($this->courier !== '', fn (Builder $q) => $q->where('shipments.courier', $this->courier))
            ->when($this->late, fn (Builder $q) => $q->whereRaw(CourierCash::DATE_SQL.' < ?', [now()->subDays(CourierCash::LATE_DAYS)]));
    }

    /** @return array<string, string> */
    public static function names(CourierManager $couriers): array
    {
        return array_map(fn ($driver) => $driver->label(), $couriers->drivers());
    }

    public function render(CourierManager $couriers): View
    {
        $late = now()->subDays(CourierCash::LATE_DAYS);
        $summary = Shipment::query()->toBase()->fromSub(CourierCash::owed()->selectRaw(CourierCash::DATE_SQL.' AS cash_date'), 's')
            ->groupBy('courier')->orderByDesc('owed')
            ->selectRaw('courier, COUNT(*) AS parcels, SUM(owed) AS owed, SUM(CASE WHEN cash_date < ? THEN owed ELSE 0 END) AS late, MIN(cash_date) AS oldest', [$late])->get();

        return view('livewire.admin.courier-cash.index', [
            'names' => self::names($couriers),
            'summary' => $summary,
            'onTheWay' => (int) Shipment::query()->where('is_active', true)->whereNotIn('status', ['delivered', 'partial_delivered', 'returned', 'cancelled'])->sum('cod_amount'),
            'parcels' => $this->parcels()->with('order:id,order_number')->orderByRaw(CourierCash::DATE_SQL)->orderBy('shipments.id')->paginate(25, pageName: 'parcels'),
            'payouts' => CourierPayout::query()->withCount('lines')->withSum('lines', 'collected')->withSum('lines', 'fee')
                ->orderByRaw("status = 'draft' DESC")->orderByDesc('paid_on')->orderByDesc('id')->paginate(10, pageName: 'payouts'),
        ]);
    }
}
