<?php

namespace App\Livewire\Admin\ProductImport;

use App\Domain\Catalog\Import\ImportRunner;
use App\Domain\Catalog\Models\ProductImport;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** One product file: what would happen, then its progress and result. */
#[Layout('layouts::admin')]
#[Title('Import products')]
class Show extends Component
{
    /** Rows shown in the preview; the counts are always of the whole file. */
    public const SHOWN = 100;

    #[Locked]
    public int $importId;

    /** draft | active: for new products whose row has no Status. */
    public string $newStatus = 'draft';

    public function mount(ProductImport $import): void
    {
        abort_unless(ImportRunner::mayImport(auth()->user()), 403);
        $this->importId = $import->id;
        $this->newStatus = $import->new_status;
    }

    public function start(ImportRunner $runner): void
    {
        abort_unless(ImportRunner::mayImport(auth()->user()), 403);
        $this->validate(['newStatus' => ['required', 'in:draft,active']]);
        $runner->start(ProductImport::query()->findOrFail($this->importId), $this->newStatus, auth()->user());
    }

    public function discard(): mixed
    {
        abort_unless(ImportRunner::mayImport(auth()->user()), 403);
        ProductImport::query()->whereKey($this->importId)->where('status', ProductImport::PREVIEW)->delete();

        return $this->redirectRoute('admin.products.import', navigate: true);
    }

    public function render(): View
    {
        $import = ProductImport::query()->findOrFail($this->importId);
        $plans = [];
        $counts = ['create' => 0, 'update' => 0, 'same' => 0, 'error' => 0];
        if ($import->status === ProductImport::PREVIEW) {
            $planner = ImportRunner::planner(auth()->user(), $this->newStatus === 'active' ? 'active' : 'draft')->prepare($import->items ?? []);
            foreach ($import->items ?? [] as $item) {
                $plan = $planner->plan($item);
                $counts[$plan['action']]++;
                $plans[$plan['action']][] = ['line' => $plan['line'], 'name' => $plan['name'], 'sku' => $plan['sku'], 'action' => $plan['action'], 'text' => $plan['errors'] ?: $plan['notes']];
            }
        }

        return view('livewire.admin.product-import.show', [
            'import' => $import,
            'counts' => $counts,
            // Mistakes first: those are what staff can put right.
            'plans' => array_slice([...($plans['error'] ?? []), ...($plans['update'] ?? []), ...($plans['create'] ?? []), ...($plans['same'] ?? [])], 0, self::SHOWN),
        ]);
    }
}
