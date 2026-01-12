<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Api\V1\StoreApiKeyRequest;
use App\Http\Requests\Api\V1\UpdateApiKeyRequest;
use App\Http\Requests\Api\V1\UpdateModelAccessRequest;
use App\Models\UserApiKey;
use App\Models\UserModelAccess;
use App\Models\AIModel;
use App\Services\AI\Validation\ValidationOrchestrator;
use App\Http\Resources\ApiKeyWithModelsResource;
use App\Http\Resources\ApiKeyResource;
use App\Http\Resources\ModelInfoResource;
use App\Http\Resources\ModelAccessResource;
use App\Http\Resources\ApiKeyListItemResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: "ApiKeyListItem",
    description: "API key list item",
    properties: [
        new OA\Property(property: "id", type: "integer", example: 123),
        new OA\Property(property: "provider", ref: "#/components/schemas/Provider"),
        new OA\Property(property: "key_name", type: "string", example: "My OpenAI Key"),
        new OA\Property(property: "key_identifier", type: "string", example: "sk-****abcd"),
        new OA\Property(property: "is_valid", type: "boolean", example: true),
        new OA\Property(property: "is_active", type: "boolean", example: true),
        new OA\Property(property: "enabled_models_count", type: "integer", example: 3),
        new OA\Property(property: "usage_count", type: "integer", example: 25),
        new OA\Property(property: "created_at", type: "string", format: "date-time", example: "2026-01-11T13:45:00Z")
    ]
)]
#[OA\Schema(
    schema: "PaginationMeta",
    description: "Pagination metadata",
    properties: [
        new OA\Property(property: "current_page", type: "integer", example: 1),
        new OA\Property(property: "last_page", type: "integer", example: 5),
        new OA\Property(property: "per_page", type: "integer", example: 15),
        new OA\Property(property: "total", type: "integer", example: 67),
        new OA\Property(property: "from", type: "integer", example: 1),
        new OA\Property(property: "to", type: "integer", example: 15)
    ]
)]
#[OA\Schema(
    schema: "ApiKeyWithModels",
    description: "API key with available models",
    properties: [
        new OA\Property(property: "id", type: "integer", example: 123),
        new OA\Property(property: "provider", ref: "#/components/schemas/Provider"),
        new OA\Property(property: "key_name", type: "string", example: "My OpenAI Key"),
        new OA\Property(property: "key_identifier", type: "string", example: "sk-****abcd"),
        new OA\Property(property: "is_valid", type: "boolean", example: true),
        new OA\Property(property: "is_active", type: "boolean", example: true),
        new OA\Property(property: "last_validated_at", type: "string", format: "date-time", example: "2026-01-11T13:45:00Z"),
        new OA\Property(property: "validation_error", type: "string", nullable: true, example: null),
        new OA\Property(property: "usage_count", type: "integer", example: 25),
        new OA\Property(property: "available_models", type: "array", items: new OA\Items(ref: "#/components/schemas/ModelInfo")),
        new OA\Property(property: "created_at", type: "string", format: "date-time", example: "2026-01-11T13:45:00Z")
    ]
)]
#[OA\Schema(
    schema: "ApiKey",
    description: "API key details",
    properties: [
        new OA\Property(property: "id", type: "integer", example: 123),
        new OA\Property(property: "provider", ref: "#/components/schemas/Provider"),
        new OA\Property(property: "key_name", type: "string", example: "My OpenAI Key"),
        new OA\Property(property: "key_identifier", type: "string", example: "sk-****abcd"),
        new OA\Property(property: "is_valid", type: "boolean", example: true),
        new OA\Property(property: "is_active", type: "boolean", example: true),
        new OA\Property(property: "last_validated_at", type: "string", format: "date-time", example: "2026-01-11T13:45:00Z"),
        new OA\Property(property: "validation_error", type: "string", nullable: true, example: null),
        new OA\Property(property: "usage_count", type: "integer", example: 25),
        new OA\Property(property: "created_at", type: "string", format: "date-time", example: "2026-01-11T13:45:00Z")
    ]
)]
#[OA\Schema(
    schema: "Provider",
    description: "AI Provider information",
    properties: [
        new OA\Property(property: "id", type: "integer", example: 1),
        new OA\Property(property: "name", type: "string", example: "openai"),
        new OA\Property(property: "display_name", type: "string", example: "OpenAI")
    ]
)]
#[OA\Schema(
    schema: "ModelInfo",
    description: "Model information",
    properties: [
        new OA\Property(property: "id", type: "integer", example: 1),
        new OA\Property(property: "model_name", type: "string", example: "gpt-4"),
        new OA\Property(property: "display_name", type: "string", example: "GPT-4"),
        new OA\Property(property: "description", type: "string", nullable: true, example: "Advanced language model"),
        new OA\Property(property: "max_tokens", type: "integer", nullable: true, example: 8192),
        new OA\Property(property: "cost_per_input_token", type: "number", nullable: true, example: 0.00003),
        new OA\Property(property: "cost_per_output_token", type: "number", nullable: true, example: 0.00006),
        new OA\Property(property: "is_enabled", type: "boolean", example: true),
        new OA\Property(property: "last_used_at", type: "string", format: "date-time", nullable: true, example: "2026-01-11T12:30:00Z"),
        new OA\Property(property: "usage_count", type: "integer", example: 10)
    ]
)]
#[OA\Schema(
    schema: "ModelAccess",
    description: "Model access update response",
    properties: [
        new OA\Property(property: "model_id", type: "integer", example: 1),
        new OA\Property(property: "is_enabled", type: "boolean", example: true),
        new OA\Property(property: "last_used_at", type: "string", format: "date-time", nullable: true, example: "2026-01-11T12:30:00Z"),
        new OA\Property(property: "usage_count", type: "integer", example: 10)
    ]
)]
#[OA\Schema(
    schema: "AvailableModelsResponse",
    description: "Available models response structure",
    properties: [
        new OA\Property(property: "providers", type: "array", items: new OA\Items(ref: "#/components/schemas/ProviderWithKeys"))
    ]
)]
#[OA\Schema(
    schema: "ProviderWithKeys",
    description: "Provider with API keys and models",
    properties: [
        new OA\Property(property: "provider_id", type: "integer", example: 1),
        new OA\Property(property: "provider_name", type: "string", example: "openai"),
        new OA\Property(property: "provider_display_name", type: "string", example: "OpenAI"),
        new OA\Property(property: "api_keys", type: "array", items: new OA\Items(ref: "#/components/schemas/ApiKeyWithModels"))
    ]
)]
class ApiKeyController extends BaseApiController
{
    public function __construct(
        private readonly ValidationOrchestrator $validationOrchestrator
    ) {}

