<?php

namespace App\Livewire\Admin\Content;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Content\Models\Page;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/** The list of shop pages. New page and Edit open the full-page editor (PageEdit). */
#[Layout('layouts::admin')]
#[Title('Pages')]
class Pages extends Component
{
    use WithPagination;

    public function mount(): void
    {
        $this->authorize(P::ManageContent->value);
    }

    public function delete(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::ManageContent->value);
        $page = Page::query()->findOrFail($id);
        $audit->log('page.deleted', $page, ['title' => $page->title, 'slug' => $page->slug]);
        $page->delete();
        $this->dispatch('hs-toast', message: 'Page deleted.');
    }

    /** @return Builder<Page> */
    private function pagesQuery(): Builder
    {
        return Page::query()->orderByRaw('footer_group IS NULL')->orderBy('footer_group')->orderBy('position')->orderBy('id');
    }

    public function render(): View
    {
        return view('livewire.admin.content.pages', [
            'pages' => $this->pagesQuery()->select(['id', 'title', 'slug', 'footer_group', 'is_published', 'updated_at'])->paginate(15),
        ]);
    }
}
