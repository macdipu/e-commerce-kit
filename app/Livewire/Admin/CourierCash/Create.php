<?php

namespace App\Livewire\Admin\CourierCash;

use App\Domain\Access\Permission as P;
use App\Domain\Shipping\Cash\CourierCash;
use App\Domain\Shipping\Cash\PayoutException;
use App\Domain\Shipping\Cash\PayoutList;
use App\Domain\Shipping\CourierManager;
use App\Domain\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Enter one payout: who paid, how much arrived, and the courier's list of parcels. */
#[Layout('layouts::admin')]
#[Title('Add payout')]
class Create extends Component
{
    public string $courier = '';

    public string $reference = '';

    public string $paidOn = '';

    public string $received = '';

    /** Pasted, typed, or read from a CSV file by the browser (the file itself is never uploaded). */
    public string $text = '';

    /** @var array{parcel: int|string|null, collected: int|string|null, fee: int|string|null, fee2: int|string|null} column numbers */
    public array $columns = ['parcel' => null, 'collected' => null, 'fee' => null, 'fee2' => null];

    public function mount(CourierManager $couriers): void
    {
        $this->authorize(P::ManageCourierPayouts->value);
        $this->paidOn = now()->toDateString();
        $this->courier = (string) $couriers->defaultKey();
    }

    public function updatedText(): void
    {
        $this->validateOnly('text', ['text' => ['string', 'max:300000']]);
        $this->columns = PayoutList::read($this->text)->suggestedColumns();
    }

    public function save(CourierCash $cash, CourierManager $couriers): mixed
    {
        $this->authorize(P::ManageCourierPayouts->value);
        $this->reference = trim($this->reference);
        $column = ['nullable', 'integer', 'between:0,40'];
        $this->validate([
            'courier' => ['required', Rule::in(array_keys($couriers->drivers()))],
            'reference' => ['nullable', 'string', 'max:64', Rule::unique('courier_payouts', 'reference')->where('courier', $this->courier)],
            'paidOn' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'received' => ['required', 'regex:/^[\d,০-৯]{1,12}(\.[\d০-৯]{1,2})?$/u'],
            'text' => ['required', 'string', 'max:300000'],
            'columns.parcel' => ['required', ...array_slice($column, 1)],
            'columns.collected' => ['required', 'different:columns.parcel', ...array_slice($column, 1)],
            'columns.fee' => $column,
            'columns.fee2' => $column,
        ], [
            'reference.unique' => 'This payout was already added for this courier.',
            'received.regex' => 'Write the amount in taka, e.g. 12500 or 12500.50.',
            'text.required' => 'Paste the courier\'s list, or choose a file.',
        ], ['paidOn' => 'date', 'received' => 'amount', 'columns.parcel' => 'parcel number column', 'columns.collected' => 'cash column', 'columns.fee' => 'charge column', 'columns.fee2' => 'charge column']);

        $number = fn (string $key): ?int => is_numeric($this->columns[$key] ?? null) ? (int) $this->columns[$key] : null;
        try {
            $lines = PayoutList::read($this->text)->lines(['parcel' => (int) $number('parcel'), 'collected' => (int) $number('collected'), 'fee' => $number('fee'), 'fee2' => $number('fee2')]);
            $payout = $cash->draft($this->courier, $this->reference ?: null, Carbon::parse($this->paidOn), Money::toPoisha($this->received), $lines, auth()->user());
        } catch (PayoutException $e) {
            $this->addError('text', $e->getMessage());

            return null;
        }

        return $this->redirectRoute('admin.courier-cash.show', $payout->id, navigate: true);
    }

    public function render(CourierManager $couriers): View
    {
        $list = trim($this->text) !== '' && strlen($this->text) <= 300000 ? PayoutList::read($this->text) : null;

        return view('livewire.admin.courier-cash.create', [
            'names' => Index::names($couriers),
            'list' => $list,
            'columnNames' => $list?->columns() ?? [],
        ]);
    }
}
