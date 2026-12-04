<?php

namespace App\Http\Requests\Admin;

use App\Enums\GameModeTypeEnum;
use App\Http\Requests\Admin\Concerns\AcceptsInitialReleaseStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class KeywordRequest extends FormRequest
{
    use AcceptsInitialReleaseStatus;

    /**
     * Route middleware (permission:edit_*) gates access; this request only validates.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...$this->initialReleaseStatusRules(),
            'name' => ['required', 'string', 'max:255'],
            'game_mode_type' => ['required', 'string', Rule::enum(GameModeTypeEnum::class)],
            'description' => ['nullable', 'string'],
        ];
    }
}
