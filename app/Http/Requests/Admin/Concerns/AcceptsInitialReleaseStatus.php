<?php

namespace App\Http\Requests\Admin\Concerns;

use App\Enums\PermissionEnum;
use App\Enums\ReleaseStatusEnum;
use Illuminate\Validation\Rule;

/**
 * Lets a new item start as Beta, Spoiler or Released. Only on a create (`admin.*.store`) and only for someone who may manage release
 * status; for everyone else the field is not validated, so `validated()` drops it and the item is created Released as before.
 * Changing the status of an existing item never goes through the normal update: see ReleaseStatusAdminController.
 */
trait AcceptsInitialReleaseStatus
{
    /** @return array<string, array<int, mixed>> */
    protected function initialReleaseStatusRules(): array
    {
        if (! $this->routeIs('admin.*.store') || ! $this->user()?->can(PermissionEnum::ManageReleaseStatus->value)) {
            return [];
        }

        return ['release_status' => ['sometimes', Rule::enum(ReleaseStatusEnum::class)]];
    }
}
