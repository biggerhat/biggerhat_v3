<?php

namespace App\Events;

use App\Enums\ReleaseStatusEnum;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An item's release status was changed. Listeners (relabelling the crews and games that hold the item) run after the surrounding transaction commits:
 * admin writes are wrapped in one, and a queued listener could otherwise read the old status.
 */
class ReleaseStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly Model $model,
        public readonly ReleaseStatusEnum $from,
        public readonly ReleaseStatusEnum $to,
    ) {}
}
