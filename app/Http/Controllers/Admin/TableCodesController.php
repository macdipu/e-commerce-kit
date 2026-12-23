<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Handover\Models\DiningTable;
use App\Domain\Printing\PrintSettings;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/** The QR codes of all tables on A4, six a page, to cut out. */
class TableCodesController extends Controller
{
    public function __invoke(): View
    {
        return view('print.table-codes', [
            'tables' => DiningTable::query()->where('is_active', true)->orderBy('id')->get(),
            'shop' => PrintSettings::shop(),
        ]);
    }
}
