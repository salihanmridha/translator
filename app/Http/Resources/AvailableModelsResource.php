<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @OA\Schema(
 *     schema="AvailableModelsResponse",
 *     title="Available Models Response",
 *     description="Available models response structure"
 * )
 */
class AvailableModelsResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     * @return array
     */
    public function toArray(Request $request): array
    {
        $providers = is_array($this->resource) ? collect($this->resource) : $this->resource;

        return [
            'providers' => $providers->map(function ($provider) {
                return [
                    'provider_id' => $provider['provider_id'],
                    'provider_name' => $provider['provider_name'],
                    'provider_display_name' => $provider['provider_display_name'],
                    'api_keys' => $provider['api_keys'],
                ];
            })->values()->toArray(),
        ];
    }
}
