<?php

namespace App\Livewire\Admin\Counter;

use App\Domain\Access\Permission as P;
use App\Domain\Branches\Branches;
use App\Domain\Counter\CashDrawer;
use App\Domain\Counter\CounterException;
use App\Domain\Counter\Models\CounterDrawer;
use App\Domain\Counter\Models\CounterReturn;
use App\Domain\Payments\Models\Payment;
use App\Domain\ShopTypes\Modules;
use App\Domain\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Every cashier's drawers, newest first, with the cash that was missing or too much (for staff who see reports).
 * A drawer a cashier forgot to close can be counted and closed here.
 */
#[Layout('layouts::admin')]
#[Title('Cash drawers')]
class Drawers extends Component
{
    use WithPagination;

    /** '', open, or short (closed with cash missing). */
    #[Url(except: '')]
    public string $show = '';

    /** The open drawer being closed for its cashier. */
    #[Locked]
    public ?int $closingId = null;

    public string $countedCash = '';

    public string $closeNote = '';

    public function mount(): void
    {
        $this->allow();
    }

    private function allow(): void
    {
        $this->authorize(P::ViewReports->value);
        abort_unless(Modules::on('counter'), 404);
    }

    /** @return Builder<CounterDrawer> only the drawers of their own branch, for someone who works in one */
    private function drawers(): Builder
    {
        return CounterDrawer::query()->when(Branches::of(auth()->user()), fn ($q, $b) => $q->where('branch_id', $b->key()));
    }

    /** Screen only. */
    public function startClose(int $id): void
    {
        $this->cancelClose();
        $this->closingId = $this->drawers()->whereKey($id)->whereNull('closed_at')->value('id');
    }

    /** Screen only. */
    public function cancelClose(): void
    {
        $this->reset('closingId', 'countedCash', 'closeNote');
        $this->resetValidation();
    }

    /** Close a drawer for its cashier: the cash is counted by whoever closes it, and a note says why. */
    public function closeFor(CashDrawer $drawers): void
    {
        $this->allow();
        $this->validate([
            'countedCash' => ['required', 'regex:/^\d{1,7}(\.\d{1,2})?$/'],
            'closeNote' => ['required', 'string', 'max:255'],
        ], ['countedCash.regex' => 'Enter an amount like 5000 or 0.', 'countedCash.required' => 'Count the cash in the drawer and enter it.', 'closeNote.required' => 'Write why you close this drawer for the cashier.']);
        $drawer = $this->closingId ? $this->drawers()->find($this->closingId) : null;
        if (! $drawer) {
            $this->cancelClose();

            return;
        }
        try {
            $closed = $drawers->close($drawer, Money::toPoisha($this->countedCash), $this->closeNote, auth()->user());
        } catch (CounterException $e) {
            $this->addError('closeNote', $e->getMessage());

            return;
        }
        $this->cancelClose();
        $diff = (int) $closed->difference();
        $this->dispatch('hs-toast', message: 'Drawer closed. '.($diff === 0 ? 'The cash is right.' : Money::format(abs($diff)).($diff < 0 ? ' missing.' : ' too much.')));
    }

    public function updatedShow(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $drawers = $this->drawers()->with(['cashier:id,name', 'branch:id,name'])->withCount('orders')
            ->addSelect(['cash_taken' => Payment::query()->join('orders', 'orders.id', '=', 'payments.order_id')
                ->whereColumn('orders.counter_drawer_id', 'counter_drawers.id')->where('payments.gateway', Payment::COUNTER)
                ->where('payments.purpose', 'counter_cash')->whereIn('payments.status', ['paid', 'refunded'])
                ->selectRaw('coalesce(sum(payments.amount), 0)'),
                'cash_back' => CounterReturn::query()->whereColumn('counter_returns.counter_drawer_id', 'counter_drawers.id')
                    ->where('method', 'cash')->selectRaw('coalesce(sum(amount), 0)')])
            ->when($this->show === 'open', fn ($q) => $q->whereNull('closed_at'))
            ->when($this->show === 'short', fn ($q) => $q->whereNotNull('closed_at')->whereColumn('counted_cash', '<', 'expected_cash'))
            ->latest('opened_at')->latest('id')->paginate(30);

        $closing = $this->closingId ? $this->drawers()->with('cashier:id,name')->whereNull('closed_at')->find($this->closingId) : null;

        return view('livewire.admin.counter.drawers', [
            'closing' => $closing,
            'closingTotals' => $closing ? app(CashDrawer::class)->totals($closing) : null,
            'drawers' => $drawers,
            'missing' => (int) $this->drawers()->whereNotNull('closed_at')->whereColumn('counted_cash', '<', 'expected_cash')
                ->where('closed_at', '>=', now()->subDays(30))->sum(DB::raw('expected_cash - counted_cash')),
        ]);
    }
}
