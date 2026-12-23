<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Handover\AtTable;
use App\Domain\Handover\Models\DiningTable;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

/** The QR code on a table opens the shop with that table remembered. */
class TableController extends Controller
{
    public function sit(string $token): RedirectResponse
    {
        AtTable::sit(DiningTable::query()->where('token', $token)->where('is_active', true)->firstOrFail());

        return redirect()->route('shop');
    }

    public function leave(): RedirectResponse
    {
        AtTable::leave();

        return redirect()->back(fallback: route('home'));
    }
}
