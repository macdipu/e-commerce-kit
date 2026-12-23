<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Shipping\Models\DeliveryZone;
use App\Domain\Shipping\Models\District;
use App\Domain\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::admin')]
#[Title('Delivery & checkout')]
class Delivery extends Component
{
    /** @var array<int, array<string, mixed>> */
    public array $zones = [];

    /** district id => zone id */
    public array $districtZones = [];

    public bool $requireDistrict = true;

    public bool $requireThana = false;

    public bool $showEmail = true;

    public bool $showBilling = true;

    public string $minOrder = '';

    public string $termsText = '';

    public bool $showNote = true;

    public bool $giftWrap = false;

    public string $giftPrice = '';

    public string $pickupAddress = '';

    public string $pickupNote = '';

    /** Shop-wide free delivery (every area), on top of each area's own limit. */
    public bool $freeOverEnabled = false;

    public string $freeOver = '';

    public function mount(SettingsRepository $settings): void
    {
        $this->authorize(P::ManageSettings->value);

        $this->zones = DeliveryZone::query()->orderBy('position')->get()->map(fn (DeliveryZone $z) => [
            'id' => $z->id, 'name' => $z->name, 'name_bn' => (string) $z->name_bn,
            'charge' => Money::toInput($z->charge), 'free_over' => Money::toInput($z->free_delivery_over),
            'days' => (string) $z->estimated_days, 'is_default' => $z->is_default,
        ])->all();
        $this->districtZones = District::query()->pluck('delivery_zone_id', 'id')->map(fn ($v) => $v ? (int) $v : null)->all();

        $this->requireDistrict = (bool) $settings->get('checkout.require_district', true);
        $this->requireThana = (bool) $settings->get('checkout.require_thana', false);
        $this->showEmail = (bool) $settings->get('checkout.show_email', true);
        $this->showBilling = (bool) $settings->get('checkout.show_billing_address', true);
        $this->minOrder = Money::toInput((int) $settings->get('checkout.min_order_amount', 0)) ?: '';
        $this->termsText = (string) $settings->get('checkout.terms_text', '');
        $this->showNote = (bool) $settings->get('checkout.show_note', true);
        $this->giftWrap = (bool) $settings->get('checkout.gift_wrap', false);
        $this->giftPrice = Money::toInput((int) $settings->get('checkout.gift_price', 0)) ?: '';
        $this->pickupAddress = (string) $settings->get('checkout.pickup_address', '');
        $this->pickupNote = (string) $settings->get('checkout.pickup_note', '');
        $freeOver = (int) $settings->get('checkout.free_delivery_over', 0);
        $this->freeOverEnabled = $freeOver > 0;
        $this->freeOver = $freeOver > 0 ? Money::toInput($freeOver) : '';
    }

    public function addZone(): void
    {
        $this->zones[] = ['id' => null, 'name' => '', 'name_bn' => '', 'charge' => '', 'free_over' => '', 'days' => '', 'is_default' => false];
    }

    public function removeZone(int $index): void
    {
        $this->authorize(P::ManageSettings->value);
        unset($this->zones[$index]);
        $this->zones = array_values($this->zones);
    }

    public function save(SettingsRepository $settings, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $money = ['nullable', 'regex:/^\d{1,7}(\.\d{1,2})?$/'];

        $this->validate([
            'zones' => ['required', 'array', 'min:1', 'max:20'],
            'zones.*.name' => ['required', 'string', 'max:80'],
            'zones.*.name_bn' => ['nullable', 'string', 'max:80'],
            'zones.*.charge' => ['required', ...array_slice($money, 1)],
            'zones.*.free_over' => $money,
            'zones.*.days' => ['nullable', 'string', 'max:20'],
            'districtZones' => ['array'],
            'districtZones.*' => ['nullable', 'integer'],
            'minOrder' => $money,
            'termsText' => ['nullable', 'string', 'max:500'],
            'showNote' => ['boolean'],
            'giftWrap' => ['boolean'],
            'giftPrice' => $money,
            'pickupAddress' => ['nullable', 'string', 'max:300'],
            'pickupNote' => ['nullable', 'string', 'max:300'],
            'freeOverEnabled' => ['boolean'],
            'freeOver' => [$this->freeOverEnabled ? 'required' : 'nullable', 'regex:/^\d{1,7}(\.\d{1,2})?$/'],
        ], [
            'zones.*.charge.regex' => 'Enter the charge in taka, e.g. 70.',
            'giftPrice.regex' => 'Enter the price in taka, e.g. 50. Leave empty for free.',
            'freeOver.required' => 'Enter the order amount above which delivery is free.',
            'freeOver.regex' => 'Enter an amount in taka, e.g. 2500.',
        ]);
        if ($this->freeOverEnabled && Money::toPoisha($this->freeOver) <= 0) {
            $this->addError('freeOver', 'Enter an amount above 0.');

            return;
        }

        $defaultCount = collect($this->zones)->where('is_default', true)->count();
        if ($defaultCount !== 1) {
            $this->addError('zones', 'Choose exactly one default zone (used for districts without a zone).');

            return;
        }

        DB::transaction(function () {
            $keep = [];
            foreach (array_values($this->zones) as $i => $z) {
                $zone = $z['id'] ? DeliveryZone::query()->find($z['id']) : null;
                $zone ??= new DeliveryZone;
                $zone->fill([
                    'name' => trim($z['name']),
                    'name_bn' => trim((string) $z['name_bn']) ?: null,
                    'charge' => Money::toPoisha($z['charge']),
                    'free_delivery_over' => $z['free_over'] !== '' ? Money::toPoisha($z['free_over']) : null,
                    'estimated_days' => trim((string) $z['days']) ?: null,
                    'is_default' => (bool) $z['is_default'],
                    'position' => $i,
                ])->save();
                $keep[] = $zone->id;
            }
            DeliveryZone::query()->whereNotIn('id', $keep)->delete();

            $validZones = array_flip($keep);
            foreach ($this->districtZones as $districtId => $zoneId) {
                District::query()->whereKey((int) $districtId)->update(['delivery_zone_id' => $zoneId && isset($validZones[(int) $zoneId]) ? (int) $zoneId : null]);
            }
        });

        $settings->setMany('checkout', [
            'require_district' => $this->requireDistrict,
            'require_thana' => $this->requireThana,
            'show_email' => $this->showEmail,
            'show_billing_address' => $this->showBilling,
            'min_order_amount' => $this->minOrder !== '' ? Money::toPoisha($this->minOrder) : 0,
            'terms_text' => trim($this->termsText) ?: null,
            'show_note' => $this->showNote,
            'gift_wrap' => $this->giftWrap,
            'gift_price' => $this->giftPrice !== '' ? Money::toPoisha($this->giftPrice) : 0,
            'pickup_address' => trim($this->pickupAddress) ?: null,
            'pickup_note' => trim($this->pickupNote) ?: null,
            'free_delivery_over' => $this->freeOverEnabled ? Money::toPoisha($this->freeOver) : 0,
        ]);

        $audit->log('settings.delivery_updated', null, [], ['zones' => count($this->zones)]);
        session()->flash('status', 'Delivery & checkout settings saved.');
        $this->redirectRoute('admin.settings.delivery', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.admin.settings.delivery', [
            'districts' => District::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
