<?php

namespace App\Http\Resources\API\V1\TOS;

use App\Models\Package;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Package */
class PackageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'game_system' => $this->game_system?->value,
            'is_preassembled' => $this->is_preassembled,
            'released_at' => $this->released_at?->toDateString(),
            'units' => $this->whenLoaded('tosUnits', fn () => $this->tosUnits->map(fn ($unit) => [
                'id' => $unit->id,
                'name' => $unit->name,
                'slug' => $unit->slug,
                'quantity' => (int) ($unit->pivot->quantity ?? 1),
            ])->values()),
            'store_links' => $this->whenLoaded('storeLinks', fn () => $this->storeLinks->map(fn ($link) => [
                'store_name' => $link->store_name,
                'url' => $link->url,
            ])),
        ];
    }
}
