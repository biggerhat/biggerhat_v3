<?php

namespace App\Http\Resources\API\V1\TOS;

use App\Models\TOS\Deployment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Deployment */
class DeploymentResource extends JsonResource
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
            'suit' => $this->suit,
            'description' => $this->description,
            'image_path' => $this->image_path,
            'sort_order' => $this->sort_order,
        ];
    }
}
