<?php

namespace App\Http\Requests\Games;

use Illuminate\Foundation\Http\FormRequest;

class StoreMoveRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view', $this->route('game')) ?? false;
    }

    /**
     * Ask the owner of a model to move it (a trigger or action that moves an opponent's model). Which models may be asked is checked in the controller.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'member_id' => ['required', 'integer'],
            'x' => ['required', 'numeric', 'between:0,36'],
            'y' => ['required', 'numeric', 'between:0,36'],
            'note' => ['nullable', 'string', 'max:120'],
        ];
    }
}
