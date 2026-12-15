<?php

namespace App\Livewire\Admin\Landing;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Landing\LandingTemplates;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Orders\Models\Order;
use App\Domain\Support\Slugger;
use App\Support\Export\CsvDownload;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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

    public bool $creating = false;

    public string $newTitle = '';

    /** A key of LandingTemplates, or "copy" to start from one of your pages. */
    public string $template = LandingTemplates::DEFAULT;

    public ?int $copyFrom = null;

    public function mount(): void
    {
        $this->authorize(P::ManageLandingPages->value);
    }

    public function startCreate(?string $template = null): void
    {
        $this->authorize(P::ManageLandingPages->value);
        $this->reset('newTitle', 'copyFrom');
        $this->template = $template !== null && ($template === 'copy' || LandingTemplates::exists($template)) ? $template : LandingTemplates::DEFAULT;
        $this->resetValidation();
        $this->creating = true;
    }

    public function cancelCreate(): void
    {
        $this->reset('creating', 'newTitle', 'copyFrom');
        $this->template = LandingTemplates::DEFAULT;
        $this->resetValidation();
    }

    public function create(AuditLogger $audit): void
    {
        $this->authorize(P::ManageLandingPages->value);
        $this->validate([
            'newTitle' => ['required', 'string', 'max:200'],
            'template' => ['required', Rule::in([...array_keys(LandingTemplates::all()), 'copy'])],
            'copyFrom' => [$this->template === 'copy' ? 'required' : 'nullable', 'integer', Rule::exists('landing_pages', 'id')],
        ], ['copyFrom.required' => 'Choose the page to copy.'], ['newTitle' => 'page title']);

        if ($this->template === 'copy') {
            $page = $this->copyPage((int) $this->copyFrom, trim($this->newTitle));
            $audit->log('landing.duplicated', $page, [], ['from' => $this->copyFrom]);
        } else {
            $page = DB::transaction(function () {
                $page = LandingPage::query()->create([
                    'title' => trim($this->newTitle),
                    'slug' => Slugger::unique(LandingPage::class, $this->newTitle),
                    'status' => 'draft',
                    'settings' => array_merge(['free_delivery' => false, 'button_text' => 'অর্ডার করুন'], LandingTemplates::settings($this->template)),
                ]);
                foreach (LandingTemplates::sections($this->template) as $i => $section) {
                    $page->sections()->create(['type' => $section['type'], 'data' => $section['data'], 'position' => $i]);
                }

                return $page;
            });
            $audit->log('landing.created', $page, [], ['title' => $page->title, 'template' => $this->template]);
        }

        $this->redirectRoute('admin.landing.edit', ['landingPage' => $page->id], navigate: true);
    }

    public function duplicate(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::ManageLandingPages->value);
        $source = LandingPage::query()->findOrFail($id);
        $copy = $this->copyPage($source->id, $source->title.' (copy)');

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

        return CsvDownload::make('landing-pages', ['Title', 'Link', 'Status', 'Visits', 'Orders', 'Order value (Tk)', 'Conversion %', 'Created'], $pages,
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

    private function copyPage(int $sourceId, string $title): LandingPage
    {
        $source = LandingPage::query()->with(['sections', 'products'])->findOrFail($sourceId);

        return DB::transaction(function () use ($source, $title) {
            $copy = $source->replicate(['views']);
            $copy->title = $title;
            $copy->slug = Slugger::unique(LandingPage::class, $source->slug.'-copy');
            $copy->status = 'draft';
            $copy->views = 0;
            $copy->save();
            foreach ($source->sections as $s) {
                $copy->sections()->create($s->only(['type', 'data', 'position', 'is_visible']));
            }
            foreach ($source->products as $p) {
                $copy->products()->create($p->only(['product_id', 'product_variant_id', 'label', 'offer_price', 'default_quantity', 'is_preselected', 'position']));
            }

            return $copy;
        });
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
            ])
            ->withCount('products')->latest('id')->paginate(12);

        return view('livewire.admin.landing.index', [
            'pages' => $pages,
            'orders' => $this->orderStats($pages->getCollection()->pluck('id')),
            'templates' => LandingTemplates::all(),
            'allPages' => $this->creating ? LandingPage::query()->orderBy('title')->get(['id', 'title']) : collect(),
        ]);
    }
}