    #[OA\Post(
        path: "/api/v1/keys",
        summary: "Add a new API key",
        tags: ["API Keys"],
        security: [["sanctum" => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ["provider_id", "key_name", "api_key"],
                properties: [
                    new OA\Property(property: "provider_id", type: "integer", example: 1),
                    new OA\Property(property: "key_name", type: "string", example: "My OpenAI Key"),
                    new OA\Property(property: "api_key", type: "string", example: "sk-actual-api-key-here")
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: "API key created successfully"),
            new OA\Response(response: 422, description: "Validation error"),
            new OA\Response(response: 401, description: "Unauthorized")
        ]
    )]
    public function store(StoreApiKeyRequest $request)
    {
        try {
            $validated = $request->getValidatedWith();

            $result = $this->validationOrchestrator->validateAndDiscoverModels(
                userId: $request->user()->id,
                providerId: $validated['provider_id'],
                apiKey: $validated['api_key'],
                keyName: $validated['key_name']
            );

            $responseData = new ApiKeyWithModelsResource($result['api_key'], $result['available_models']);

            return $this->created($responseData, 'API key added successfully');

        } catch (\Exception $e) {
            return $this->error($e->getMessage());
        }
    }

    #[OA\Get(
        path: "/api/v1/keys",
        summary: "List user API keys",
        tags: ["API Keys"],
        security: [["sanctum" => []]],
        parameters: [
            new OA\Parameter(
                name: "per_page",
                in: "query",
                description: "Number of items per page",
                required: false,
                schema: new OA\Schema(type: "integer", default: 15)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "List of API keys",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "success", type: "boolean", example: true),
                        new OA\Property(property: "data", type: "array", items: new OA\Items(ref: "#/components/schemas/ApiKeyListItem")),
                        new OA\Property(property: "meta", ref: "#/components/schemas/PaginationMeta")
                    ]
                )
            ),
            new OA\Response(response: 401, description: "Unauthorized")
        ]
    )]
    public function index(Request $request)
    {
        $perPage = $this->getPerPage($request);

        $query = UserApiKey::with(['provider'])
            ->where('user_id', $request->user()->id)
            ->withCount(['modelAccess as enabled_models_count' => function ($query) {
                $query->where('is_enabled', true);
            }]);

        // Apply filters
        if ($request->has('provider_id')) {
            $query->where('provider_id', $request->input('provider_id'));
        }

        if ($request->has('is_active')) {
            $query->where('is_active', filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        // Apply sorting
        $sortBy = $request->input('sort_by', 'created_at');
        $sortDirection = $request->input('sort_direction', 'desc');
        $allowedSortFields = ['created_at', 'key_name', 'usage_count'];

        if (in_array($sortBy, $allowedSortFields)) {
            $query->orderBy($sortBy, $sortDirection === 'asc' ? 'asc' : 'desc');
        } else {
            $query->orderBy('created_at', 'desc');
        }

        $apiKeys = $query->paginate($perPage);

        $formattedKeys = ApiKeyListItemResource::collection($apiKeys->items());

        return response()->json([
            'success' => true,
            'data' => $formattedKeys,
            'meta' => [
                'current_page' => $apiKeys->currentPage(),
                'last_page' => $apiKeys->lastPage(),
                'per_page' => $apiKeys->perPage(),
                'total' => $apiKeys->total(),
                'from' => $apiKeys->firstItem(),
                'to' => $apiKeys->lastItem(),
            ]
        ]);
    }

    #[OA\Get(
        path: "/api/v1/keys/{keyId}",
        summary: "Get API key details",
        tags: ["API Keys"],
        security: [["sanctum" => []]],
        parameters: [
            new OA\Parameter(
                name: "keyId",
                in: "path",
                required: true,
                schema: new OA\Schema(type: "integer")
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "API key details",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "success", type: "boolean", example: true),
                        new OA\Property(property: "data", ref: "#/components/schemas/ApiKeyWithModels")
                    ]
                )
            ),
            new OA\Response(response: 404, description: "API key not found"),
            new OA\Response(response: 403, description: "Forbidden")
        ]
    )]
    public function show(Request $request, int $keyId)
    {
        $apiKey = UserApiKey::with(['provider', 'modelAccess.model'])
            ->where('user_id', $request->user()->id)
            ->where('id', $keyId)
            ->first();

        if (!$apiKey) {
            return $this->notFound('API key not found');
        }

        $models = ModelInfoResource::collection($apiKey->modelAccess);

        return $this->success([
            'id' => $apiKey->id,
            'provider' => [
                'id' => $apiKey->provider->id,
                'name' => $apiKey->provider->name,
                'display_name' => $apiKey->provider->display_name,
            ],
            'key_name' => $apiKey->key_name,
            'key_identifier' => $apiKey->key_identifier,
            'is_valid' => $apiKey->is_valid,
            'is_active' => $apiKey->is_active,
            'last_validated_at' => $apiKey->last_validated_at?->toISOString(),
            'validation_error' => $apiKey->validation_error,
            'usage_count' => $apiKey->usage_count,
            'available_models' => $models,
            'created_at' => $apiKey->created_at->toISOString(),
        ]);
    }

    #[OA\Put(
        path: "/api/v1/keys/{keyId}",
        summary: "Update API key",
        tags: ["API Keys"],
        security: [["sanctum" => []]],
        parameters: [
            new OA\Parameter(
                name: "keyId",
                in: "path",
                required: true,
                schema: new OA\Schema(type: "integer")
            )
        ],
        requestBody: new OA\RequestBody(
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "key_name", type: "string", example: "Updated Key Name"),
                    new OA\Property(property: "is_active", type: "boolean", example: false)
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: "API key updated successfully",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "success", type: "boolean", example: true),
                        new OA\Property(property: "data", ref: "#/components/schemas/ApiKey")
                    ]
                )
            ),
            new OA\Response(response: 404, description: "API key not found"),
            new OA\Response(response: 403, description: "Forbidden"),
            new OA\Response(response: 422, description: "Validation error")
        ]
    )]
    public function update(UpdateApiKeyRequest $request, int $keyId)
    {
        $apiKey = UserApiKey::where('user_id', $request->user()->id)
            ->where('id', $keyId)
            ->first();

        if (!$apiKey) {
            return $this->notFound('API key not found');
        }

        $validated = $request->getValidatedWith();
        $apiKey->update($validated);

        return $this->success($this->formatApiKey($apiKey), 'API key updated successfully');
    }

    #[OA\Post(
        path: "/api/v1/keys/{keyId}/validate",
        summary: "Revalidate API key",
        tags: ["API Keys"],
        security: [["sanctum" => []]],
        parameters: [
            new OA\Parameter(
                name: "keyId",
                in: "path",
                required: true,
                schema: new OA\Schema(type: "integer")
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "API key validation result",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "success", type: "boolean", example: true),
                        new OA\Property(
                            property: "data",
                            properties: [
                                new OA\Property(property: "is_valid", type: "boolean")
                            ],
                            type: "object"
                        )
                    ]
                )
            ),
            new OA\Response(response: 404, description: "API key not found"),
            new OA\Response(response: 403, description: "Forbidden")
        ]
    )]
    public function revalidate(Request $request, int $keyId)
    {
        $apiKey = UserApiKey::where('user_id', $request->user()->id)
            ->where('id', $keyId)
            ->first();

        if (!$apiKey) {
            return $this->notFound('API key not found');
        }

        try {
            $result = $this->validationOrchestrator->revalidateApiKey($keyId);

            return $this->success([
                'is_valid' => $result->isValid,
                'last_validated_at' => now()->toISOString(),
                'validation_error' => $result->errorMessage
            ], 'API key validation completed');

        } catch (\Exception $e) {
            return $this->error($e->getMessage());
        }
    }

    #[OA\Delete(
        path: "/api/v1/keys/{keyId}",
        summary: "Delete API key",
        tags: ["API Keys"],
        security: [["sanctum" => []]],
        parameters: [
            new OA\Parameter(
                name: "keyId",
                in: "path",
                required: true,
                schema: new OA\Schema(type: "integer")
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "API key deleted successfully",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "success", type: "boolean", example: true),
                        new OA\Property(property: "message", type: "string", example: "API key deleted successfully")
                    ]
                )
            ),
            new OA\Response(response: 404, description: "API key not found"),
            new OA\Response(response: 403, description: "Forbidden")
        ]
    )]
    public function destroy(Request $request, int $keyId)
    {
        $apiKey = UserApiKey::where('user_id', $request->user()->id)
            ->where('id', $keyId)
            ->first();

        if (!$apiKey) {
            return $this->notFound('API key not found');
        }

        DB::transaction(function () use ($apiKey) {
            // Delete model access records
            $apiKey->modelAccess()->delete();

            // Delete API key
            $apiKey->delete();
        });

        // Clear related caches
        Cache::forget("user_models:{$keyId}");

        return $this->success(null, 'API key deleted successfully');
    }

    #[OA\Get(
        path: "/api/v1/keys/{keyId}/models",
        summary: "Get available models for API key",
        tags: ["API Keys"],
        security: [["sanctum" => []]],
        parameters: [
            new OA\Parameter(
                name: "keyId",
                in: "path",
                required: true,
                schema: new OA\Schema(type: "integer")
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Available models",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "success", type: "boolean", example: true),
                        new OA\Property(property: "data", type: "array", items: new OA\Items(ref: "#/components/schemas/ModelInfo"))
                    ]
                )
            ),
            new OA\Response(response: 404, description: "API key not found"),
            new OA\Response(response: 403, description: "Forbidden")
        ]
    )]
    public function models(Request $request, int $keyId)
    {
        $apiKey = UserApiKey::where('user_id', $request->user()->id)
            ->where('id', $keyId)
            ->first();

        if (!$apiKey) {
            return $this->notFound('API key not found');
        }

        $models = UserModelAccess::with(['model' => function($query) {
                $query->where('is_active', true);
            }])
            ->where('user_api_key_id', $keyId)
            ->where('is_enabled', true)
            ->get()
            ->filter(function ($access) {
                return $access->model !== null; // Filter out inactive models
            })
            ->map(function ($access) {
                return [
                    'id' => $access->model->id,
                    'model_name' => $access->model->model_name,
                    'display_name' => $access->model->display_name,
                    'description' => $access->model->description,
                    'max_tokens' => $access->model->max_tokens,
                    'cost_per_input_token' => $access->model->cost_per_input_token,
                    'cost_per_output_token' => $access->model->cost_per_output_token,
                    'is_enabled' => $access->is_enabled,
                    'last_used_at' => $access->last_used_at?->toISOString(),
                    'usage_count' => $access->usage_count,
                ];
            })->values();

        return $this->success($models);
    }

    #[OA\Put(
        path: "/api/v1/keys/{keyId}/models/{modelId}",
        summary: "Update model access",
        tags: ["API Keys"],
        security: [["sanctum" => []]],
        parameters: [
            new OA\Parameter(
                name: "keyId",
                in: "path",
                required: true,
                schema: new OA\Schema(type: "integer")
            ),
            new OA\Parameter(
                name: "modelId",
                in: "path",
                required: true,
                schema: new OA\Schema(type: "integer")
            )
        ],
        requestBody: new OA\RequestBody(
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "is_enabled", type: "boolean", example: true)
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: "Model access updated successfully",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "success", type: "boolean", example: true),
                        new OA\Property(property: "data", ref: "#/components/schemas/ModelAccess")
                    ]
                )
            ),
            new OA\Response(response: 404, description: "API key or model not found"),
            new OA\Response(response: 403, description: "Forbidden"),
            new OA\Response(response: 422, description: "Validation error")
        ]
    )]
    public function updateModelAccess(UpdateModelAccessRequest $request, int $keyId, int $modelId)
    {
        $apiKey = UserApiKey::where('user_id', $request->user()->id)
            ->where('id', $keyId)
            ->first();

        if (!$apiKey) {
            return $this->notFound('API key not found');
        }

        $model = AIModel::where('provider_id', $apiKey->provider_id)
            ->where('id', $modelId)
            ->where('is_active', true)
            ->first();

        if (!$model) {
            return $this->notFound('Model not found for this provider');
        }

        $validated = $request->getValidatedWith();

        $modelAccess = UserModelAccess::updateOrCreate(
            [
                'user_api_key_id' => $keyId,
                'model_id' => $modelId,
            ],
            [
                'is_enabled' => $validated['is_enabled'],
            ]
        );

        // Clear related caches
        Cache::forget("user_models:{$keyId}");

        return $this->success([
            'model_id' => $modelAccess->model_id,
            'is_enabled' => $modelAccess->is_enabled,
            'last_used_at' => $modelAccess->last_used_at?->toISOString(),
            'usage_count' => $modelAccess->usage_count,
        ], 'Model access updated successfully');
    }

    private function formatApiKey(UserApiKey $apiKey): array
    {
        return [
            'id' => $apiKey->id,
            'provider' => [
                'id' => $apiKey->provider->id,
                'name' => $apiKey->provider->name,
                'display_name' => $apiKey->provider->display_name,
            ],
            'key_name' => $apiKey->key_name,
            'key_identifier' => $apiKey->key_identifier,
            'is_valid' => $apiKey->is_valid,
            'is_active' => $apiKey->is_active,
            'last_validated_at' => $apiKey->last_validated_at?->toISOString(),
            'validation_error' => $apiKey->validation_error,
            'usage_count' => $apiKey->usage_count,
            'created_at' => $apiKey->created_at->toISOString(),
        ];
    }

    private function formatApiKeyWithModels(UserApiKey $apiKey, array $availableModels): array
    {
        $models = collect($availableModels)->map(function ($model) {
            return [
                'id' => $model['model_id'],
                'model_name' => $model['model_info']->name,
                'display_name' => $model['model_info']->name,
                'is_enabled' => $model['is_enabled'],
            ];
        });

        return [
            'id' => $apiKey->id,
            'provider' => [
                'id' => $apiKey->provider->id,
                'name' => $apiKey->provider->name,
                'display_name' => $apiKey->provider->display_name,
            ],
            'key_name' => $apiKey->key_name,
            'key_identifier' => $apiKey->key_identifier,
            'is_valid' => $apiKey->is_valid,
            'is_active' => $apiKey->is_active,
            'available_models' => $models,
            'created_at' => $apiKey->created_at->toISOString(),
        ];
    }
}
