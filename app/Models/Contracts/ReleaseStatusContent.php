<?php

namespace App\Models\Contracts;

use App\Enums\ReleaseStatusEnum;
use Illuminate\Support\Carbon;

/**
 * A model that carries a release status (see {@see \App\Models\Concerns\HasReleaseStatus}). Exists so code that handles any of them
 * generically, and static analysis, can read and change the status without knowing which model it has.
 */
interface ReleaseStatusContent
{
    public function releaseStatus(): ReleaseStatusEnum;

    public function releasedAt(): ?Carbon;

    /** Set the status (stamping or clearing `released_at`) and save. Does not check the move is allowed: use the transitioner. */
    public function applyReleaseStatus(ReleaseStatusEnum $to): void;
}
