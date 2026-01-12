<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @OA\Schema(
 *     schema="ApiKeyWithModels",
 *     title="API Key with Models",
 *     description="API key resource with available models"
 * )
 */
class ApiKeyWithModelsResource extends JsonResource
{
    protected array $availableModels = [];

    /**
     * Create a new resource instance.
     *
     * @param mixed $resource
     * @param array $availableModels
     */
    public function __construct($resource, array $availableModels = [])
    {
        parent::__construct($resource);
        $this->availableModels = $availableModels;
    }

    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     * @return array
     */
    public function toArray(Request $request): array
    {
        // Use passed available models or load from relationship
        $models = !empty($this->availableModels)
            ? collect($this->availableModels)->map(function ($model) {
                return [
                    'id' => $model['model_id'] ?? null,
                    'model_name' => $model['model_info']->name ?? null,
                    'display_name' => $model['model_info']->name ?? null,
                    'is_enabled' => $model['is_enabled'] ?? true,
                ];
            })->toArray()
            : ($this->whenLoaded('modelAccess', function () {
                return $this->modelAccess->map(function ($access) {
                    return [
                        'id' => $access->model->id,
                        'model_name' => $access->model->model_name,
                        'display_name' => $access->model->display_name,
                        'is_enabled' => $access->is_enabled,
                        'last_used_at' => $access->last_used_at?->toISOString(),
                        'usage_count' => $access->usage_count,
                    ];
                });
            }) ?? []);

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
            'is_active' => $this->is_active ?? true,
            'available_models' => $models,
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}
