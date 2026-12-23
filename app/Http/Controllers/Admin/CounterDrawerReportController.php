<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\Permission as P;
use App\Domain\Branches\Branches;
use App\Domain\Counter\CashDrawer;
use App\Domain\Counter\Models\CounterDrawer;
use App\Domain\Counter\SellAtCounter;
use App\Domain\Printing\PrintSettings;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** One drawer from opening to closing, on a narrow roll: for the cashier's own drawer, or for staff who see reports. */
class CounterDrawerReportController extends Controller
{
    public function __invoke(Request $request, CounterDrawer $drawer, CashDrawer $drawers): View
    {
        $user = $request->user();
        abort_unless(($drawer->user_id === $user->id && $user->can(P::SellAtCounter->value)) || $user->can(P::ViewReports->value), 403);
        abort_unless($drawer->user_id === $user->id || Branches::allows($user, Branches::find($drawer->branch_id)), 404);
        $drawer->load(['cashier:id,name', 'closer:id,name']);

        return view('admin.counter-drawer', [
            'drawer' => $drawer,
            'totals' => $drawers->totals($drawer),
            'methods' => SellAtCounter::METHODS,
            'shop' => PrintSettings::shop(),
        ]);
    }
}
