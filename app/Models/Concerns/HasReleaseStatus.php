<?php

namespace App\Models\Concerns;

use App\Enums\ReleaseStatusEnum;
use App\Models\Scopes\ReleaseStatusScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Release status (Released / Spoiler / Beta) for game content. Adds the cast and the global {@see ReleaseStatusScope}.
 * Needs `release_status` (default 'released') and `released_at` columns.
 *
 * @method static Builder<static> withAllReleaseStatuses()
 *
 * @see docs/plans/release-status.md
 */
trait HasReleaseStatus
{
    public static function bootHasReleaseStatus(): void
    {
        static::addGlobalScope(new ReleaseStatusScope);
    }

    public function initializeHasReleaseStatus(): void
    {
        $this->mergeCasts([
            'release_status' => ReleaseStatusEnum::class,
            'released_at' => 'datetime',
        ]);
    }

    /** A query that sees every status, whoever is asking. For admin screens and jobs that must reach all rows. */
    public static function scopeWithAllReleaseStatuses(Builder $query): Builder
    {
        return $query->withoutGlobalScope(ReleaseStatusScope::class);
    }

    public function scopeReleased(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('release_status'), ReleaseStatusEnum::Released->value);
    }

    /**
     * Released and Spoiler, whoever is asking. For anything cached or shared across people (the command palette, for one): the global
     * scope would otherwise let a tester's Beta rows into a cache everyone reads.
     */
    public function scopeNotBeta(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('release_status'), '!=', ReleaseStatusEnum::Beta->value);
    }

    public function scopeWithReleaseStatus(Builder $query, ReleaseStatusEnum $status): Builder
    {
        return $query->where($this->qualifyColumn('release_status'), $status->value);
    }

    public function releaseStatus(): ReleaseStatusEnum
    {
        return $this->getAttribute('release_status') ?? ReleaseStatusEnum::Released;
    }

    public function releasedAt(): ?Carbon
    {
        return $this->getAttribute('released_at');
    }

    public function applyReleaseStatus(ReleaseStatusEnum $to): void
    {
        $this->setAttribute('release_status', $to);
        $this->setAttribute('released_at', $to === ReleaseStatusEnum::Released ? now() : null);
        $this->save();
    }

    public function isReleased(): bool
    {
        return $this->releaseStatus() === ReleaseStatusEnum::Released;
    }

    public function isSpoiler(): bool
    {
        return $this->releaseStatus() === ReleaseStatusEnum::Spoiler;
    }

    public function isBetaRelease(): bool
    {
        return $this->releaseStatus() === ReleaseStatusEnum::Beta;
    }
}
