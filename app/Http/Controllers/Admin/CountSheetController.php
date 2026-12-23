<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Branches\Branches;
use App\Domain\Catalog\Models\StockCount;
use App\Domain\Printing\PrintSettings;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** A stock count on paper: the list with empty boxes. It leaves the stock in the system out, so people really count. */
class CountSheetController extends Controller
{
    public function __invoke(Request $request, StockCount $stockCount): View
    {
        abort_unless(Branches::allows($request->user(), Branches::find($stockCount->branch_id)), 404);

        return view('print.count-sheet', [
            'count' => $stockCount,
            'items' => $stockCount->items()->orderBy('name')->orderBy('variant_title')->orderBy('id')->get(['id', 'name', 'variant_title', 'sku']),
            'shop' => PrintSettings::shop(),
        ]);
    }
}
