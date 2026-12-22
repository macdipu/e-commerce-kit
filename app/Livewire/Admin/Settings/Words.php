<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Content\ShopWords;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Settings\SiteSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/** Change any text customers read in the shop, in English and Bangla (ShopWords). */
#[Layout('layouts::admin')]
#[Title('Shop words')]
class Words extends Component
{
    use WithPagination;

    public string $locale = 'en';

    public string $search = '';

    public bool $changedOnly = false;

    /** The original (English) text being changed. */
    #[Locked]
    public ?string $editing = null;

    public string $text = '';

    public function mount(SettingsRepository $settings): void
    {
        $this->authorize(P::ManageContent->value);
        $locale = $settings->get('site.locale') ?: config('app.fallback_locale');
        $this->locale = isset(SiteSettings::LOCALES[$locale]) ? $locale : 'en';
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['locale', 'search', 'changedOnly'], true)) {
            $this->resetPage();
            $this->cancel();
        }
        if (! isset(SiteSettings::LOCALES[$this->locale])) {
            $this->locale = 'en';
        }
    }

    public function edit(string $original): void
    {
        $this->authorize(P::ManageContent->value);
        $all = ShopWords::all($this->locale);
        abort_unless(isset($all[$original]), 404);
        $this->resetValidation();
        $this->editing = $original;
        $this->text = ShopWords::own($this->locale)[$original] ?? $all[$original];
    }

    public function cancel(): void
    {
        $this->reset(['editing', 'text']);
        $this->resetValidation();
    }

    public function save(SettingsRepository $settings, AuditLogger $audit): void
    {
        $this->authorize(P::ManageContent->value);
        $all = ShopWords::all($this->locale);
        abort_unless($this->editing !== null && isset($all[$this->editing]), 404);
        $this->text = trim($this->text);
        $this->validate(['text' => ['required', 'string', 'max:600']]);
        if ($problem = ShopWords::problem($this->editing, $this->text)) {
            $this->addError('text', $problem);

            return;
        }
        $this->store($settings, $audit, $this->editing, $this->text === $all[$this->editing] ? null : $this->text);
        $this->dispatch('hs-toast', message: 'Text saved.');
    }

    public function useOriginal(SettingsRepository $settings, AuditLogger $audit): void
    {
        $this->authorize(P::ManageContent->value);
        if ($this->editing !== null) {
            $this->store($settings, $audit, $this->editing, null);
            $this->dispatch('hs-toast', message: 'The normal text is back.');
        }
    }

    private function store(SettingsRepository $settings, AuditLogger $audit, string $original, ?string $text): void
    {
        $own = ShopWords::own($this->locale);
        $old = $own[$original] ?? null;
        unset($own[$original]);
        if ($text !== null) {
            $own[$original] = $text;
        }
        $settings->set('words.'.$this->locale, $own);
        app('translator')->setLoaded([]); // read again
        $audit->log('shop_words.updated', null, ['text' => $old], ['text' => $text, 'original' => $original, 'language' => $this->locale]);
        $this->cancel();
    }

    public function render(): View
    {
        $own = ShopWords::own($this->locale);
        $term = mb_strtolower(trim($this->search));
        $rows = collect(ShopWords::all($this->locale))
            ->map(fn (string $normal, string $original) => ['original' => $original, 'normal' => $normal, 'own' => $own[$original] ?? null])
            ->when($this->changedOnly, fn ($c) => $c->filter(fn ($r) => $r['own'] !== null))
            ->when($term !== '', fn ($c) => $c->filter(fn ($r) => str_contains(mb_strtolower($r['original'].' '.$r['normal'].' '.$r['own']), $term)))
            ->values();
        $page = $this->getPage();

        return view('livewire.admin.settings.words', [
            'rows' => new LengthAwarePaginator($rows->forPage($page, 25)->values(), $rows->count(), 25, $page),
            'changed' => count($own),
            'locales' => SiteSettings::LOCALES,
        ]);
    }
}
