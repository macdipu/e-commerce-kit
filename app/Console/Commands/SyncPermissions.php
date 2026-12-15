<?php

namespace App\Console\Commands;

use App\Domain\Access\AccessManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('hellosquare:sync-permissions')]
#[Description('Create any missing permissions and default roles (safe to run any time).')]
class SyncPermissions extends Command
{
    public function handle(AccessManager $access): int
    {
        $access->syncCatalogue();
        $this->components->info('Permissions and roles are up to date.');

        return self::SUCCESS;
    }
}
