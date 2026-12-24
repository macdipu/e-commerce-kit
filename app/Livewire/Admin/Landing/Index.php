<?php

namespace App\Livewire\Admin\Landing;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Landing\LandingPages;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Orders\Models\Order;
use App\Domain\Support\Money;
use App\Support\Export\CsvDownload;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Landing pages as cards with real results: visits (counted server-side, one
 * per browser session, bots and staff excluded), orders placed from the page
 * (orders.landing_page_id) and conversion = orders ÷ visits.
 */
#[Layout('layouts::admin')]
#[Title('Landing pages')]
class Index extends Component
{
    use WithPagination;

    public function mount(): void
    {
        $this->authorize(P::ManageLandingPages->value);
    }

    public function duplicate(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::ManageLandingPages->value);
        $source = LandingPage::query()->findOrFail($id);
        $copy = app(LandingPages::class)->copy($source, $source->title.' (copy)');

        $audit->log('landing.duplicated', $copy, [], ['from' => $source->id]);
        $this->dispatch('hs-toast', message: 'Page copied as a draft.');
    }

    public function delete(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::ManageLandingPages->value);
        $page = LandingPage::query()->findOrFail($id);
        $audit->log('landing.deleted', $page, ['title' => $page->title, 'slug' => $page->slug]);
        $page->delete();
        $this->dispatch('hs-toast', message: 'Page deleted. Its orders are kept.');
    }

    /** Landing page results as CSV (no customer data). */
    public function export(AuditLogger $audit): StreamedResponse
    {
        $this->authorize(P::ManageLandingPages->value);
        $this->authorize(P::ExportMarketing->value);
        $audit->log('landing.exported', null, [], ['rows' => LandingPage::query()->count()]);

        $pages = LandingPage::query()->orderBy('id')->get();
        $stats = $this->orderStats($pages->pluck('id'));

        return CsvDownload::make('landing-pages', ['Title', 'Link', 'Status', 'Visits', 'Orders', 'Order value ('.Money::currency().')', 'Conversion %', 'Created'], $pages,
            function (LandingPage $p) use ($stats) {
                $orders = (int) ($stats[$p->id]->c ?? 0);

                return [$p->title, $p->url(), $p->isLive() ? 'live' : $p->status, $p->views, $orders,
                    CsvDownload::taka((int) ($stats[$p->id]->revenue ?? 0)), self::conversion($orders, $p->views), $p->created_at?->toDateString()];
            });
    }

    public static function conversion(int $orders, int $visits): string
    {
        return $visits > 0 ? rtrim(rtrim(number_format($orders * 100 / $visits, 1, '.', ''), '0'), '.') : '0';
    }

    /** @param Collection<int, int> $ids */
    private function orderStats(Collection $ids): Collection
    {
        return Order::query()->whereIn('landing_page_id', $ids)
            ->selectRaw('landing_page_id, count(*) as c, sum(total) as revenue')->groupBy('landing_page_id')->get()->keyBy('landing_page_id');
    }

    public function render(): View
    {
        $pages = LandingPage::query()
            ->with([
                'sections' => fn ($q) => $q->where('type', 'hero'),
                'products' => fn ($q) => $q->with('product:id,name', 'product.primaryImage'),
                // Only whether a design exists; the file itself is not needed for the list.
                'design' => fn ($q) => $q->select('id', 'landing_page_id', 'signature'),
            ])
            ->withCount('products')->latest('id')->paginate(12);

        return view('livewire.admin.landing.index', [
            'pages' => $pages,
            'orders' => $this->orderStats($pages->getCollection()->pluck('id')),
        ]);
    }
}
