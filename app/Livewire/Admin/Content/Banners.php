<?php

namespace App\Livewire\Admin\Content;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Services\ImageProcessor;
use App\Domain\Content\Models\Banner;
use App\Domain\Media\UploadRules;
use App\Domain\Settings\SettingsRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * Home page banners, one tab per placement, plus the announcement bar shown
 * above the shop header (settings storefront.announcement / _link / _enabled).
 */
#[Layout('layouts::admin')]
#[Title('Banners')]
class Banners extends Component
{
    use WithFileUploads;
    use WithPagination;

    /** Links inside the shop ("/…") or to http(s) sites only — never javascript: or data:. */
    public const LINK_RULE = 'regex:#^(/(?!/)|https?://)#i';

    #[Url(as: 'tab', except: 'home_hero')]
    public string $tab = 'home_hero';

    public bool $editing = false;

    #[Locked]
    public ?int $bannerId = null;

    public string $placement = 'home_hero';

    public string $title = '';

    public string $subtitle = '';

    public string $buttonText = '';

    public string $link = '';

    public int $position = 0;

    public bool $isActive = true;

    public string $startsAt = '';

    public string $endsAt = '';

    /** @var mixed */
    public $image = null;

    public string $announcement = '';

    public string $announcementLink = '';

    public bool $announcementOn = true;

    public function mount(SettingsRepository $settings): void
    {
        $this->authorize(P::ManageContent->value);
        if (! $this->validTab($this->tab)) {
            $this->tab = 'home_hero';
        }
        $this->announcement = (string) $settings->get('storefront.announcement', '');
        $this->announcementLink = (string) $settings->get('storefront.announcement_link', '');
        $this->announcementOn = (bool) $settings->get('storefront.announcement_enabled', true);
    }

    public function updatedTab(string $value): void
    {
        if (! $this->validTab($value)) {
            $this->tab = 'home_hero';
        }
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorize(P::ManageContent->value);
        $this->resetForm();
        $this->placement = isset(Banner::PLACEMENTS[$this->tab]) ? $this->tab : 'home_hero';
        $this->position = (int) Banner::query()->where('placement', $this->placement)->max('position') + 1;
        $this->editing = true;
    }

    public function edit(int $id): void
    {
        $this->authorize(P::ManageContent->value);
        $b = Banner::query()->findOrFail($id);
        $this->resetForm();
        $this->bannerId = $b->id;
        $this->placement = $b->placement;
        $this->title = (string) $b->title;
        $this->subtitle = (string) $b->subtitle;
        $this->buttonText = (string) $b->button_text;
        $this->link = (string) $b->link;
        $this->position = (int) $b->position;
        $this->isActive = (bool) $b->is_active;
        $this->startsAt = $b->starts_at?->format('Y-m-d\TH:i') ?? '';
        $this->endsAt = $b->ends_at?->format('Y-m-d\TH:i') ?? '';
        $this->editing = true;
    }

