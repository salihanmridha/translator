<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class HealthController extends Controller
{
    #[OA\Get(
        path: "/api/health",
        summary: "System health check",
        description: "Check if the API is running correctly",
        operationId: "healthCheck",
        tags: ["Health Check"]
    )]
    #[OA\Response(
        response: 200,
        description: "System is healthy",
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: "status", type: "string", example: "ok"),
                new OA\Property(property: "timestamp", type: "string", format: "date-time", example: "2024-01-01T12:00:00.000Z"),
                new OA\Property(property: "version", type: "string", example: "1.0.0")
            ]
        )
    )]
    public function __invoke()
    {
        return response()->json([
            'status' => 'ok',
            'timestamp' => now()->toISOString(),
            'version' => '1.0.0'
        ]);
    }
}
