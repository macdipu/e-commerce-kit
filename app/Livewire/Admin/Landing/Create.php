<?php

namespace App\Livewire\Admin\Landing;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Models\Product;
use App\Domain\Landing\LandingPages;
use App\Domain\Landing\LandingTemplates;
use App\Domain\Landing\Models\LandingPage;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * "New landing page" as a page of its own: name the page, choose the product it sells,
 * pick a ready-made design (or copy one of your pages), and the builder opens with the
 * page ready to edit.
 */
#[Layout('layouts::admin')]
#[Title('New landing page')]
class Create extends Component
{
    public string $title = '';

    /** The product the page sells. Optional: it can be added in the builder later. */
    public ?int $productId = null;

    /** A key of LandingTemplates, "copy" to start from one of your pages, or "ai" for a design from your own AI. */
    #[Url(as: 'start')]
    public string $template = LandingTemplates::DEFAULT;

    public ?int $copyFrom = null;

    public function mount(): void
    {
        $this->authorize(P::ManageLandingPages->value);
        if (! in_array($this->template, ['copy', 'ai'], true) && ! LandingTemplates::exists($this->template)) {
            $this->template = LandingTemplates::DEFAULT;
        }
    }

    public function create(LandingPages $pages, AuditLogger $audit): void
    {
        $this->authorize(P::ManageLandingPages->value);
        $copying = $this->template === 'copy';
        $this->validate([
            'title' => ['required', 'string', 'max:200'],
            'template' => ['required', Rule::in([...array_keys(LandingTemplates::all()), 'copy', 'ai'])],
            'copyFrom' => [$copying ? 'required' : 'nullable', 'integer', Rule::exists('landing_pages', 'id')],
            'productId' => ['nullable', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')],
        ], ['copyFrom.required' => 'Choose the page to copy.'], ['title' => 'page title', 'productId' => 'product']);

        if ($this->template === 'ai') {
            $product = $this->productId ? Product::query()->find($this->productId) : null;
            $page = $pages->blank($this->title, $product);
            $audit->log('landing.created', $page, [], ['title' => $page->title, 'template' => 'ai', 'product_id' => $product?->id]);
            $this->redirectRoute('admin.landing.design', ['landingPage' => $page->id], navigate: true);

            return;
        }
        if ($copying) {
            $page = $pages->copy(LandingPage::query()->findOrFail((int) $this->copyFrom), $this->title);
            $audit->log('landing.duplicated', $page, [], ['from' => $this->copyFrom]);
        } else {
            $product = $this->productId ? Product::query()->find($this->productId) : null;
            $page = $pages->fromTemplate($this->title, $this->template, $product);
            $audit->log('landing.created', $page, [], ['title' => $page->title, 'template' => $this->template, 'product_id' => $product?->id]);
        }

        $this->redirectRoute('admin.landing.edit', ['landingPage' => $page->id], navigate: true);
    }

    public function render(): View
    {
        return view('livewire.admin.landing.create', [
            'templates' => LandingTemplates::all(),
            'products' => Product::query()->whereIn('status', ['active', 'draft'])->orderBy('name')->get(['id', 'name', 'type']),
            'allPages' => LandingPage::query()->orderBy('title')->get(['id', 'title']),
        ]);
    }
}
