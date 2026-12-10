<?php

namespace App\Listeners;

use App\Events\ReleaseStatusChanged;
use App\Models\Character;
use App\Models\CrewBuild;
use App\Models\Game;
use App\Models\Upgrade;
use Illuminate\Contracts\Queue\ShouldQueue;

/** Crews and games are labelled by what is in them, so when a character or upgrade moves along Beta, Spoiler, Released, the ones holding it are relabelled. */
class RelabelCrewsOnReleaseChange implements ShouldQueue
{
    public function handle(ReleaseStatusChanged $event): void
    {
        if ($event->model instanceof Character || $event->model instanceof Upgrade) {
            CrewBuild::relabelAll();
            Game::relabelAll();
        }
    }
}
