<?php

namespace App\Exceptions;

use App\Http\Responses\ApiResponse;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Access\AuthorizationException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of exception types with their corresponding custom log levels.
     *
     * @var array<class-string<\Throwable>, \Psr\Log\LogLevel::*>
     */
    protected $levels = [
        //
    ];

    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<\Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });
    }

    /**
     * Render an exception into an HTTP response.
     */
    public function render($request, Throwable $exception)
    {
        // Handle API requests
        if ($request->expectsJson() || $request->is('api/*')) {
            return $this->handleApiException($request, $exception);
        }

        return parent::render($request, $exception);
    }

    /**
     * Handle API exceptions.
     */
    protected function handleApiException(Request $request, Throwable $exception)
    {
        $exception = $this->prepareException($exception);

        if ($exception instanceof ValidationException) {
            return ApiResponse::validationError(
                $exception->errors(),
                'The given data was invalid.'
            );
        }

        if ($exception instanceof AuthenticationException) {
            return ApiResponse::unauthorized('Unauthenticated. Please login to continue.');
        }

        if ($exception instanceof AuthorizationException) {
            return ApiResponse::forbidden('This action is unauthorized.');
        }

        if ($exception instanceof NotFoundHttpException) {
            return ApiResponse::notFound('The requested resource was not found.');
        }

        if ($exception instanceof AccessDeniedHttpException) {
            return ApiResponse::forbidden('Access denied.');
        }

        if ($exception instanceof UnauthorizedHttpException) {
            return ApiResponse::unauthorized('Unauthorized access.');
        }

        if ($exception instanceof MethodNotAllowedHttpException) {
            return ApiResponse::error(
                'The requested method is not allowed for this endpoint.',
                null,
                405
            );
        }

        // Default error response
        return ApiResponse::serverError(
            config('app.debug') ? $exception->getMessage() : 'Internal server error.'
        );
    }

    /**
     * Convert an authentication exception into an unauthenticated response.
     */
    protected function unauthenticated($request, AuthenticationException $exception)
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return ApiResponse::unauthorized('Unauthenticated. Please login to continue.');
        }

        return redirect()->guest(route('login'));
    }

    /**
     * Convert a validation exception into a JSON response.
     */
    protected function invalidJson($request, ValidationException $exception)
    {
        return ApiResponse::validationError(
            $exception->errors(),
            'The given data was invalid.'
        );
    }
}
