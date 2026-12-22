<?php

namespace App\Livewire\Admin\CourierCash;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Shipping\Cash\CourierCash;
use App\Domain\Shipping\Cash\PayoutException;
use App\Domain\Shipping\CourierManager;
use App\Domain\Shipping\Enums\PayoutLineState;
use App\Domain\Shipping\Models\CourierPayout;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/** One payout: how the courier's list compares with the parcels, and the button that records the cash. */
#[Layout('layouts::admin')]
#[Title('Courier payout')]
class Show extends Component
{
    use WithPagination;

    #[Locked]
    public int $payoutId;

    public string $state = '';

    public string $note = '';

    public function mount(CourierPayout $payout, CourierCash $cash): void
    {
        $this->authorize(P::ManageCourierPayouts->value);
        $this->payoutId = $payout->id;
        $this->note = (string) $payout->note;
        if ($payout->isDraft()) {
            $cash->compare($payout); // another payout may have been confirmed since
        }
    }

    public function updatedState(): void
    {
        $this->resetPage();
    }

    public function confirmPayout(CourierCash $cash, CourierManager $couriers): void
    {
        $this->authorize(P::ManageCourierPayouts->value);
        $this->validate(['note' => ['nullable', 'string', 'max:255']]);
        $payout = $this->payout();
        $this->attempt(fn () => $cash->confirm($payout, auth()->user(), Index::names($couriers)[$payout->courier] ?? ucfirst($payout->courier), trim($this->note) ?: null), 'Cash recorded on the orders.');
    }

    public function undo(CourierCash $cash): void
    {
        $this->authorize(P::ManageCourierPayouts->value);
        $this->attempt(fn () => $cash->undo($this->payout(), auth()->user()), 'Payout undone. You can correct it now.');
    }

    public function accept(int $lineId, bool $accepted, CourierCash $cash): void
    {
        $this->authorize(P::ManageCourierPayouts->value);
        $line = $this->payout()->lines()->findOrFail($lineId);
        $this->attempt(fn () => $cash->accept($line, $accepted), 'Saved.');
    }

    public function removeLine(int $lineId, CourierCash $cash): void
    {
        $this->authorize(P::ManageCourierPayouts->value);
        $payout = $this->payout();
        if ($payout->isDraft()) {
            $payout->lines()->whereKey($lineId)->delete();
            $cash->compare($payout);
        }
    }

    public function delete(AuditLogger $audit): mixed
    {
        $this->authorize(P::ManageCourierPayouts->value);
        $payout = $this->payout();
        // The status is checked again in the query: a payout confirmed a moment ago stays.
        if (CourierPayout::query()->whereKey($payout->id)->where('status', 'draft')->delete() === 0) {
            $this->addError('payout', 'Undo this payout first.');

            return null;
        }
        $audit->log('courier_payout.deleted', $payout, ['courier' => $payout->courier, 'reference' => $payout->reference, 'received' => $payout->received_amount]);

        return $this->redirectRoute('admin.courier-cash.index', navigate: true);
    }

    private function attempt(callable $do, string $done): void
    {
        $this->resetErrorBag();
        try {
            $do();
            $this->dispatch('hs-toast', message: $done);
        } catch (PayoutException $e) {
            $this->addError('payout', $e->getMessage());
        }
    }

    private function payout(): CourierPayout
    {
        return CourierPayout::query()->findOrFail($this->payoutId);
    }

    public function render(CourierManager $couriers): View
    {
        $payout = $this->payout()->load('confirmer:id,name');
        $counts = $payout->lines()->toBase()->groupBy('state')->selectRaw('state, COUNT(*) AS n')->pluck('n', 'state');
        $sums = $payout->lines()->toBase()->selectRaw('COALESCE(SUM(collected), 0) AS collected, COALESCE(SUM(fee), 0) AS fee')->first();
        $listTotal = (int) $sums->collected - (int) $sums->fee;

        return view('livewire.admin.courier-cash.show', [
            'payout' => $payout,
            'courierName' => Index::names($couriers)[$payout->courier] ?? ucfirst($payout->courier),
            'states' => array_filter(PayoutLineState::cases(), fn (PayoutLineState $s) => ($counts[$s->value] ?? 0) > 0),
            'counts' => $counts,
            'collected' => (int) $sums->collected,
            'fee' => (int) $sums->fee,
            'difference' => $payout->received_amount - $listTotal,
            'loose' => (int) (($counts['unknown'] ?? 0) + ($counts['already'] ?? 0)),
            // Lines that need a look come first.
            'lines' => $payout->lines()->with('shipment.order:id,order_number')
                ->when($this->state !== '', fn (Builder $q) => $q->where('state', $this->state))
                ->orderByRaw("FIELD(state, 'unknown', 'already', 'short', 'over', 'charge', 'ok')")->orderBy('id')->paginate(50),
        ]);
    }
}
