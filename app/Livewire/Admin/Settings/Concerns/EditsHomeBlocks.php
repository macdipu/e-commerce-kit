<?php

namespace App\Livewire\Admin\Settings\Concerns;

use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\ImageProcessor;
use App\Domain\Content\HomeBlocks;
use App\Domain\Content\HomeLayout;
use App\Domain\Content\ShopLink;
use App\Domain\Media\UploadRules;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/**
 * The "Add your own section" window of Settings → Storefront. Changes stay on the page (and in
 * Preview) until the page is saved, like every other choice there.
 */
trait EditsHomeBlocks
{
    /** @var array<string, array<string, mixed>> own sections by key (HomeBlocks); changed only through the actions below */
    #[Locked]
    public array $blocks = [];

    /** The window: null = closed, 'new', or the key of the section being changed. */
    #[Locked]
    public ?string $blockKey = null;

    public string $blockKind = 'text';

    public string $blockTitle = '';

    public string $blockBody = '';

    public string $blockButton = '';

    public string $blockUrl = '';

    /** @var mixed */
    public $blockPhoto = null;

    /** @var array<int, int|string> */
    public array $blockProducts = [];

    public string $blockSearch = '';

    public function newBlock(): void
    {
        $this->authorize(P::ManageContent->value);
        $this->closeBlock();
        if (count($this->blocks) >= HomeBlocks::MAX) {
            $this->dispatch('hs-toast', message: 'You can have up to '.HomeBlocks::MAX.' sections of your own.');

            return;
        }
        $this->blockKey = 'new';
    }

    public function editBlock(string $key): void
    {
        $this->authorize(P::ManageContent->value);
        $block = $this->blocks[$key] ?? abort(404);
        $this->closeBlock();
        $this->blockKey = $key;
        $this->blockKind = $block['kind'];
        $this->blockTitle = $block['title'];
        $this->blockBody = $block['body'];
        $this->blockButton = $block['button'];
        $this->blockUrl = (string) $block['url'];
        $this->blockProducts = $block['products'];
    }

    public function closeBlock(): void
    {
        $this->reset('blockKey', 'blockKind', 'blockTitle', 'blockBody', 'blockButton', 'blockUrl', 'blockPhoto', 'blockProducts', 'blockSearch');
        $this->resetValidation();
    }

    public function addBlockProduct(int $id): void
    {
        if (count($this->blockProducts) < HomeBlocks::MAX_PRODUCTS && ! in_array($id, $this->blockProducts, false)) {
            $this->blockProducts[] = $id;
        }
        $this->blockSearch = '';
    }

    public function removeBlockProduct(int $id): void
    {
        $this->blockProducts = array_values(array_filter($this->blockProducts, fn ($p) => (int) $p !== $id));
    }

    public function keepBlock(ImageProcessor $images): void
    {
        $this->authorize(P::ManageContent->value);
        abort_if($this->blockKey === null, 422);
        $old = $this->blocks[$this->blockKey] ?? null;
        $this->validate([
            'blockKind' => ['required', 'in:'.implode(',', array_keys(HomeBlocks::KINDS))],
            'blockTitle' => ['nullable', 'string', 'max:'.HomeLayout::TITLE_MAX],
            'blockBody' => ['nullable', 'string', 'max:'.HomeBlocks::BODY_MAX],
            'blockButton' => ['nullable', 'string', 'max:40'],
            'blockUrl' => ['nullable', 'string', 'max:'.ShopLink::MAX],
            'blockPhoto' => UploadRules::photo(),
            'blockProducts' => ['array', 'max:'.HomeBlocks::MAX_PRODUCTS],
            'blockProducts.*' => ['integer'],
        ], [], ['blockTitle' => 'heading', 'blockBody' => 'text', 'blockButton' => 'button text', 'blockUrl' => 'link', 'blockPhoto' => 'photo']);

        $url = ShopLink::clean($this->blockUrl);
        $wrong = match (true) {
            trim($this->blockUrl) !== '' && $url === null => ['blockUrl', ShopLink::HELP],
            $this->blockKind === 'text' && trim($this->blockTitle.$this->blockBody) === '' => ['blockBody', 'Write a heading or some text.'],
            $this->blockKind === 'text' && trim($this->blockButton) !== '' && $url === null => ['blockUrl', 'Where should the button go?'],
            $this->blockKind === 'photo' && ! $this->blockPhoto && empty($old['image']) => ['blockPhoto', 'Choose a photo.'],
            $this->blockKind === 'products' && ! Product::query()->whereIn('id', $this->blockProducts)->exists() => ['blockSearch', 'Choose at least one product.'],
            default => null,
        };
        if ($wrong) {
            $this->addError(...$wrong);

            return;
        }

        $key = $this->blockKey === 'new' ? 'own_'.Str::lower(Str::random(8)) : $this->blockKey;
        $image = $this->blockKind === 'photo' ? ($old['image'] ?? null) : null;
        if ($this->blockKind === 'photo' && $this->blockPhoto) {
            $image = $images->store($this->blockPhoto, 'storefront', ['large' => 1600], 82)['path'];
        }
        $this->blocks = HomeBlocks::sanitize([...$this->blocks, $key => [
            'kind' => $this->blockKind, 'title' => $this->blockTitle, 'body' => $this->blockBody, 'button' => $this->blockButton,
            'url' => $url, 'image' => $image, 'products' => $this->blockProducts, 'on' => $old['on'] ?? true,
        ]]);
        $this->order = HomeLayout::sanitizeOrder($this->order, array_keys($this->blocks));
        $this->closeBlock();
        $this->dispatch('hs-toast', message: 'Added to the list. Press Save to show it on your shop.');
    }

    public function toggleBlock(string $key): void
    {
        $this->authorize(P::ManageContent->value);
        if (isset($this->blocks[$key])) {
            $this->blocks[$key]['on'] = ! $this->blocks[$key]['on'];
        }
    }

    public function removeBlock(string $key): void
    {
        $this->authorize(P::ManageContent->value);
        unset($this->blocks[$key]);
        $this->order = HomeLayout::sanitizeOrder($this->order, array_keys($this->blocks));
        $this->closeBlock();
    }

    /** After saving: photos no longer used by any own section are deleted. @param array<string, array<string, mixed>> $before */
    private function deleteUnusedPhotos(array $before): void
    {
        $gone = array_diff(array_filter(array_column($before, 'image')), array_filter(array_column($this->blocks, 'image')));
        if ($gone) {
            Storage::disk(config('hellosquare.media_disk'))->delete(array_values($gone));
        }
    }

    /** @return array<string, mixed> */
    private function blockWindow(): array
    {
        $picking = $this->blockKey !== null && $this->blockKind === 'products';
        $ids = array_map('intval', array_filter($this->blockProducts, 'is_numeric'));
        $term = trim($this->blockSearch);
        $names = $picking && $ids ? Product::query()->whereIn('id', $ids)->pluck('name', 'id') : collect();

        return [
            'chosenProducts' => collect($ids)->filter(fn ($id) => $names->has($id))->mapWithKeys(fn ($id) => [$id => $names[$id]]),
            'foundProducts' => $picking && mb_strlen($term) >= 2
                ? Product::query()->visible()->where('name', 'like', '%'.addcslashes($term, '%_\\').'%')->whereNotIn('id', $ids)->orderBy('name')->limit(8)->pluck('name', 'id')
                : collect(),
            'blockImage' => ($path = $this->blocks[$this->blockKey]['image'] ?? null) ? Storage::disk(config('hellosquare.media_disk'))->url($path) : null,
        ];
    }
}
