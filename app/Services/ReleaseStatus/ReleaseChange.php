<?php

namespace App\Services\ReleaseStatus;

use App\Enums\ReleaseStatusEnum;
use Illuminate\Database\Eloquent\Model;

/** What happened to one item when its release status was asked to change. */
final class ReleaseChange
{
    public const CHANGED = 'changed';

    public const UNCHANGED = 'unchanged';

    public const REJECTED = 'rejected';

    public const MISSING = 'missing';

    public function __construct(
        public readonly string $outcome,
        public readonly ?Model $model,
        public readonly ?ReleaseStatusEnum $from,
        public readonly ReleaseStatusEnum $to,
        public readonly ?string $reason = null,
    ) {}

    public function changed(): bool
    {
        return $this->outcome === self::CHANGED;
    }
}
