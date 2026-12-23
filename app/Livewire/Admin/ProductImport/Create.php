<?php

namespace App\Livewire\Admin\ProductImport;

use App\Domain\Catalog\Import\ImportException;
use App\Domain\Catalog\Import\ImportRunner;
use App\Domain\Catalog\Models\ProductDetail;
use App\Domain\Catalog\Models\ProductImport;
use App\Support\Export\CsvDownload;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Choose a product file (CSV). It is only read here; the next page shows what would happen. */
#[Layout('layouts::admin')]
#[Title('Import products')]
class Create extends Component
{
    public function mount(): void
    {
        abort_unless(ImportRunner::mayImport(auth()->user()), 403);
    }

    /** The browser reads the file and sends its text (uploads are for photos only). */
    public function read(string $text, string $name, ImportRunner $runner): mixed
    {
        abort_unless(ImportRunner::mayImport(auth()->user()), 403);
        $this->resetErrorBag();
        try {
            $import = $runner->open($text, $name, auth()->user());
        } catch (ImportException $e) {
            $this->addError('file', $e->getMessage());

            return null;
        }

        return $this->redirectRoute('admin.products.import.show', $import->id, navigate: true);
    }

    public function sample(): StreamedResponse
    {
        abort_unless(ImportRunner::mayImport(auth()->user()), 403);
        $details = ProductDetail::query()->ordered()->where('kind', '!=', 'table')->pluck('name')->map(fn ($n) => 'Detail: '.$n)->all();
        $blank = array_fill(0, count($details), '');

        return CsvDownload::make('product-sample', [
            'Name', 'SKU', 'Price', 'Compare-at price', 'Cost price', 'Stock', 'Categories', 'Brand', 'Status', 'Short description', 'Description',
            'Weight (g)', 'Unit', 'Tags', 'Photos', 'Option 1', 'Value 1', 'Option 2', 'Value 2', 'Warranty (months)', ...$details,
        ], [
            ['Example: wooden train', 'TRAIN-01', '1250', '1450', '800', '20', 'Toys > Trains', 'My brand', 'draft', 'One line about it', 'More about it', '600', '1 pc', 'gift; wood', '', '', '', '', '', ''],
            ['Example: T-shirt', 'TS-RED-M', '450', '', '250', '10', 'Clothing', '', 'draft', '', '', '200', '', '', '', 'Colour', 'Red', 'Size', 'M', ''],
            ['Example: T-shirt', 'TS-RED-L', '480', '', '260', '5', '', '', '', '', '', '', '', '', '', 'Colour', 'Red', 'Size', 'L', ''],
        ], fn (array $row) => [...$row, ...$blank]);
    }

    public function render(): View
    {
        return view('livewire.admin.product-import.create', [
            'recent' => ProductImport::query()->with('user:id,name')->latest('id')->limit(5)
                ->get(['id', 'user_id', 'file_name', 'status', 'total', 'created_count', 'updated_count', 'failed_count', 'created_at']),
        ]);
    }
}
