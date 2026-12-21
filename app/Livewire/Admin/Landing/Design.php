<?php

namespace App\Livewire\Admin\Landing;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Services\ImageProcessor;
use App\Domain\Landing\Design\DesignChecker;
use App\Domain\Landing\Design\DesignPrompt;
use App\Domain\Landing\Design\DesignRenderer;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Landing\Models\LandingPageDesign;
use App\Domain\Media\UploadRules;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * "Design with your own AI": the owner copies a short prompt into their own AI assistant,
 * brings back the HTML file it wrote, we check and clean it, the owner puts real photos
 * into the photo places the design left open, previews, and publishes.
 */
#[Layout('layouts::admin')]
#[Title('Design with your own AI')]
class Design extends Component
{
    use WithFileUploads;

    public const MAX_PHOTOS_PER_PLACE = 12;

    public LandingPage $page;

    /** prompt | file | photos | preview */
    public string $step = 'prompt';

    public int $productPhotos = 4;

    public int $colourPhotos = 0;

    public int $reviewPhotos = 3;

    public bool $hasVideo = false;

    public string $videoUrl = '';

    /** The HTML of the page: pasted, or read from the chosen file by the browser. */
    public string $code = '';

    /** @var list<string> problems of the last check that must be fixed */
    public array $problems = [];

    /** @var list<string> things changed or worth knowing from the last check */
    public array $notes = [];

    public string $fixMessage = '';

    public bool $checked = false;

    /** Photos being uploaded for one photo place. */
    public $photoUploads = [];

    public string $photoTarget = '';

    public function mount(LandingPage $landingPage): void
    {
        $this->authorize(P::ManageLandingPages->value);
        $this->page = $landingPage;
        $design = $landingPage->design;
        $answers = $design ? (array) $design->answers : [];
        $this->productPhotos = (int) ($answers['product_photos'] ?? 4);
        $this->colourPhotos = (int) ($answers['colour_photos'] ?? 0);
        $this->reviewPhotos = (int) ($answers['review_photos'] ?? 3);
        $this->hasVideo = (bool) ($answers['has_video'] ?? false);
        $this->videoUrl = $design ? (string) $design->video_url : '';
        if ($design?->isReady()) {
            $this->step = $design->emptySlots() === [] ? 'preview' : 'photos';
        } elseif ($design?->wasAltered()) {
            $this->step = 'file';
        }
    }

    public function go(string $step): void
    {
        $ready = (bool) $this->page->design?->isReady();
        if (in_array($step, ['prompt', 'file'], true) || ($ready && in_array($step, ['photos', 'preview'], true))) {
            $this->step = $step;
        }
    }

    /** Remember the answers (they shape the prompt) and move on to bringing the file. */
    public function saveAnswers(): void
    {
        $this->authorize(P::ManageLandingPages->value);
        $this->validate($this->answerRules(), [], ['productPhotos' => 'product photos', 'colourPhotos' => 'colour photos', 'reviewPhotos' => 'review screenshots']);
        $this->design()->update(['answers' => $this->answers()]);
        $this->step = 'file';
    }

