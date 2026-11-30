<?php

namespace App\Http\Requests\Campaign;

use App\Models\Campaign\Campaign;
use App\Models\Campaign\CampaignArsenalModel;
use App\Models\Campaign\CampaignCrew;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Give an Arsenal Model an ability from the leader ability advancement table (the Mutagen Injector's red joker, pg 27) — owner-only.
 */
class AddMutagenAbilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        $crew = $this->route('crew');
        $campaign = $this->route('campaign');
        $model = $this->route('model');

        return $crew instanceof CampaignCrew
            && $campaign instanceof Campaign
            && $crew->campaign_id === $campaign->id
            && $model instanceof CampaignArsenalModel
            && $model->campaign_crew_id === $crew->id
            && $this->user()
            && $this->user()->id === $crew->user_id;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'advancement_ability_id' => ['required', 'integer', Rule::exists('advancement_abilities', 'id')],
        ];
    }
}
