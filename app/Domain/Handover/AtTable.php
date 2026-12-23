<?php

namespace App\Domain\Handover;

use App\Domain\Handover\Models\DiningTable;
use App\Domain\ShopTypes\Modules;

/** The table whose QR code this visitor scanned, for a few hours. Kept on the server, never sent by the browser. */
final class AtTable
{
    private const HOURS = 4;

    public static function sit(DiningTable $table): void
    {
        session(['at_table' => ['id' => $table->id, 'until' => now()->addHours(self::HOURS)->getTimestamp()]]);
    }

    public static function leave(): void
    {
        session()->forget('at_table');
    }

    public static function current(): ?DiningTable
    {
        $at = session('at_table');

        return is_array($at) && $at['until'] > now()->getTimestamp() && Modules::on('restaurant')
            ? DiningTable::query()->where('is_active', true)->find($at['id']) : null;
    }
}
