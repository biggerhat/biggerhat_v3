<?php

namespace App\Http\Requests\Games;

use Illuminate\Foundation\Http\FormRequest;

class RespondMoveRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view', $this->route('game')) ?? false;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'accept' => ['required', 'boolean'],
        ];
    }
}
