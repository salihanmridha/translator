<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @OA\Schema(
 *     schema="ModelAccess",
 *     title="Model Access",
 *     description="Model access resource"
 * )
 */
class ModelAccessResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     * @return array
     */
    public function toArray(Request $request): array
    {
        return [
            'model_id' => $this->model_id,
            'is_enabled' => $this->is_enabled,
            'last_used_at' => $this->last_used_at?->toISOString(),
            'usage_count' => $this->usage_count,
        ];
    }
}
