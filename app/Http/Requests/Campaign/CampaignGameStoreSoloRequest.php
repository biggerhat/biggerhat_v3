<?php

namespace App\Http\Requests\Campaign;

use App\Traits\Campaign\AuthorizesCampaignAccess;
use Illuminate\Foundation\Http\FormRequest;

class CampaignGameStoreSoloRequest extends FormRequest
{
    use AuthorizesCampaignAccess;

    /**
     * Ownership/policy checks run here so they precede validation (matching the old controller order).
     */
    public function authorize(): bool
    {
        $this->ensureCampaignMember($this, $this->route('campaign'));

        return true;
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:255'],
            // Player's own scoring + scheme/strategy progress.
            'vp_self' => ['required', 'integer', 'min:0', 'max:20'],
            'schemes_completed' => ['required', 'integer', 'min:0', 'max:3'],
            // Opponent VP is optional (some scenarios are co-op-like). Default 0.
            'vp_opponent' => ['nullable', 'integer', 'min:0', 'max:20'],
            'won' => ['required', 'boolean'],
            // The opposing crew's campaign rating (a logged game has no opposing crew to read it from). It feeds the Payday scrip: the lower-rated
            // crew earns the difference. Left out it is 0, which means no difference to claim.
            'opponent_cr' => ['nullable', 'integer', 'min:-50', 'max:99'],
            'withdrew' => ['sometimes', 'boolean'],
            // Turn is only meaningful when the player withdrew; reject the
            // inconsistent combo so downstream consumers can trust the row.
            'withdrew_turn' => ['nullable', 'required_if:withdrew,true', 'integer', 'min:1', 'max:10'],

        ];
    }
}
