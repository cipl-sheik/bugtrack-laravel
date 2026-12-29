<?php

declare(strict_types=1);

namespace Ciplnew\BugTracking;

use Throwable;

final class HttpStatus
{
    public static function fromThrowable(Throwable $e): ?int
    {
        if (method_exists($e, 'getStatusCode')) {
            try {
                $code = (int) $e->getStatusCode();
                if (self::isValid($code)) {
                    return $code;
                }
            } catch (Throwable $ignored) {
            }
        }

        if (property_exists($e, 'status')) {
            $code = (int) $e->status;
            if (self::isValid($code)) {
                return $code;
            }
        }

        $class = $e::class;

        $mapped = match (true) {
            str_ends_with($class, '\\AuthenticationException') => 401,
            str_ends_with($class, '\\AccessDeniedException'),
            str_ends_with($class, '\\AccessDeniedHttpException'),
            str_ends_with($class, '\\AuthorizationException') => 403,
            str_ends_with($class, '\\NotFoundHttpException'),
            str_ends_with($class, '\\ModelNotFoundException') => 404,
            str_ends_with($class, '\\MethodNotAllowedHttpException') => 405,
            str_ends_with($class, '\\TokenMismatchException') => 419,
            str_ends_with($class, '\\ValidationException') => 422,
            str_ends_with($class, '\\TooManyRequestsHttpException'),
            str_ends_with($class, '\\ThrottleRequestsException') => 429,
            default => null,
        };

        return $mapped ?? self::fromCode($e->getCode());
    }

    public static function fromCode(mixed $code): ?int
    {
        if (! is_int($code) && ! (is_string($code) && ctype_digit($code))) {
            return null;
        }

        $status = (int) $code;

        return $status >= 400 && $status <= 599 ? $status : null;
    }

    public static function isValid(int $status): bool
    {
        return $status >= 100 && $status <= 599;
    }

    public static function isError(int $status): bool
    {
        return $status >= 400 && $status <= 599;
    }

    public static function current(): int
    {
        $status = http_response_code();
        if (is_int($status) && $status >= 100) {
            return $status;
        }

        foreach (headers_list() as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $header, $matches) === 1) {
                return (int) $matches[1];
            }
        }

        $frameworkStatus = self::fromFrameworkResponse();
        if ($frameworkStatus !== null) {
            return $frameworkStatus;
        }

        return 200;
    }

    public static function fromFrameworkResponse(): ?int
    {
        if (class_exists(\Config\Services::class)) {
            try {
                $response = \Config\Services::response();
                if (is_object($response) && method_exists($response, 'getStatusCode')) {
                    $code = (int) $response->getStatusCode();
                    if (self::isValid($code)) {
                        return $code;
                    }
                }
            } catch (Throwable $ignored) {
            }
        }

        return null;
    }

    public static function text(int $status): string
    {
        $texts = [
            400 => 'Bad Request',
            401 => 'Unauthorized',
            403 => 'Forbidden',
            404 => 'Not Found',
            405 => 'Method Not Allowed',
            409 => 'Conflict',
            419 => 'Page Expired',
            422 => 'Unprocessable Entity',
            429 => 'Too Many Requests',
            500 => 'Internal Server Error',
            502 => 'Bad Gateway',
            503 => 'Service Unavailable',
            504 => 'Gateway Timeout',
        ];

        return $texts[$status] ?? '';
    }
}
