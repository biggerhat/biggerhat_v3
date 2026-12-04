<?php

namespace App\Http\Requests\Admin;

use App\Enums\PermissionEnum;
use App\Enums\ReleaseStatusEnum;
use App\Support\ReleaseStatus\ReleaseContent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Move one item (route: type + id) or several (`items`) to a new release status. */
class ChangeReleaseStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionEnum::ManageReleaseStatus->value);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(ReleaseStatusEnum::class)],
            'note' => ['nullable', 'string', 'max:500'],
            'with_dependencies' => ['sometimes', 'boolean'],
            // Bulk only.
            'items' => ['sometimes', 'array', 'min:1', 'max:200'],
            'items.*.type' => ['required_with:items', Rule::in(ReleaseContent::keys())],
            'items.*.id' => ['required_with:items', 'integer'],
        ];
    }

    public function status(): ReleaseStatusEnum
    {
        return ReleaseStatusEnum::from($this->validated('status'));
    }
}
