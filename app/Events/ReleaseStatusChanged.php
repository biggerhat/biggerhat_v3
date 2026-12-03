<?php

namespace App\Events;

use App\Enums\ReleaseStatusEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;

/** An item's release status was changed. Later PRs listen for it (relabelling crews that contain the item, for example). */
class ReleaseStatusChanged
{
    use Dispatchable;

    public function __construct(
        public readonly Model $model,
        public readonly ReleaseStatusEnum $from,
        public readonly ReleaseStatusEnum $to,
    ) {}
}
