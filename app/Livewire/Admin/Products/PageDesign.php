<?php

namespace App\Livewire\Admin\Products;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\ProductPageDesign;
use App\Domain\Catalog\Services\ImageProcessor;
use App\Domain\Content\CustomCss;
use App\Domain\Content\ProductPageOptions;
use App\Domain\Media\UploadRules;
use App\Domain\Support\CustomHtmlSanitizer;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Products → a product → Design page (D-060): the owner's own blocks (text, pictures,
 * HTML code, order buttons), CSS, where the design goes and which default parts to hide.
 * Every action checks "Design product pages"; everything is cleaned by ProductPageDesign.
 */
#[Layout('layouts::admin')]
class PageDesign extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $productId;

    public bool $enabled = true;

    public string $placement = 'description';

    /** @var list<array<string, mixed>> each block also carries a "key" so editors redraw correctly */
    public array $blocks = [];

    public string $css = '';

    public string $pageCss = '';

    /** @var list<string> */
    public array $hide = [];

    /** A picture being uploaded, and the block it is for. */
    public $upload;

    public ?int $uploadIndex = null;

    public function mount(Product $product): void
    {
        $this->authorize(P::DesignProductPages->value);
        $this->productId = $product->id;
        $design = ProductPageDesign::of($product);
        $this->enabled = $product->page_design === null ? true : $design['enabled'];
        $this->placement = $design['placement'];
        $this->blocks = array_map(fn (array $b) => [...$b, 'key' => Str::random(8)], $design['blocks']);
        $this->css = $design['css'];
        $this->pageCss = $design['page_css'];
        $this->hide = $design['hide'];
    }

    public function addBlock(string $type): void
    {
        $this->authorize(P::DesignProductPages->value);
        if (! isset(ProductPageDesign::BLOCKS[$type]) || count($this->blocks) >= ProductPageDesign::MAX_BLOCKS) {
            return;
        }
        $this->blocks[] = [...ProductPageDesign::newBlock($type), 'key' => Str::random(8)];
    }

    public function moveBlock(int $index, int $direction): void
    {
        $this->authorize(P::DesignProductPages->value);
        $target = $index + ($direction < 0 ? -1 : 1);
        if (isset($this->blocks[$index], $this->blocks[$target])) {
            [$this->blocks[$index], $this->blocks[$target]] = [$this->blocks[$target], $this->blocks[$index]];
        }
    }

    public function duplicateBlock(int $index): void
    {
        $this->authorize(P::DesignProductPages->value);
        if (isset($this->blocks[$index]) && count($this->blocks) < ProductPageDesign::MAX_BLOCKS) {
            array_splice($this->blocks, $index + 1, 0, [[...$this->blocks[$index], 'key' => Str::random(8)]]);
        }
    }

    public function removeBlock(int $index): void
    {
        $this->authorize(P::DesignProductPages->value);
        unset($this->blocks[$index]);
        $this->blocks = array_values($this->blocks);
    }

    /** A picture chosen in a picture block (the browser sets uploadIndex first; it is checked here). */
    public function updatedUpload(ImageProcessor $images): void
    {
        $this->authorize(P::DesignProductPages->value);
        $this->validate(['upload' => UploadRules::photo(required: true)], UploadRules::messages('upload'));
        $index = $this->uploadIndex;
        if ($index === null || ($this->blocks[$index]['type'] ?? null) !== 'image') {
            $this->reset('upload', 'uploadIndex');

            return;
        }
        $stored = $images->store($this->upload, 'product-pages', ['large' => 1600]);
        $this->blocks[$index]['path'] = $stored['path'];
        $this->reset('upload', 'uploadIndex');
    }

    protected function rules(): array
    {
        $link = ['nullable', 'string', 'max:500', 'regex:'.ProductPageDesign::LINK_PATTERN, 'not_regex:/^\/\//'];

        return [
            'enabled' => ['boolean'],
            'placement' => ['required', Rule::in(array_keys(ProductPageDesign::PLACEMENTS))],
            'blocks' => ['array', 'max:'.ProductPageDesign::MAX_BLOCKS],
            'blocks.*.type' => ['required', Rule::in(array_keys(ProductPageDesign::BLOCKS))],
            'blocks.*.html' => ['nullable', 'string', 'max:'.ProductPageDesign::MAX_HTML],
            'blocks.*.path' => ['nullable', 'string', 'regex:'.ProductPageDesign::IMAGE_PATTERN],
            'blocks.*.alt' => ['nullable', 'string', 'max:200'],
            'blocks.*.width' => ['nullable', Rule::in(array_keys(ProductPageDesign::IMAGE_WIDTHS))],
            'blocks.*.text' => ['nullable', 'string', 'max:60'],
            'blocks.*.link' => $link,
            'css' => ['nullable', 'string', 'max:'.CustomCss::MAX],
            'pageCss' => ['nullable', 'string', 'max:'.CustomCss::MAX],
            'hide' => ['array'],
            'hide.*' => [Rule::in(array_keys(ProductPageOptions::PARTS))],
        ];
    }

    protected function messages(): array
    {
        return [
            'blocks.*.link.regex' => 'Use #buy (scrolls to the buy box), a page of your shop like /shop, or a full address starting with https://',
            'blocks.*.link.not_regex' => 'Use a full address starting with https://',
            'blocks.*.html.max' => 'This block is too long (at most :max characters).',
            ...UploadRules::messages('upload'),
        ];
    }

    public function save(AuditLogger $audit): void
    {
        $this->authorize(P::DesignProductPages->value);
        $this->validate();

        $product = Product::query()->findOrFail($this->productId);
        $before = ProductPageDesign::of($product);
        $design = ProductPageDesign::clean([
            'enabled' => $this->enabled,
            'placement' => $this->placement,
            'blocks' => $this->blocks,
            'css' => $this->css,
            'page_css' => $this->pageCss,
            'hide' => $this->hide,
        ]);

        $product->page_design = $design;
        $product->save();

        // Pictures no longer used by the design are deleted from storage.
        $paths = fn (array $d) => array_filter(array_map(fn ($b) => $b['type'] === 'image' ? $b['path'] : '', $d['blocks']));
        $unused = array_diff($paths($before), $paths($design));
        if ($unused !== []) {
            Storage::disk(config('hellosquare.media_disk'))->delete(array_values($unused));
        }

        $audit->log('product.page_design_updated', $product,
            ['enabled' => $before['enabled'], 'blocks' => count($before['blocks'])],
            ['enabled' => $design['enabled'], 'blocks' => count($design['blocks'])]);

        $removed = $this->unsafeCodeRemoved();
        $this->blocks = array_map(fn (array $b) => [...$b, 'key' => Str::random(8)], $design['blocks']);
        $this->css = $design['css'];
        $this->pageCss = $design['page_css'];

        session()->flash('status', $removed
            ? 'Design saved. Some code was removed for safety (scripts, forms, <style> tags or embeds from other sites). Put CSS in the CSS boxes.'
            : 'Design saved.');
    }

    /** Did the HTML typed in contain things the cleaner always removes? (to tell the owner) */
    private function unsafeCodeRemoved(): bool
    {
        foreach ($this->blocks as $block) {
            $html = (string) ($block['html'] ?? '');
            if (preg_match('/<\s*(script|form|style|object|embed)\b|\son[a-z]+\s*=|javascript:/i', $html)) {
                return true;
            }
            preg_match_all('/<iframe[^>]*\ssrc\s*=\s*["\']?([^"\'\s>]+)/i', $html, $m);
            foreach ($m[1] as $src) {
                if (! CustomHtmlSanitizer::embedAllowed($src)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function render(): View
    {
        $product = Product::withTrashed()->findOrFail($this->productId);
        $disk = Storage::disk(config('hellosquare.media_disk'));

        return view('livewire.admin.products.page-design', [
            'product' => $product,
            'disk' => $disk,
            'parts' => ProductPageOptions::PARTS,
            'shopHidden' => array_keys(array_filter(ProductPageOptions::PARTS, fn ($v, $k) => ! ProductPageOptions::shows($k), ARRAY_FILTER_USE_BOTH)),
        ])->title('Design page: '.$product->name);
    }
}