    public function save(ImageProcessor $images, AuditLogger $audit): void
    {
        $this->authorize(P::ManageContent->value);
        $data = $this->validate([
            'placement' => ['required', Rule::in(array_keys(Banner::PLACEMENTS))],
            'title' => ['nullable', 'string', 'max:150'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'buttonText' => ['nullable', 'string', 'max:40'],
            'link' => ['nullable', 'string', 'max:500', self::LINK_RULE],
            'position' => ['integer', 'min:0', 'max:999'],
            'isActive' => ['boolean'],
            'startsAt' => ['nullable', 'date'],
            'endsAt' => ['nullable', 'date', 'after:startsAt'],
            'image' => UploadRules::photo(required: ! $this->bannerId),
        ], ['link.regex' => 'Use a link that starts with / (inside your shop) or https://']);

        $banner = $this->bannerId ? Banner::query()->findOrFail($this->bannerId) : new Banner;
        $banner->fill([
            'placement' => $data['placement'],
            'title' => $data['title'] ?: null,
            'subtitle' => $data['subtitle'] ?: null,
            'button_text' => $data['buttonText'] ?: null,
            'link' => $data['link'] ?: null,
            'position' => $data['position'],
            'is_active' => $data['isActive'],
            'starts_at' => $data['startsAt'] ? Carbon::parse($data['startsAt']) : null,
            'ends_at' => $data['endsAt'] ? Carbon::parse($data['endsAt']) : null,
        ]);

        if ($this->image) {
            $old = $banner->exists ? array_merge([$banner->image_path], array_values($banner->image_sizes ?? [])) : [];
            $stored = $images->store($this->image, 'banners', Banner::SIZES, 82);
            $banner->forceFill(['image_path' => $stored['path'], 'image_sizes' => $stored['sizes'], 'width' => $stored['width'], 'height' => $stored['height']]);
            if ($old) {
                Storage::disk(config('hellosquare.media_disk'))->delete(array_unique($old));
            }
        }
        $banner->save();

        $audit->log($this->bannerId ? 'banner.updated' : 'banner.created', $banner);
        $this->tab = $banner->placement;
        $this->resetForm();
        $this->dispatch('hs-toast', message: 'Banner saved.');
    }

    /** The on/off switch on a banner card. */
    public function toggle(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::ManageContent->value);
        $banner = Banner::query()->findOrFail($id);
        $banner->update(['is_active' => ! $banner->is_active]);
        $audit->log('banner.toggled', $banner, [], ['is_active' => $banner->is_active]);
    }

    public function delete(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::ManageContent->value);
        $banner = Banner::query()->findOrFail($id);
        Storage::disk(config('hellosquare.media_disk'))->delete(array_unique(array_merge([$banner->image_path], array_values($banner->image_sizes ?? []))));
        $audit->log('banner.deleted', $banner, ['title' => $banner->title]);
        $banner->delete();
        if ($this->bannerId === $id) {
            $this->resetForm();
        }
        $this->dispatch('hs-toast', message: 'Banner deleted.');
    }

    public function saveAnnouncement(SettingsRepository $settings, AuditLogger $audit): void
    {
        $this->authorize(P::ManageContent->value);
        $this->announcement = trim($this->announcement);
        $this->announcementLink = trim($this->announcementLink);
        $this->validate([
            'announcement' => [$this->announcementOn ? 'required' : 'nullable', 'string', 'max:200'],
            'announcementLink' => ['nullable', 'string', 'max:500', self::LINK_RULE],
            'announcementOn' => ['boolean'],
        ], [
            'announcement.required' => 'Write a message, or turn the bar off.',
            'announcementLink.regex' => 'Use a link that starts with / (inside your shop) or https://',
        ]);

        $settings->set('storefront.announcement', $this->announcement !== '' ? $this->announcement : null);
        $settings->set('storefront.announcement_link', $this->announcementLink !== '' ? $this->announcementLink : null);
        $settings->set('storefront.announcement_enabled', $this->announcementOn);

        $audit->log('settings.announcement_updated', null, [], ['enabled' => $this->announcementOn, 'message' => $this->announcement, 'link' => $this->announcementLink]);
        $this->dispatch('hs-toast', message: $this->announcementOn ? 'Announcement bar saved. It shows above your shop header.' : 'Announcement bar saved and hidden.');
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    private function validTab(string $tab): bool
    {
        return isset(Banner::PLACEMENTS[$tab]) || $tab === 'announcement';
    }

    private function resetForm(): void
    {
        $this->reset('editing', 'bannerId', 'placement', 'title', 'subtitle', 'buttonText', 'link', 'position', 'isActive', 'startsAt', 'endsAt', 'image');
        $this->resetValidation();
    }

    public function render(): View
    {
        // One page of the open tab at a time; the tab counts come from one small query.
        return view('livewire.admin.content.banners', [
            'banners' => Banner::query()->where('placement', $this->tab)->orderBy('position')->orderBy('id')->paginate(12),
            'counts' => Banner::query()->selectRaw('placement, COUNT(*) as n')->groupBy('placement')->pluck('n', 'placement'),
        ]);
    }
}
