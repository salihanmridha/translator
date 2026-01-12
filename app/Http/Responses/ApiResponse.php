<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;

class ApiResponse
{
    /**
     * Create a success response.
     *
     * @param mixed $data
     * @param string|null $message
     * @param int $statusCode
     * @return JsonResponse
     */
    public static function success(mixed $data = null, ?string $message = null, int $statusCode = 200): JsonResponse
    {
        $response = [
            'success' => true,
            'message' => $message ?? 'Success',
        ];

        if ($data instanceof JsonResource) {
            $resourceData = $data->response()->getData(true);
            // JsonResource returns ['data' => ...], so we extract the actual data
            $response['data'] = $resourceData['data'] ?? $resourceData;
        } elseif ($data instanceof LengthAwarePaginator) {
            $response['data'] = $data->items();
            $response['meta'] = [
                'current_page' => $data->currentPage(),
                'last_page' => $data->lastPage(),
                'per_page' => $data->perPage(),
                'total' => $data->total(),
                'from' => $data->firstItem(),
                'to' => $data->lastItem(),
            ];
        } else {
            $response['data'] = $data;
        }

        return response()->json($response, $statusCode);
    }

    /**
     * Create an error response.
     *
     * @param string|null $message
     * @param mixed $errors
     * @param int $statusCode
     * @return JsonResponse
     */
    public static function error(?string $message = null, mixed $errors = null, int $statusCode = 400): JsonResponse
    {
        $response = [
            'success' => false,
            'message' => $message ?? 'Error',
        ];

        if ($errors !== null) {
            $response['errors'] = $errors;
        }

        return response()->json($response, $statusCode);
    }

    /**
     * Create a validation error response.
     *
     * @param mixed $errors
     * @param string|null $message
     * @return JsonResponse
     */
    public static function validationError(mixed $errors, ?string $message = null): JsonResponse
    {
        return self::error($message ?? 'Validation failed', $errors, 422);
    }

    /**
     * Create a not found response.
     *
     * @param string|null $message
     * @return JsonResponse
     */
    public static function notFound(?string $message = null): JsonResponse
    {
        return self::error($message ?? 'Resource not found', null, 404);
    }

    /**
     * Create an unauthorized response.
     *
     * @param string|null $message
     * @return JsonResponse
     */
    public static function unauthorized(?string $message = null): JsonResponse
    {
        return self::error($message ?? 'Unauthorized', null, 401);
    }

    /**
     * Create a forbidden response.
     *
     * @param string|null $message
     * @return JsonResponse
     */
    public static function forbidden(?string $message = null): JsonResponse
    {
        return self::error($message ?? 'Forbidden', null, 403);
    }

    /**
     * Create a server error response.
     *
     * @param string|null $message
     * @return JsonResponse
     */
    public static function serverError(?string $message = null): JsonResponse
    {
        return self::error($message ?? 'Internal server error', null, 500);
    }

    /**
     * Create a created response.
     *
     * @param mixed $data
     * @param string|null $message
     * @return JsonResponse
     */
    public static function created(mixed $data = null, ?string $message = null): JsonResponse
    {
        return self::success($data, $message ?? 'Resource created successfully', 201);
    }

    /**
     * Create an accepted response.
     *
     * @param mixed $data
     * @param string|null $message
     * @return JsonResponse
     */
    public static function accepted(mixed $data = null, ?string $message = null): JsonResponse
    {
        return self::success($data, $message ?? 'Request accepted', 202);
    }

    /**
     * Create a no content response.
     *
     * @return JsonResponse
     */
    public static function noContent(): JsonResponse
    {
        return response()->json(null, 204);
    }
}
