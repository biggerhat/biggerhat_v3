<?php

namespace App\Enums;

use App\Interfaces\HasDefaultEnumMethods;
use App\Traits\UsesEnumLabels;
use App\Traits\UsesEnumSelectOptions;

/**
 * Where a piece of game content stands on being public (characters, miniatures, keywords, abilities, actions, triggers, upgrades, tokens, markers).
 *
 *  - Released: normal content. Everyone sees and plays it.
 *  - Spoiler: officially revealed but not out yet. Everyone sees and plays it, always flagged so others know right away.
 *  - Beta: playtest content. Only people holding `use_beta_content` see or play it.
 *
 * Content only moves forward (Beta → Spoiler → Released, or Beta → Released). Pulling a Released item back is a separate,
 * super-admin-only "withdraw" (see {@see self::canWithdrawTo()}), because released content is already in saved crews and games.
 *
 * @see docs/plans/release-status.md
 */
enum ReleaseStatusEnum: string implements HasDefaultEnumMethods
{
    use UsesEnumLabels;
    use UsesEnumSelectOptions;

    case Released = 'released';
    case Spoiler = 'spoiler';
    case Beta = 'beta';

    public function label(): string
    {
        return match ($this) {
            self::Released => 'Released',
            self::Spoiler => 'Spoiler',
            self::Beta => 'Beta',
        };
    }

    /** How released it is: Beta < Spoiler < Released. A crew takes the lowest rank among its models. */
    public function rank(): int
    {
        return match ($this) {
            self::Beta => 0,
            self::Spoiler => 1,
            self::Released => 2,
        };
    }

    /** True when the item carries a badge (anything that is not plain Released content). */
    public function isFlagged(): bool
    {
        return $this !== self::Released;
    }

    /** True when only people holding `use_beta_content` may see it. */
    public function isRestricted(): bool
    {
        return $this === self::Beta;
    }

    /**
     * The forward moves from here.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Beta => [self::Spoiler, self::Released],
            self::Spoiler => [self::Released],
            self::Released => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    /** The one backward move: a super admin may pull a Released item back to Beta (with a reason, logged by the caller). */
    public function canWithdrawTo(self $to): bool
    {
        return $this === self::Released && $to === self::Beta;
    }

    /** The least released of the given statuses (Released for an empty list). */
    public static function leastReleased(iterable $statuses): self
    {
        $least = self::Released;
        foreach ($statuses as $status) {
            $status = $status instanceof self ? $status : self::from($status);
            if ($status->rank() < $least->rank()) {
                $least = $status;
            }
        }

        return $least;
    }
}
