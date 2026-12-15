<?php

namespace App\Livewire\Admin;

use App\Domain\Access\Permission as P;
use App\Domain\Reports\Attention;
use App\Domain\Reports\DashboardStats;
use App\Domain\Settings\AppMode;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The admin home: today's numbers, a sales chart, a to-do list that links to
 * the matching orders, and couriers, money and stock. Each part shows only when
 * the person has the permission for it (money needs "view reports", order
 * counts need "manage orders").
 */
#[Layout('layouts::admin')]
#[Title('Dashboard')]
class Dashboard extends Component
{
    #[Url(except: 'today')]
    public string $period = 'today';

    /** Span of the "Sales growth" chart (DashboardStats::GROWTH_SPANS). */
    #[Url(except: 'weekly')]
    public string $growth = 'weekly';

    public function mount(): void
    {
        $this->authorize(P::ViewDashboard->value);
    }

    public function updatedPeriod(): void
    {
        $this->period = in_array($this->period, ['today', '7d', '30d'], true) ? $this->period : 'today';
    }

    public function updatedGrowth(): void
    {
        $this->growth = isset(DashboardStats::GROWTH_SPANS[$this->growth]) ? $this->growth : 'weekly';
    }

    /**
     * A beginner-friendly "what is left to set up" list.
     *
     * @return list<array{label: string, done: bool, route: string|null, help: string}>
     */
    private function checklist(): array
    {
        $s = settings();

        return [
            ['label' => 'Set your business name and contact number', 'done' => $s->has('business.name') && $s->has('business.phone'), 'route' => 'admin.settings.business', 'help' => 'Shown in the header, footer, invoices and SMS.'],
            ['label' => 'Upload your logo', 'done' => filled($s->get('business.logo_path')), 'route' => 'admin.settings.business', 'help' => 'PNG, JPG or WebP. A wide logo around 400 × 120 px works best.'],
            ['label' => 'Add your team members', 'done' => User::query()->count() > 1, 'route' => 'admin.employees.index', 'help' => 'Give each person their own login and only the permissions they need.'],
            ['label' => 'Switch to production mode when you go live', 'done' => AppMode::isProduction(), 'route' => null, 'help' => 'Set APP_MODE=production in your .env file. Demo data and fake payments are then blocked.'],
        ];
    }

    public function render(): View
    {
        $user = auth()->user();
        $can = [
            'money' => $user->can(P::ViewReports->value),
            'orders' => $user->can(P::ManageOrders->value),
            'checkouts' => $user->can(P::ManageIncompleteCheckouts->value),
            'stock' => $user->can(P::ManageProducts->value) || $user->can(P::ManageInventory->value),
            'phone' => $user->can(P::ViewCustomerPhone->value),
            'reviews' => $user->can(P::ManageReviews->value),
            'questions' => $user->can(P::ManageQuestions->value),
            'setup' => $user->can(P::ManageSettings->value),
        ];

        // A tampered URL value falls back to the default instead of failing.
        $this->updatedPeriod();
        $this->updatedGrowth();
        $stats = new DashboardStats($this->period);
        $checklist = $can['setup'] ? $this->checklist() : [];

        return view('livewire.admin.dashboard', [
            'stats' => $stats,
            'can' => $can,
            'strip' => ($can['orders'] || $can['money'] || $can['checkouts']) ? $stats->strip() : null,
            'counts' => $can['orders'] ? $stats->boardCounts() : [],
            'couriers' => $can['orders'] ? $stats->couriers() : [],
            'inTransit' => $can['orders'] ? $stats->inTransit() : 0,
            'stock' => $can['stock'] ? $stats->stock() : null,
            'moderation' => ($can['reviews'] || $can['questions']) ? $stats->moderation() : null,
            'checklist' => collect($checklist)->where('done', false)->isNotEmpty() ? $checklist : [],
            'attention' => Attention::for($user)->items(),
            'monthSales' => $can['money'] ? $stats->monthSales() : null,
            'weeks' => $can['money'] ? $stats->salesSeries(DashboardStats::GROWTH_SPANS[$this->growth]) : null,
            'mixData' => $can['orders'] ? $stats->orderMix() : null,
            'parcels' => $can['orders'] ? $stats->parcelMoney() : [],
            'prevRates' => $can['orders'] ? $stats->rates(previous: true) : null,
            'traffic' => ($can['orders'] || $can['money'] || $can['checkouts']) ? $stats->traffic() : null,
            'sources' => $can['orders'] ? $stats->sources() : [],
            'recent' => $can['orders'] ? $stats->recent() : collect(),
            'newLastHour' => $can['orders'] ? $stats->newLastHour() : 0,
            'canCreate' => $user->can(P::CreateOrders->value),
        ]);
    }
}
