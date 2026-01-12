<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @OA\Schema(
 *     schema="ModelInfo",
 *     title="Model Info",
 *     description="Model information resource"
 * )
 */
class ModelInfoResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     * @return array
     */
    public function toArray(Request $request): array
    {
        // This resource is used with UserModelAccess, which has a model relationship
        $model = $this->model;

        return [
            'id' => $model->id ?? $this->id,
            'model_name' => $model->model_name ?? $this->model_name,
            'display_name' => $model->display_name ?? $this->display_name,
            'description' => $model->description ?? $this->description,
            'max_tokens' => $model->max_tokens ?? $this->max_tokens,
            'cost_per_input_token' => $model->cost_per_input_token ?? $this->cost_per_input_token,
            'cost_per_output_token' => $model->cost_per_output_token ?? $this->cost_per_output_token,
            'is_enabled' => $this->is_enabled ?? true,
            'last_used_at' => $this->last_used_at?->toISOString(),
            'usage_count' => $this->usage_count ?? 0,
        ];
    }
}
