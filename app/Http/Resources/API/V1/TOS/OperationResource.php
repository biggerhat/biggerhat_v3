<?php

namespace App\Http\Resources\API\V1\TOS;

use App\Models\TOS\Operation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Operation */
class OperationResource extends JsonResource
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
            'source' => $this->source,
            'flavor' => $this->flavor,
            'additional_setup' => $this->additional_setup,
            'special_rules' => $this->special_rules,
            'victory_conditions' => $this->victory_conditions,
            'image_path' => $this->image_path,
            'sort_order' => $this->sort_order,
        ];
    }
}
