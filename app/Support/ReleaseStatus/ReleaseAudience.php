<?php

namespace App\Support\ReleaseStatus;

use App\Enums\PermissionEnum;
use App\Http\Middleware\EnsureHasAdminPermission;
use App\Models\User;

/**
 * Who is looking, as far as release status goes: whether they may see Beta content. One instance per request/job (a scoped binding),
 * set by the SetReleaseAudience middleware and read by {@see \App\Models\Scopes\ReleaseStatusScope}.
 *
 * Until something restricts it (the console, queue workers, the scheduler, seeders) it is unrestricted, so imports, backfills and image
 * jobs see everything. Every HTTP request restricts it.
 */
class ReleaseAudience
{
    private bool $restricted = false;

    private ?User $user = null;

    private bool $adminArea = false;

    private ?bool $seesBeta = null;

    private bool $seesSpoilers = true;

    /** Restrict to what this viewer may see. A null user is the public. $adminArea lets admins reach Beta rows on admin routes. */
    public function restrictTo(?User $user, bool $adminArea = false, bool $spoilers = true): void
    {
        $this->restricted = true;
        $this->user = $user;
        $this->adminArea = $adminArea;
        $this->seesSpoilers = $spoilers;
        $this->seesBeta = null;
    }

    /** Back to unrestricted (the default outside an HTTP request). */
    public function reset(): void
    {
        $this->restricted = false;
        $this->user = null;
        $this->adminArea = false;
        $this->seesSpoilers = true;
        $this->seesBeta = null;
    }

    /**
     * Run something with no restriction and put the audience back afterwards. For data that is stored and shared (a crew's cached references,
     * its release label), which must not depend on who happened to be asking.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function unrestricted(callable $callback): mixed
    {
        $saved = [$this->restricted, $this->user, $this->adminArea, $this->seesSpoilers, $this->seesBeta];
        $this->reset();

        try {
            return $callback();
        } finally {
            [$this->restricted, $this->user, $this->adminArea, $this->seesSpoilers, $this->seesBeta] = $saved;
        }
    }

    /**
     * Let this request see Beta content whatever the viewer holds. For the people in a game that already uses Beta cards: someone who lost beta
     * access mid-game must still be able to open it, or the game would break under them.
     */
    public function allowBeta(): void
    {
        $this->seesBeta = true;
    }

    public function isRestricted(): bool
    {
        return $this->restricted;
    }

    public function canSeeBeta(): bool
    {
        if (! $this->restricted) {
            return true;
        }

        return $this->seesBeta ??= $this->resolveSeesBeta();
    }

    /**
     * Whether Spoiler content is shown. Always on the site (it is public, just flagged); the public API leaves it out unless the caller asks
     * for it with `include=spoiler`, so a Discord bot never posts one by accident.
     */
    public function canSeeSpoiler(): bool
    {
        return ! $this->restricted || $this->seesSpoilers;
    }

    private function resolveSeesBeta(): bool
    {
        $user = $this->user;
        if ($user === null) {
            return false;
        }

        if ($user->hasRole('super_admin') || $user->can(PermissionEnum::UseBetaContent->value)) {
            return true;
        }

        // Route model binding runs before the admin gate does, so on admin routes anyone who may enter the area may bind a Beta row;
        // the gate itself (and the per-resource edit permissions) still decide whether they get any further.
        return $this->adminArea && $user->hasAnyPermission(EnsureHasAdminPermission::adminEntryPermissions());
    }
}
