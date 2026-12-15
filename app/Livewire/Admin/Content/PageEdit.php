<?php

namespace App\Livewire\Admin\Content;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Content\Models\Page;
use App\Domain\Support\HtmlSanitizer;
use App\Domain\Support\Slugger;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Full-page editor for one shop page (new or existing), opened from the Pages list. */
#[Layout('layouts::admin')]
class PageEdit extends Component
{
    #[Locked]
    public ?int $pageId = null;

    public string $title = '';

    public string $slug = '';

    public string $body = '';

    public string $seoTitle = '';

    public string $seoDescription = '';

    public string $footerGroup = '';

    public int $position = 0;

    public bool $isPublished = true;

    public function mount(?Page $page = null): void
    {
        $this->authorize(P::ManageContent->value);
        if ($page?->exists) {
            $this->pageId = $page->id;
            $this->title = $page->title;
            $this->slug = $page->slug;
            $this->body = (string) $page->body;
            $this->seoTitle = (string) $page->seo_title;
            $this->seoDescription = (string) $page->seo_description;
            $this->footerGroup = (string) $page->footer_group;
            $this->position = (int) $page->position;
            $this->isPublished = (bool) ($page->is_published ?? true);
        }
    }

    public function save(AuditLogger $audit): void
    {
        $this->authorize(P::ManageContent->value);
        // Title first: an empty title must not leave a made-up link behind.
        $this->validate(['title' => ['required', 'string', 'max:150']]);
        $this->slug = trim($this->slug) !== '' ? Slugger::unique(Page::class, $this->slug, $this->pageId) : Slugger::unique(Page::class, $this->title, $this->pageId);
        $data = $this->validate([
            'title' => ['required', 'string', 'max:150'],
            'slug' => ['required', 'string', 'max:160', 'regex:/^[a-z0-9-]+$/', Rule::unique('pages', 'slug')->ignore($this->pageId)],
            'body' => ['nullable', 'string', 'max:100000'],
            'seoTitle' => ['nullable', 'string', 'max:160'],
            'seoDescription' => ['nullable', 'string', 'max:300'],
            'footerGroup' => ['nullable', Rule::in(array_keys(Page::FOOTER_GROUPS))],
            'position' => ['integer', 'min:0', 'max:999'],
            'isPublished' => ['boolean'],
        ]);

        $isNew = $this->pageId === null;
        $page = $isNew ? new Page : Page::query()->findOrFail($this->pageId);
        $page->fill([
            'title' => $data['title'],
            'slug' => $data['slug'],
            'body' => HtmlSanitizer::clean($data['body']),
            'seo_title' => $data['seoTitle'] ?: null,
            'seo_description' => $data['seoDescription'] ?: null,
            'footer_group' => $data['footerGroup'] ?: null,
            'position' => $data['position'],
            'is_published' => $data['isPublished'],
        ])->save();

        $audit->log($isNew ? 'page.created' : 'page.updated', $page);
        if ($isNew) {
            // Keep working on it at its own address.
            session()->flash('status', 'Page saved.');
            $this->redirectRoute('admin.content.pages.edit', ['page' => $page->id], navigate: true);

            return;
        }
        $this->resetValidation();
        $this->slug = $page->slug;
        $this->body = (string) $page->body;
        $this->dispatch('hs-toast', message: 'Page saved.');
    }

    public function delete(AuditLogger $audit): void
    {
        $this->authorize(P::ManageContent->value);
        $page = Page::query()->findOrFail($this->pageId);
        $audit->log('page.deleted', $page, ['title' => $page->title, 'slug' => $page->slug]);
        $page->delete();
        session()->flash('status', 'Page deleted.');
        $this->redirectRoute('admin.content.pages', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.admin.content.page-edit')
            ->title($this->pageId ? 'Edit page' : 'New page');
    }
}
