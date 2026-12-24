<?php

namespace App\Livewire\Admin\Finance;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Finance\ProfitReport;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Support\Money;
use App\Support\Export\CsvDownload;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What the shop earned in a month, by product and by order. Read only. */
#[Layout('layouts::admin')]
#[Title('Profit')]
class Profit extends Component
{
    use PicksMonth, WithPagination;

    public const TABS = ['products' => 'By product', 'orders' => 'By order'];

    private const PER_PAGE = 30;

    #[Url(except: 'products')]
    public string $tab = 'products';

    public function mount(): void
    {
        $this->authorize(P::ViewProfit->value);
        $this->month = $this->chosenMonth()->format('Y-m'); // shown in the month box
    }

    /** Screen only. */
    public function setTab(string $tab): void
    {
        $this->tab = array_key_exists($tab, self::TABS) ? $tab : 'products';
        $this->resetPage();
    }

    /** The month's orders, one row each. */
    public function export(ProfitReport $report, AuditLogger $audit): StreamedResponse
    {
        $this->authorize(P::ViewProfit->value);
        $month = $this->chosenMonth();
        $audit->log('profit.exported', null, [], ['month' => $month->format('Y-m')]);

        $cur = Money::currency();

        return CsvDownload::make('profit-'.$month->format('Y-m'), ['Order', 'Result', 'Ended', "Sales ($cur)", "VAT in it ($cur)", "Goods ($cur)", "Courier ($cur)", "Damaged ($cur)", "Left over ($cur)", 'Missing'],
            $report->orders($month), fn (array $o) => [$o['number'], OrderStatus::from($o['status'])->label(), substr($o['ended'], 0, 10), ...array_map(fn (string $k) => CsvDownload::taka($o[$k]), ['sales', 'vat', 'goods', 'courier', 'lost', 'profit']),
                implode(', ', array_keys(array_filter(['cost price' => $o['no_cost'], 'courier charge' => $o['no_courier'], 'what came back' => $o['partly']])))]);
    }

    public function render(ProfitReport $report): View
    {
        $this->authorize(P::ViewProfit->value);
        $month = $this->chosenMonth();
        $months = $report->months($month, 6);
        $orders = $report->orders($month);
        // Least profit first: what needs a look is on top.
        $list = $this->tab === 'orders' ? $orders->sortBy('profit')->values()
            : $report->products($month)->sortByDesc(fn (object $p) => $p->profit ?? PHP_INT_MIN)->values();
        $page = $this->getPage();

        return view('livewire.admin.finance.profit', [
            'chosen' => $month,
            'figures' => $months[$month->format('Y-m')],
            'months' => array_reverse($months, true),
            'expenses' => $report->expenses($month),
            'vat' => $report->vat($month),
            'noCost' => $orders->where('no_cost', true)->count(),
            'noCourier' => $orders->where('no_courier', true)->count(),
            'partly' => $orders->where('partly', true)->count(),
            'rows' => new LengthAwarePaginator($list->forPage($page, self::PER_PAGE)->values(), $list->count(), self::PER_PAGE, $page),
            'canExpenses' => auth()->user()->can(P::ManageExpenses->value),
            'canOrders' => auth()->user()->can(P::ManageOrders->value),
        ]);
    }
}
