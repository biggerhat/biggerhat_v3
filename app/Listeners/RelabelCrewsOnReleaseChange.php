<?php

namespace App\Listeners;

use App\Events\ReleaseStatusChanged;
use App\Models\Character;
use App\Models\CrewBuild;
use App\Models\Upgrade;
use Illuminate\Contracts\Queue\ShouldQueue;

/** A crew is labelled by what is in it, so when a character or upgrade moves along Beta, Spoiler, Released, the crews holding it are relabelled. */
class RelabelCrewsOnReleaseChange implements ShouldQueue
{
    public function handle(ReleaseStatusChanged $event): void
    {
        if ($event->model instanceof Character || $event->model instanceof Upgrade) {
            CrewBuild::relabelAll();
        }
    }
}
