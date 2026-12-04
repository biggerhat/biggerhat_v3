<?php

namespace App\Http\Resources\API\V1;

use App\Enums\ActionRangeTypeEnum;
use App\Enums\ActionTypeEnum;
use App\Enums\ResistanceTypeEnum;
use App\Models\Action;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Action */
class ActionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $type = ActionTypeEnum::tryFrom($this->type);
        $rangeType = ActionRangeTypeEnum::tryFrom($this->range_type ?? '');
        $resistedBy = ResistanceTypeEnum::tryFrom($this->resisted_by ?? '');

        return [
            'id' => $this->id,
            'release_status' => $this->releaseStatus()->value,
            'game_mode_type' => $this->game_mode_type->value,
            'game_mode_type_label' => $this->game_mode_type->label(),
            'name' => $this->name,
            'slug' => $this->slug,
            'type' => $this->type,
            'type_label' => $type?->label(),
            'is_signature' => $this->is_signature,
            'stone_cost' => $this->stone_cost,
            'range' => $this->range,
            'range_type' => $this->range_type,
            'range_type_label' => $rangeType?->label(),
            'stat' => $this->stat,
            'stat_suits' => $this->stat_suits,
            'stat_modifier' => $this->stat_modifier,
            'resisted_by' => $this->resisted_by,
            'resisted_by_label' => $resistedBy?->label(),
            'target_number' => $this->target_number,
            'target_suits' => $this->target_suits,
            'description' => $this->description,
            /** What the tabletop acts on (hand size, terrain ignored or created); the text above stays the rule. */
            'effects' => $this->effects,
            'damage' => $this->damage,
            'triggers' => TriggerResource::collection($this->whenLoaded('triggers')),
        ];
    }
}
