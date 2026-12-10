<?php

namespace App\Http\Requests\Games;

use App\Enums\BaseSizeEnum;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMarkersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view', $this->route('game')) ?? false;
    }

    /**
     * Markers belong to the player who placed them (`owner` is their slot); only the owner moves or picks one up. A request upserts some and removes some, so two players
     * working at once do not replace each other's markers. Only the marker's id on the table and its kind are sent: its
     * name and base size always come from the markers table.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'upsert' => ['sometimes', 'array', 'max:20'],
            'upsert.*.id' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            // A generic model (a campaign or co-op figure with no card) names no marker: it has a base size, a name and health instead.
            'upsert.*.marker_id' => ['required_without:upsert.*.base_mm', 'nullable', 'integer', 'exists:markers,id'],
            'upsert.*.base_mm' => ['nullable', 'integer', 'in:'.implode(',', array_map(fn (BaseSizeEnum $b) => $b->value, BaseSizeEnum::cases()))],
            'upsert.*.name' => ['nullable', 'string', 'max:40'],
            'upsert.*.health' => ['nullable', 'integer', 'between:0,99'],
            'upsert.*.max_health' => ['nullable', 'integer', 'between:1,99'],
            // 0 is neutral, for a Strategy marker (it may then be turned over to either side)
            'upsert.*.owner' => ['required', 'integer', 'in:0,1,2'],
            // what each player has counted on it (Voting): slot 1 then slot 2
            'upsert.*.counts' => ['sometimes', 'array', 'size:2'],
            'upsert.*.counts.*' => ['integer', 'between:0,99'],
            'upsert.*.x' => ['required', 'numeric', 'between:0,36'],
            'upsert.*.y' => ['required', 'numeric', 'between:0,36'],
            // A counter on the marker (votes, tokens, progress): either player may change it.
            'upsert.*.count' => ['nullable', 'integer', 'between:0,99'],
            'remove' => ['sometimes', 'array', 'max:20'],
            'remove.*' => ['string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
        ];
    }

    public function after(): array
    {
        return [
            function ($validator) {
                if (empty($this->input('upsert')) && empty($this->input('remove'))) {
                    $validator->errors()->add('upsert', 'Nothing to change.');
                }
            },
        ];
    }
}
