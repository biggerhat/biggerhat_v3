<?php

namespace App\Http\Requests\Admin;

use App\Models\Campaign\Campaign;
use App\Models\Campaign\CampaignGame;
use Illuminate\Foundation\Http\FormRequest;

class RemoveCampaignGameRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        /** @var Campaign|null $campaign */
        $campaign = $this->route('campaign');
        /** @var CampaignGame|null $game */
        $game = $this->route('game');

        // the game has to be in this campaign: a mismatched URL must not remove another campaign's game
        return $user !== null
            && ($user->hasRole('super_admin') || $user->can('manage_campaign_games'))
            && $campaign !== null && $game !== null && $game->campaign_id === $campaign->id;
    }

    public function rules(): array
    {
        return [];
    }
}
