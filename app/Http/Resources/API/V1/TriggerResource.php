<?php

namespace App\Http\Resources\API\V1;

use App\Models\Trigger;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Trigger */
class TriggerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'release_status' => $this->releaseStatus()->value,
            'name' => $this->name,
            'slug' => $this->slug,
            'suits' => $this->suits,
            'stone_cost' => $this->stone_cost,
            'description' => $this->description,
            /** What the tabletop acts on (hand size, terrain ignored or created); the text above stays the rule. */
            'effects' => $this->effects,
            'actions' => ActionResource::collection($this->whenLoaded('actions')),
        ];
    }
}
