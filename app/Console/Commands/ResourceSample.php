<?php

namespace App\Console\Commands;

use App\Domain\Resources\ServerProbe;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Scheduled every five minutes (routes/console.php) for Admin → Resource usage. */
#[Signature('hellosquare:resource-sample {--storage : Also measure now what fills the storage}')]
#[Description('Note server load, memory, disk and waiting jobs; every six hours also what fills the storage.')]
class ResourceSample extends Command
{
    /** Days of history kept. */
    public const KEEP_DAYS = 35;

    public function handle(ServerProbe $probe): int
    {
        DB::table('resource_samples')->insert(['taken_at' => now()] + $probe->sample());

        $storage = $probe->storage();
        if ($this->option('storage') || ! $storage || Carbon::parse($storage['measured_at'])->lt(now()->subHours(6))) {
            $probe->measureStorage();
        }

        return self::SUCCESS;
    }
}
