<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;

abstract class BaseApiController extends Controller
{
    /**
     * The default number of items per page.
     */
    protected int $defaultPerPage = 15;

    /**
     * The maximum number of items per page.
     */
    protected int $maxPerPage = 100;

    /**
     * Get the number of items per page from request.
     *
     * @param Request $request
     * @return int
     */
    protected function getPerPage(Request $request): int
    {
        $perPage = (int) $request->get('per_page', $this->defaultPerPage);

        return min(max($perPage, 1), $this->maxPerPage);
    }

    /**
     * Get the sort field and direction from request.
     *
     * @param Request $request
     * @param array $allowedFields
     * @param string $defaultField
     * @param string $defaultDirection
     * @return array
     */
    protected function getSorting(
        Request $request,
        array $allowedFields,
        string $defaultField = 'id',
        string $defaultDirection = 'asc'
    ): array {
        $sortField = $request->get('sort_by', $defaultField);
        $sortDirection = $request->get('sort_direction', $defaultDirection);

        // Validate sort field
        if (!in_array($sortField, $allowedFields)) {
            $sortField = $defaultField;
        }

        // Validate sort direction
        if (!in_array(strtolower($sortDirection), ['asc', 'desc'])) {
            $sortDirection = $defaultDirection;
        }

        return [$sortField, $sortDirection];
    }

    /**
     * Get the filters from request.
     *
     * @param Request $request
     * @param array $allowedFilters
     * @return array
     */
    protected function getFilters(Request $request, array $allowedFilters = []): array
    {
        $filters = [];

        foreach ($allowedFilters as $filter) {
            $value = $request->get($filter);
            if ($value !== null) {
                $filters[$filter] = $value;
            }
        }

        return $filters;
    }

    /**
     * Return a success response.
     *
     * @param mixed $data
     * @param string|null $message
     * @param int $statusCode
     * @return \Illuminate\Http\JsonResponse
     */
    protected function success(
        mixed $data = null,
        ?string $message = null,
        int $statusCode = 200
    ): \Illuminate\Http\JsonResponse {
        return ApiResponse::success($data, $message, $statusCode);
    }

    /**
     * Return an error response.
     *
     * @param string|null $message
     * @param mixed $errors
     * @param int $statusCode
     * @return \Illuminate\Http\JsonResponse
     */
    protected function error(
        ?string $message = null,
        mixed $errors = null,
        int $statusCode = 400
    ): \Illuminate\Http\JsonResponse {
        return ApiResponse::error($message, $errors, $statusCode);
    }

    /**
     * Return a validation error response.
     *
     * @param mixed $errors
     * @param string|null $message
     * @return \Illuminate\Http\JsonResponse
     */
    protected function validationError(
        mixed $errors,
        ?string $message = null
    ): \Illuminate\Http\JsonResponse {
        return ApiResponse::validationError($errors, $message);
    }

    /**
     * Return a not found response.
     *
     * @param string|null $message
     * @return \Illuminate\Http\JsonResponse
     */
    protected function notFound(?string $message = null): \Illuminate\Http\JsonResponse
    {
        return ApiResponse::notFound($message);
    }

    /**
     * Return an unauthorized response.
     *
     * @param string|null $message
     * @return \Illuminate\Http\JsonResponse
     */
    protected function unauthorized(?string $message = null): \Illuminate\Http\JsonResponse
    {
        return ApiResponse::unauthorized($message);
    }

    /**
     * Return a forbidden response.
     *
     * @param string|null $message
     * @return \Illuminate\Http\JsonResponse
     */
    protected function forbidden(?string $message = null): \Illuminate\Http\JsonResponse
    {
        return ApiResponse::forbidden($message);
    }

    /**
     * Return a created response.
     *
     * @param mixed $data
     * @param string|null $message
     * @return \Illuminate\Http\JsonResponse
     */
    protected function created(
        mixed $data = null,
        ?string $message = null
    ): \Illuminate\Http\JsonResponse {
        return ApiResponse::created($data, $message);
    }

    /**
     * Return an accepted response.
     *
     * @param mixed $data
     * @param string|null $message
     * @return \Illuminate\Http\JsonResponse
     */
    protected function accepted(
        mixed $data = null,
        ?string $message = null
    ): \Illuminate\Http\JsonResponse {
        return ApiResponse::accepted($data, $message);
    }

    /**
     * Return a no content response.
     *
     * @param string|null $message
     * @return \Illuminate\Http\JsonResponse
     */
    protected function noContent(?string $message = null): \Illuminate\Http\JsonResponse
    {
        return ApiResponse::noContent($message);
    }
}
