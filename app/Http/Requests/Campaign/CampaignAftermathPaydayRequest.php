<?php

namespace App\Http\Requests\Campaign;

use App\Traits\Campaign\AuthorizesCampaignAccess;
use Illuminate\Foundation\Http\FormRequest;

class CampaignAftermathPaydayRequest extends FormRequest
{
    use AuthorizesCampaignAccess;

    /**
     * Ownership/policy checks run here so they precede validation (matching the old controller order).
     */
    public function authorize(): bool
    {
        $this->ensureAftermathOwner($this, $this->route('aftermath'));

        return true;
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [
            'vp' => ['required', 'integer', 'min:0', 'max:30'],
            'won' => ['required', 'boolean'],
            // The campaign ratings the Payday form shows (prefilled from the game, and editable because a logged game has no opponent crew to read
            // one from, and a rating can change between logging and the Aftermath). Left out, the game's own numbers are used.
            'crew_cr' => ['nullable', 'integer', 'min:-50', 'max:99'],
            'opponent_cr' => ['nullable', 'integer', 'min:-50', 'max:99'],
            // The scrip the player says they earned, for a table ruling the formula cannot know. Replaces the calculated amount.
            'scrip_override' => ['nullable', 'integer', 'min:0', 'max:99'],
        ];
    }
}
