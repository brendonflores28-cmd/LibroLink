<?php

namespace App\Exceptions;

use App\Http\Middleware\SecurityHeaders;
use App\Traits\ApiResponses;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Turns every exception into the same JSON structure:
 * {"errors": [{"status": 422, "message": "...", "source": "..."}]}
 */
class Handler extends ExceptionHandler
{
    use ApiResponses;

    /**
     * Exception class => method that builds the list of errors for it.
     */
    protected array $handlers = [
        ValidationException::class => 'handleValidationException',
        ModelNotFoundException::class => 'handleModelNotFoundException',
        NotFoundHttpException::class => 'handleNotFoundException',
        AuthenticationException::class => 'handleAuthenticationException',
        AuthorizationException::class => 'handleAuthorizationException',
        TokenMismatchException::class => 'handleTokenMismatchException',
    ];

    public function render($request, Throwable $e)
    {
        $handler = $this->handlers[get_class($e)] ?? null;

        if ($handler) {
            return SecurityHeaders::apply($request, $this->error($this->$handler($e)));
        }

        return SecurityHeaders::apply($request, $this->error($this->handleOtherException($e)));
    }

    // 422: one error object per invalid field message
    protected function handleValidationException(ValidationException $e): array
    {
        $errors = [];

        foreach ($e->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $errors[] = [
                    'status' => 422,
                    'message' => $message,
                    'source' => $field,
                ];
            }
        }

        return $errors;
    }

    // 404: the model named in the URL does not exist
    protected function handleModelNotFoundException(ModelNotFoundException $e): array
    {
        return [[
            'status' => 404,
            'message' => 'The resource cannot be found.',
            'source' => $e->getModel(),
        ]];
    }

    // 404: no route matches the URL
    protected function handleNotFoundException(NotFoundHttpException $e): array
    {
        return [[
            'status' => 404,
            'message' => 'The resource cannot be found.',
            'source' => 'Route',
        ]];
    }

    // 401: missing or invalid token
    protected function handleAuthenticationException(AuthenticationException $e): array
    {
        return [[
            'status' => 401,
            'message' => 'Unauthenticated',
            'source' => '',
        ]];
    }

    // Anything else: the status comes from the exception (for example 405) or is 500
    protected function handleAuthorizationException(AuthorizationException $e): array
    {
        return [[
            'status' => 403,
            'message' => $e->getMessage() ?: 'You are not authorized to perform this action.',
            'source' => '',
        ]];
    }

    // 419: the CSRF token of a cookie session is missing or old (the React app fetches a new cookie and tries again)
    protected function handleTokenMismatchException(TokenMismatchException $e): array
    {
        return [[
            'status' => 419,
            'message' => 'CSRF token mismatch.',
            'source' => '',
        ]];
    }

    protected function handleOtherException(Throwable $e): array
    {
        $status = method_exists($e, 'getStatusCode') ? $e->getStatusCode() : 500;

        $error = [
            'status' => $status,
            'message' => $e->getMessage(),
            'source' => '',
        ];

        // File and line only while debugging, so no internals leak in production
        if (config('app.debug')) {
            $error['source'] = $e->getFile() . ':' . $e->getLine();
        } elseif ($status >= 500) {
            $error['message'] = 'Server Error';
        }

        return [$error];
    }
}
