<?php

declare(strict_types=1);

namespace Ciplnew\BugTracking;

use ErrorException;
use Throwable;

final class ErrorHandler
{
    private const RESERVED_MEMORY = 16384;

    private static ?self $instance = null;

    private static ?string $reservedMemory = null;

    private bool $registered = false;

    /** @var callable|null */
    private $previousExceptionHandler;

    /** @var callable|null */
    private $previousErrorHandler;

    private bool $handlingException = false;

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    public function register(Client $client): void
    {
        if ($this->registered) {
            return;
        }

        $this->registered = true;
        self::$reservedMemory = str_repeat('x', self::RESERVED_MEMORY);

        $this->previousExceptionHandler = set_exception_handler(function (Throwable $e) use ($client): void {
            $this->handleException($client, $e);
        });
        $this->previousErrorHandler = set_error_handler(
            function (int $severity, string $message, string $file = '', int $line = 0) use ($client): bool {
                return $this->handleError($client, $severity, $message, $file, $line);
            },
            $client->options()->errorTypes()
        );
        register_shutdown_function(function () use ($client): void {
            $this->handleShutdown($client);
        });
    }

    public function handleException(Client $client, Throwable $e): void
    {
        if ($this->handlingException) {
            return;
        }

        $this->handlingException = true;
        try {
            $client->captureException($e);
        } catch (Throwable $ignored) {
        }

        $previous = $this->previousExceptionHandler;
        if (is_callable($previous)) {
            $previous($e);

            return;
        }

        restore_exception_handler();
        throw $e;
    }

    public function handleError(Client $client, int $severity, string $message, string $file = '', int $line = 0): bool
    {
        if ((error_reporting() & $severity) === 0) {
            return false;
        }

        if (($severity & $client->options()->errorTypes()) === 0) {
            return false;
        }

        try {
            $client->captureException(new ErrorException($message, 0, $severity, $file, $line));
        } catch (Throwable $ignored) {
        }

        $previous = $this->previousErrorHandler;
        if (is_callable($previous)) {
            return $previous($severity, $message, $file, $line) === true;
        }

        return false;
    }

    public function handleShutdown(Client $client): void
    {
        self::$reservedMemory = null;
        $endTime = microtime(true);

        try {
            $this->reportFatal($client);
            $client->captureHttpStatus();
        } catch (Throwable $ignored) {
        }

        try {
            $active = BugTrack::client() ?? $client;
            if ($active->activeTransaction() === null) {
                return;
            }
            $status = HttpStatus::current();
            // Registered from inside shutdown so it runs after every shutdown function the
            // application registered: the response is released only when the app is done.
            register_shutdown_function(static function () use ($active, $status, $endTime): void {
                try {
                    self::releaseResponse();
                    $active->finishTransaction($status, $endTime);
                } catch (Throwable $ignored) {
                }
            });
        } catch (Throwable $ignored) {
        }
    }

    /**
     * Hands the response to the client before the transaction is sent, so the send
     * does not add to the response time.
     */
    private static function releaseResponse(): void
    {
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();

            return;
        }
        if (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();

            return;
        }

        for ($i = ob_get_level(); $i > 0; $i--) {
            if (! @ob_end_flush()) {
                break;
            }
        }
        flush();
    }

    private function reportFatal(Client $client): void
    {
        $last = error_get_last();
        if (! is_array($last)) {
            return;
        }

        $message = (string) ($last['message'] ?? '');
        if ($this->handlingException && str_starts_with($message, 'Uncaught ')) {
            return;
        }

        $type = (int) ($last['type'] ?? 0);
        if (! $client->stacktrace()->isFatalSeverity($type)) {
            return;
        }

        if (($type & $client->options()->errorTypes()) === 0 && ($type & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR)) === 0) {
            return;
        }

        $client->captureException(new ErrorException(
            $message,
            0,
            $type,
            (string) ($last['file'] ?? ''),
            (int) ($last['line'] ?? 0)
        ));
    }
}
