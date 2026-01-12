<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @OA\Schema(
 *     schema="ApiKey",
 *     title="API Key",
 *     description="API key resource"
 * )
 */
class ApiKeyResource extends JsonResource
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
            'id' => $this->id,
            'provider' => [
                'id' => $this->provider->id,
                'name' => $this->provider->name,
                'display_name' => $this->provider->display_name,
            ],
            'key_name' => $this->key_name,
            'key_identifier' => $this->key_identifier,
            'is_valid' => $this->is_valid,
            'is_active' => $this->is_active,
            'last_validated_at' => $this->last_validated_at?->toISOString(),
            'validation_error' => $this->validation_error,
            'usage_count' => $this->usage_count,
            'created_at' => $this->created_at->toISOString(),
            'updated_at' => $this->updated_at->toISOString(),
        ];
    }
}
