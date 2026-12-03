<?php

namespace App\Http\Requests\Admin;

use App\Enums\TokenRemovalTimingEnum;
use App\Http\Requests\Admin\Concerns\AcceptsInitialReleaseStatus;
use App\Models\Character;
use App\Models\Upgrade;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TokenRequest extends FormRequest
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
            'description' => ['nullable', 'string'],
            'removal_timing' => ['nullable', Rule::enum(TokenRemovalTimingEnum::class)],
            'is_general' => ['boolean'],
            'characters' => ['nullable', 'array'],
            'characters.*' => ['string', Rule::exists(Character::class, 'slug')],
            'upgrades' => ['nullable', 'array'],
            'upgrades.*' => ['string', Rule::exists(Upgrade::class, 'slug')],
        ];
    }
}
