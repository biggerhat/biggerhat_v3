<?php

namespace App\Http\Requests\Games\Fate;

class FateCountRequest extends FateRequest
{
    public function rules(): array
    {
        return [
            'n' => ['required', 'integer', 'between:1,20'],
            'of' => ['sometimes', 'integer', 'in:1,2'],
            ...$this->slotRules(),
        ];
    }
}
