<?php

namespace App\Livewire\Admin\Categories;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\SizeChart;
use App\Domain\Catalog\Services\ImageProcessor;
use App\Domain\Media\UploadRules;
use App\Domain\ShopTypes\Modules;
use App\Domain\Support\Slugger;
use App\Support\Export\CsvDownload;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts::admin')]
#[Title('Categories')]
class Index extends Component
{
    use WithFileUploads;
    use WithPagination;

    public const SORTS = ['default' => 'Default', 'name' => 'Name A–Z', 'products' => 'Most products', 'newest' => 'Newest'];

    /** Category cards shown on one page. */
    public const PER_PAGE = 24;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 'default')]
    public string $sort = 'default';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedSort(): void
    {
        $this->resetPage();
    }

    public bool $editing = false;

    #[Locked]
    public ?int $categoryId = null;

    public string $name = '';

    public string $slug = '';

    public ?int $parentId = null;

    public string $description = '';

    public int $position = 0;

    public bool $isActive = true;

    public bool $showOnHome = true;

    public string $sizeChartId = '';

    public string $seoTitle = '';

    public string $seoDescription = '';

    /** @var TemporaryUploadedFile|null */
    public $image;

    public function mount(): void
    {
        $this->authorize(P::ManageCategories->value);
    }

    public function create(): void
    {
        $this->authorize(P::ManageCategories->value);
        $this->resetForm();
        $this->editing = true;
    }

    public function edit(int $id): void
    {
        $this->authorize(P::ManageCategories->value);
        $c = Category::query()->findOrFail($id);
        $this->resetForm();
        $this->categoryId = $c->id;
        $this->name = $c->name;
        $this->slug = $c->slug;
        $this->parentId = $c->parent_id;
        $this->description = (string) $c->description;
        $this->position = $c->position;
        $this->isActive = $c->is_active;
        $this->showOnHome = $c->show_on_home;
        $this->sizeChartId = (string) $c->size_chart_id;
        $this->seoTitle = (string) $c->seo_title;
        $this->seoDescription = (string) $c->seo_description;
        $this->editing = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function save(AuditLogger $audit, ImageProcessor $images): void
    {
        $this->authorize(P::ManageCategories->value);

        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:140', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'parentId' => ['nullable', 'integer', Rule::exists('categories', 'id'), Rule::notIn(array_filter([$this->categoryId]))],
            'description' => ['nullable', 'string', 'max:500'],
            'position' => ['integer', 'min:0', 'max:100000'],
            'isActive' => ['boolean'],
            'showOnHome' => ['boolean'],
            'sizeChartId' => ['nullable', 'integer', Rule::exists('size_charts', 'id')],
            'seoTitle' => ['nullable', 'string', 'max:160'],
            'seoDescription' => ['nullable', 'string', 'max:320'],
            'image' => UploadRules::photo(),
        ], ['slug.regex' => 'Use only lowercase English letters, numbers and dashes.']);

        // Prevent cycles: a category cannot be moved under one of its own descendants.
        if ($this->categoryId && $data['parentId'] && $this->isDescendant($data['parentId'], $this->categoryId)) {
            $this->addError('parentId', 'A category cannot be placed inside one of its own sub-categories.');

            return;
        }

        $category = $this->categoryId ? Category::query()->findOrFail($this->categoryId) : new Category;
        $old = $category->exists ? $category->only(['name', 'slug', 'parent_id', 'is_active']) : [];

        $category->fill([
            'name' => trim($data['name']),
            'slug' => Slugger::unique(Category::class, $data['slug'] ?: $data['name'], $category->id),
            'parent_id' => $data['parentId'],
            'description' => $data['description'] ?: null,
            'position' => $data['position'],
            'is_active' => $data['isActive'],
            'show_on_home' => $data['showOnHome'],
            'size_chart_id' => $data['sizeChartId'] ? (int) $data['sizeChartId'] : null,
            'seo_title' => $data['seoTitle'] ?: null,
            'seo_description' => $data['seoDescription'] ?: null,
        ]);

        if ($this->image) {
            $stored = $images->store($this->image, 'categories', ['card' => 480]);
            if ($category->image_path) {
                Storage::disk(config('hellosquare.media_disk'))->delete($category->image_path);
            }
            $category->image_path = $stored['path'];
        }

        $category->save();
        $audit->log($old ? 'category.updated' : 'category.created', $category, $old, $category->only(['name', 'slug', 'parent_id', 'is_active']));

        $this->resetForm();
        $this->dispatch('hs-toast', message: 'Category saved.');
    }

    public function delete(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::ManageCategories->value);
        $category = Category::query()->withCount('products')->findOrFail($id);

        if ($category->products_count > 0) {
            $this->addError('general', "“{$category->name}” still has {$category->products_count} product(s). Move them first or hide the category instead.");

            return;
        }

        if ($category->image_path) {
            Storage::disk(config('hellosquare.media_disk'))->delete($category->image_path);
        }
        Category::query()->where('parent_id', $category->id)->update(['parent_id' => $category->parent_id]);
        $audit->log('category.deleted', $category, $category->only(['name', 'slug']));
        $category->delete();
        if ($this->categoryId === $id) {
            $this->resetForm();
        }
        $this->dispatch('hs-toast', message: "“{$category->name}” deleted.");
    }

    /** Download every category with its parent, sub-category and product counts as a CSV file. */
    public function export(AuditLogger $audit): StreamedResponse
    {
        $this->authorize(P::ManageCategories->value);
        $this->authorize(P::ExportProducts->value);
        $audit->log('categories.exported');

        $query = Category::query()->with('parent:id,name')->withCount(['products', 'children']);

        return CsvDownload::make('categories', ['Name', 'Parent', 'Sub-categories', 'Products', 'Visible', 'On home page', 'Sort order', 'Link'],
            $query, fn (Category $c) => [
                $c->name, $c->parent?->name, $c->children_count, $c->products_count, $c->is_active, $c->show_on_home, $c->position, '/category/'.$c->slug,
            ]);
    }

    private function isDescendant(int $candidateId, int $ancestorId): bool
    {
        $seen = [];
        $current = Category::query()->find($candidateId);
        while ($current && ! isset($seen[$current->id])) {
            if ($current->id === $ancestorId) {
                return true;
            }
            $seen[$current->id] = true;
            $current = $current->parent_id ? Category::query()->find($current->parent_id) : null;
        }

        return false;
    }

    private function resetForm(): void
    {
        $this->reset(['editing', 'categoryId', 'name', 'slug', 'parentId', 'description', 'position', 'isActive', 'showOnHome', 'sizeChartId', 'seoTitle', 'seoDescription', 'image']);
        $this->resetValidation();
    }

    public function render(): View
    {
        if (! array_key_exists($this->sort, self::SORTS)) {
            $this->sort = 'default';
        }
        $all = Category::query()->withCount(['products', 'children'])->ordered()->get();

        // Default order: each parent followed by its sub-categories (as in the shop menu).
        $tree = [];
        $walk = function (?int $parent, int $depth) use (&$walk, &$tree, $all) {
            foreach ($all->where('parent_id', $parent) as $c) {
                $tree[] = $c->setAttribute('depth', $depth);
                $walk($c->id, $depth + 1);
            }
        };
        $walk(null, 0);
        // Categories whose parent chain is broken still show up.
        foreach ($all->whereNotIn('id', collect($tree)->pluck('id')) as $orphan) {
            $tree[] = $orphan->setAttribute('depth', 0);
        }

        $term = mb_strtolower(trim($this->search));
        $cards = collect($tree)
            ->when($term !== '', fn ($c) => $c->filter(fn (Category $cat) => str_contains(mb_strtolower($cat->name), $term)))
            ->when($this->sort === 'name', fn ($c) => $c->sortBy(fn (Category $cat) => mb_strtolower($cat->name)))
            ->when($this->sort === 'products', fn ($c) => $c->sortByDesc('products_count'))
            ->when($this->sort === 'newest', fn ($c) => $c->sortByDesc('id'))
            ->values();

        // The tree is ordered in memory, so the page is cut from it here.
        $page = max(1, $this->getPage());
        $cards = new LengthAwarePaginator($cards->forPage($page, self::PER_PAGE)->values(), $cards->count(), self::PER_PAGE, $page);

        return view('livewire.admin.categories.index', [
            'cards' => $cards,
            'sizeCharts' => $this->editing && Modules::on('size-charts') ? SizeChart::query()->orderBy('name')->pluck('name', 'id') : collect(),
            'all' => $all,
            'parents' => $all->keyBy('id'),
            'canExport' => auth()->user()->can(P::ExportProducts->value),
            'editingCategory' => $this->categoryId ? $all->firstWhere('id', $this->categoryId) : null,
        ]);
    }
}
