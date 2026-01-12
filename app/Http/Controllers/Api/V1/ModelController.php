<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\UserApiKey;
use App\Models\UserModelAccess;
use App\Models\AIModel;
use App\Http\Resources\AvailableModelsResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

class ModelController extends BaseApiController
{
    #[OA\Get(
        path: "/api/v1/models/available",
        summary: "Get all available models for user",
        tags: ["Models"],
        security: [["sanctum" => []]],
        responses: [
            new OA\Response(
                response: 200,
                description: "Available models",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "success", type: "boolean", example: true),
                        new OA\Property(property: "data", ref: "#/components/schemas/AvailableModelsResponse")
                    ]
                )
            ),
            new OA\Response(response: 401, description: "Unauthorized")
        ]
    )]
    public function available(Request $request)
    {
        $userId = $request->user()->id;

        $providers = DB::table('ai_providers')
            ->join('user_api_keys', function ($join) use ($userId) {
                $join->on('ai_providers.id', '=', 'user_api_keys.provider_id')
                    ->where('user_api_keys.user_id', $userId)
                    ->where('user_api_keys.is_valid', true)
                    ->where('user_api_keys.is_active', true);
            })
            ->join('user_model_access', function ($join) {
                $join->on('user_api_keys.id', '=', 'user_model_access.user_api_key_id')
                    ->where('user_model_access.is_enabled', true);
            })
            ->join('ai_models', function ($join) {
                $join->on('user_model_access.model_id', '=', 'ai_models.id')
                    ->where('ai_models.is_active', true);
            })
            ->select([
                'ai_providers.id as provider_id',
                'ai_providers.name as provider_name',
                'ai_providers.display_name as provider_display_name',
                'user_api_keys.id as api_key_id',
                'user_api_keys.key_name as api_key_name',
                'user_api_keys.key_identifier as api_key_identifier',
                'ai_models.id as model_id',
                'ai_models.model_name',
                'ai_models.display_name',
                'ai_models.description',
                'ai_models.max_tokens',
                'ai_models.cost_per_input_token',
                'ai_models.cost_per_output_token',
                'user_model_access.last_used_at',
                'user_model_access.usage_count as model_usage_count',
            ])
            ->orderBy('ai_providers.name')
            ->orderBy('user_api_keys.key_name')
            ->orderBy('ai_models.display_name')
            ->get()
            ->groupBy('provider_id')
            ->map(function ($providerGroup) {
                $apiKeys = $providerGroup->groupBy('api_key_id');

                return [
                    'provider_id' => $providerGroup->first()->provider_id,
                    'provider_name' => $providerGroup->first()->provider_name,
                    'provider_display_name' => $providerGroup->first()->provider_display_name,
                    'api_keys' => $apiKeys->map(function ($keyGroup) {
                        $firstKey = $keyGroup->first();

                        return [
                            'key_id' => $firstKey->api_key_id,
                            'key_name' => $firstKey->api_key_name,
                            'key_identifier' => $firstKey->api_key_identifier,
                            'models' => $keyGroup->map(function ($model) {
                                return [
                                    'model_id' => $model->model_id,
                                    'model_name' => $model->model_name,
                                    'display_name' => $model->display_name,
                                    'description' => $model->description,
                                    'max_tokens' => $model->max_tokens,
                                    'cost_per_input_token' => $model->cost_per_input_token,
                                    'cost_per_output_token' => $model->cost_per_output_token,
                                    'is_enabled' => true,
                                    'last_used_at' => $model->last_used_at ? \Carbon\Carbon::parse($model->last_used_at)->toISOString() : null,
                                    'usage_count' => $model->model_usage_count,
                                ];
                            })->values()->toArray(),
                        ];
                    })->values()->toArray(),
                ];
            })->values()->toArray();

        return $this->success(new AvailableModelsResource($providers));
    }
}