    /** The "trial run": check the file, and save it as this page's design when nothing must be fixed. */
    public function check(): void
    {
        $this->authorize(P::ManageLandingPages->value);
        $this->resetErrorBag();
        if (trim($this->code) === '') {
            $this->addError('code', 'Upload the HTML file, or paste its code here.');

            return;
        }
        // A check is real work for the server: a person needs a few a minute, not hundreds.
        $key = 'landing-design-check:'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, 20)) {
            $this->addError('code', 'Too many checks in a short time. Wait a minute and try again.');

            return;
        }
        RateLimiter::hit($key, 60);
        $report = DesignChecker::check($this->code);
        $this->problems = $report->errors;
        $this->notes = $report->notes;
        $this->fixMessage = $report->ok() ? '' : $report->fixMessage();
        $this->checked = true;
        if (! $report->ok()) {
            return;
        }

        $design = $this->design();
        // Photos already chosen stay with photo places that kept their name.
        $names = array_column($report->slots, 'name');
        $design->update([
            'html' => $report->html,
            'css' => $report->css,
            'signature' => LandingPageDesign::sign($report->html, $report->css),
            'slots' => $report->slots,
            'photos' => array_intersect_key((array) $design->photos, array_flip($names)),
        ]);
        $this->page->unsetRelation('design');
        app(AuditLogger::class)->log('landing.design_saved', $this->page, [], ['photo_places' => count($names)]);
        $this->code = '';
        $this->dispatch('hs-toast', message: 'Design saved. Now add your photos.');
    }

    public function startPhotos(string $slot): void
    {
        $this->photoTarget = $this->slot($slot) ? $slot : '';
    }

    public function updatedPhotoUploads(ImageProcessor $images): void
    {
        $this->authorize(P::ManageLandingPages->value);
        $slot = $this->slot($this->photoTarget);
        if (! $slot) {
            $this->reset('photoUploads', 'photoTarget');

            return;
        }
        $uploads = is_array($this->photoUploads) ? $this->photoUploads : [$this->photoUploads];
        $this->photoUploads = $uploads;
        [$list, $each] = UploadRules::photos(self::MAX_PHOTOS_PER_PLACE);
        $this->validate(['photoUploads' => $list, 'photoUploads.*' => $each], UploadRules::messages('photoUploads.*'));

        $design = $this->design();
        $current = $slot['kind'] === 'photos' ? $design->photosFor($slot['name']) : [];
        foreach ($uploads as $upload) {
            $current[] = $images->store($upload, 'landing', ['large' => 1600, 'card' => 800])['path'];
        }
        $this->putPhotos($design, $slot, $current);
        $this->reset('photoUploads', 'photoTarget');
    }

    /** Use a photo of a product sold on this page. */
    public function useProductPhoto(string $slotName, int $imageId): void
    {
        $this->authorize(P::ManageLandingPages->value);
        $slot = $this->slot($slotName);
        $this->page->loadMissing('products.product.images');
        $owned = $this->page->products->flatMap(fn ($lp) => $lp->product->images ?? [])->contains('id', $imageId);
        if (! $slot || ! $owned) {
            return;
        }
        $design = $this->design();
        $current = $slot['kind'] === 'photos' ? $design->photosFor($slot['name']) : [];
        if (! in_array('p:'.$imageId, $current, true)) {
            $current[] = 'p:'.$imageId;
        }
        $this->putPhotos($design, $slot, $current);
    }

    public function removePhoto(string $slotName, int $index): void
    {
        $this->authorize(P::ManageLandingPages->value);
        if (! $slot = $this->slot($slotName)) {
            return;
        }
        $design = $this->design();
        $current = $design->photosFor($slot['name']);
        unset($current[$index]);
        $this->putPhotos($design, $slot, array_values($current));
    }

    public function saveVideo(): void
    {
        $this->authorize(P::ManageLandingPages->value);
        $this->videoUrl = trim($this->videoUrl);
        if ($this->videoUrl !== '' && DesignRenderer::youtubeId($this->videoUrl) === null) {
            $this->addError('videoUrl', 'Paste a YouTube video link, e.g. https://www.youtube.com/watch?v=…');

            return;
        }
        $this->resetErrorBag('videoUrl');
        $this->design()->update(['video_url' => $this->videoUrl !== '' ? $this->videoUrl : null]);
        $this->dispatch('hs-toast', message: 'Video saved.');
    }

    public function publish(AuditLogger $audit): void
    {
        $this->authorize(P::ManageLandingPages->value);
        if (! $this->page->design?->isReady()) {
            return;
        }
        if ($this->page->products()->doesntExist()) {
            $this->addError('publish', 'Choose the product this page sells first (Page settings → Products).');

            return;
        }
        $this->page->update(['status' => 'active']);
        $audit->log('landing.published', $this->page, [], ['own_design' => true]);
        $this->dispatch('hs-toast', message: 'The page is live.');
    }

    public function unpublish(AuditLogger $audit): void
    {
        $this->authorize(P::ManageLandingPages->value);
        $this->page->update(['status' => 'draft']);
        $audit->log('landing.unpublished', $this->page);
        $this->dispatch('hs-toast', message: 'The page is hidden from visitors.');
    }

    /** Go back to a page made of blocks. The design file and its photo choices are removed. */
    public function removeDesign(AuditLogger $audit): void
    {
        $this->authorize(P::ManageLandingPages->value);
        $this->page->design()->delete();
        $audit->log('landing.design_removed', $this->page);
        $this->redirectRoute('admin.landing.edit', ['landingPage' => $this->page->id], navigate: true);
    }

    public function render(): View
    {
        $this->page->unsetRelation('design');
        $this->page->load(['design', 'products.product.images', 'products.variant']);
        $design = $this->page->design;

        return view('livewire.admin.landing.design', [
            'design' => $design,
            'ready' => (bool) $design?->isReady(),
            'prompt' => DesignPrompt::build($this->page, $this->answers()),
            'places' => $design ? collect((array) $design->slots)->map(fn (array $slot) => $slot + [
                'chosen' => $design->photosFor($slot['name']),
                'urls' => DesignRenderer::urls($design->photosFor($slot['name']), $this->page),
            ])->all() : [],
            'productPhotoChoices' => $this->page->products->flatMap(fn ($lp) => $lp->product->images ?? [])->unique('id')->take(24)->values(),
            'needsVideo' => $design && str_contains((string) $design->html, 'data-video'),
            'changed' => (bool) $design?->wasAltered(),
            'emptyCount' => $design ? count($design->emptySlots()) : 0,
            'previewUrl' => route('landing.show', ['landingPage' => $this->page->slug, 'slots' => 1]),
        ]);
    }

    /** @return array<string, list<string>> */
    private function answerRules(): array
    {
        return [
            'productPhotos' => ['required', 'integer', 'min:0', 'max:30'],
            'colourPhotos' => ['required', 'integer', 'min:0', 'max:30'],
            'reviewPhotos' => ['required', 'integer', 'min:0', 'max:30'],
            'hasVideo' => ['boolean'],
        ];
    }

    /** @return array<string, mixed> */
    private function answers(): array
    {
        $clamp = fn ($n) => max(0, min(30, (int) $n));

        return [
            'product_photos' => $clamp($this->productPhotos),
            'colour_photos' => $clamp($this->colourPhotos),
            'review_photos' => $clamp($this->reviewPhotos),
            'has_video' => $this->hasVideo,
        ];
    }

    private function design(): LandingPageDesign
    {
        return LandingPageDesign::query()->firstOrCreate(['landing_page_id' => $this->page->id]);
    }

    /** A photo place of the saved design, by name. @return array{name: string, kind: string, shape: string, show: string, note: string}|null */
    private function slot(string $name): ?array
    {
        $design = LandingPageDesign::query()->where('landing_page_id', $this->page->id)->first();

        return collect($design ? (array) $design->slots : [])->firstWhere('name', $name);
    }

    /**
     * @param  array{name: string, kind: string, shape: string, show: string, note: string}  $slot
     * @param  list<string>  $photos
     */
    private function putPhotos(LandingPageDesign $design, array $slot, array $photos): void
    {
        $photos = array_slice($photos, $slot['kind'] === 'photos' ? 0 : -1, $slot['kind'] === 'photos' ? self::MAX_PHOTOS_PER_PLACE : 1);
        $all = (array) $design->photos;
        if ($photos === []) {
            unset($all[$slot['name']]);
        } else {
            $all[$slot['name']] = $photos;
        }
        $design->update(['photos' => $all]);
    }
}
