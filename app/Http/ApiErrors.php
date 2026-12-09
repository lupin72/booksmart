<?php

namespace App\Http;

use App\Ingestion\Application\ProvidedContentTooLarge;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Exceptions\MissingAbilityException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Every API error has one JSON shape:
 * `{"error": {"code": "...", "message": "...", "fields"?: {"field": ["..."]}}}`
 * (docs/api.md lists the codes).
 */
final class ApiErrors
{
    public static function render(Throwable $e): JsonResponse
    {
        [$status, $code, $message, $fields] = match (true) {
            $e instanceof AuthenticationException => [401, 'unauthenticated', 'Send a valid API Token as a Bearer token.', null],
            $e->getPrevious() instanceof MissingAbilityException, $e instanceof MissingAbilityException => [403, 'missing_ability', 'This API Token lacks the ability this request needs.', null],
            $e instanceof AccessDeniedHttpException => [403, 'forbidden', $e->getMessage() !== '' ? $e->getMessage() : 'Forbidden.', null],
            $e instanceof NotFoundHttpException => [404, 'not_found', 'Not found.', null],
            $e instanceof MethodNotAllowedHttpException => [405, 'method_not_allowed', 'This method is not allowed here.', null],
            $e instanceof ValidationException => [422, 'validation_failed', $e->getMessage(), $e->errors()],
            $e instanceof ProvidedContentTooLarge => [413, 'too_large', $e->getMessage(), null],
            $e instanceof ThrottleRequestsException => [429, 'rate_limited', 'Too many requests. Try again later.', null],
            $e instanceof HttpExceptionInterface => [$e->getStatusCode(), 'http_error', $e->getMessage() !== '' ? $e->getMessage() : 'The request failed.', null],
            default => [500, 'server_error', 'Something went wrong on the server.', null],
        };

        $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];

        return new JsonResponse(['error' => array_filter(
            ['code' => $code, 'message' => $message, 'fields' => $fields],
            fn (mixed $value) => $value !== null,
        )], $status, $headers);
    }
}
