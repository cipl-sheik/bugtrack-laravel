<?php

declare(strict_types=1);

namespace Ciplnew\BugTracking;

use ErrorException;
use Throwable;
use WeakMap;

final class Client
{
    private const MAX_MESSAGE = 2000;

    private Stacktrace $stacktrace;

    private Transport $transport;

    private Scope $scope;

    private bool $sending = false;

    private bool $reportedThisRequest = false;

    /** @var WeakMap<Throwable, true>|null */
    private ?WeakMap $reported = null;

    /** @var array<string, true> */
    private array $reportedFatals = [];

    private ?Transaction $transaction = null;

    /** True once this request's sampling decision has been made. */
    private bool $traceDecided = false;

    private string $framework = 'php';

    /** @var array<string, mixed> */
    private array $runtimeExtra = [];

    public function __construct(
        private Options $options,
        ?Transport $transport = null,
        ?Scope $scope = null,
    ) {
        $this->transport = $transport ?? new Transport();
        $this->scope = $scope ?? new Scope();
        $this->stacktrace = new Stacktrace($options);
        if ($options->framework() !== '') {
            $this->framework = $options->framework();
        }
    }

    public function options(): Options
    {
        return $this->options;
    }

    public function scope(): Scope
    {
        return $this->scope;
    }

    public function stacktrace(): Stacktrace
    {
        return $this->stacktrace;
    }

    public function lastHttpStatus(): int
    {
        return $this->transport->lastHttpStatus();
    }

    public function setFramework(string $framework, array $runtimeExtra = []): void
    {
        if ($framework !== '') {
            $this->framework = $framework;
        }
        $this->runtimeExtra = array_merge($this->runtimeExtra, $runtimeExtra);
    }

    public function framework(): string
    {
        return $this->framework;
    }

    public function captureException(Throwable $e): void
    {
        if ($this->sending || ! $this->shouldSend()) {
            return;
        }

        $e = $this->unwrap($e);

        foreach ($this->options->ignoreExceptions() as $ignored) {
            if ($e instanceof $ignored) {
                return;
            }
        }

        if ($e instanceof ErrorException && $this->stacktrace->isFatalSeverity($e->getSeverity())) {
            $fatalKey = $e->getFile().':'.$e->getLine().':'.$e->getMessage();
            if (isset($this->reportedFatals[$fatalKey])) {
                return;
            }
            $this->reportedFatals[$fatalKey] = true;
        }

        $this->reported ??= new WeakMap();
        if (isset($this->reported[$e])) {
            return;
        }
        $this->reported[$e] = true;
        $this->reportedThisRequest = true;

        if (! $this->sampled()) {
            return;
        }

        $this->sending = true;
        try {
            $payload = $this->exceptionPayload($e);
            $payload = $this->applyBeforeSend($payload);
            if ($payload === null) {
                return;
            }
            $this->transport->send($this->options, $payload);
        } catch (Throwable $ignored) {
        } finally {
            $this->sending = false;
        }
    }

    public function captureMessage(string $message, string $level = 'info'): void
    {
        if ($this->sending || ! $this->shouldSend() || ! $this->sampled()) {
            return;
        }

        $this->reportedThisRequest = true;
        $this->sending = true;
        try {
            $payload = $this->basePayload($level, [
                'type' => 'Message',
                'message' => $this->trimMessage($message !== '' ? $message : 'Message'),
            ]);
            $payload = $this->applyBeforeSend($payload);
            if ($payload === null) {
                return;
            }
            $this->transport->send($this->options, $payload);
        } catch (Throwable $ignored) {
        } finally {
            $this->sending = false;
        }
    }

    public function captureHttpStatus(?int $status = null): void
    {
        if (! $this->options->captureHttpStatus() || ($this->isCli() && ! $this->options->reportHttpInCli()) || $this->reportedThisRequest || $this->sending || ! $this->shouldSend()) {
            return;
        }

        $status ??= HttpStatus::current();
        if (! HttpStatus::isError($status)) {
            return;
        }

        $this->reportedThisRequest = true;
        $reason = HttpStatus::text($status);
        $message = trim('HTTP '.$status.' '.$reason);

        $this->sending = true;
        try {
            $payload = $this->basePayload($status >= 500 ? 'error' : 'warning', [
                'type' => 'HTTP '.$status,
                'message' => $message,
            ]);
            $payload['response'] = ['status' => $status];
            $payload['tags'] = array_merge($this->scope->tags(), [
                'http.status_code' => (string) $status,
            ]);
            $payload = $this->applyBeforeSend($payload);
            if ($payload === null) {
                return;
            }
            $this->transport->send($this->options, $payload);
        } catch (Throwable $ignored) {
        } finally {
            $this->sending = false;
        }
    }

    /**
     * Starts timing the current request. The sampling decision is made once per request:
     * later calls return the same transaction, or null when the request was not sampled.
     */
    public function startTransaction(?float $startTime = null): ?Transaction
    {
        if ($this->traceDecided) {
            return $this->transaction;
        }
        $this->traceDecided = true;

        try {
            $rate = $this->options->tracesSampleRate();
            if ($rate <= 0.0 || ! $this->shouldSend()) {
                return null;
            }
            if (! $this->isCli() && ! self::canReleaseResponse() && ! $this->options->tracesAllowBlockingSend()) {
                return null;
            }
            if ($rate < 1.0 && (mt_rand() / mt_getrandmax()) >= $rate) {
                return null;
            }

            $this->transaction = new Transaction(
                (string) ($this->transaction() ?? 'unknown'),
                $startTime,
                $this->isCli() ? null : (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            );
        } catch (Throwable $ignored) {
            $this->transaction = null;
        }

        return $this->transaction;
    }

    /**
     * True when PHP can finish the response before the script ends (PHP-FPM, LiteSpeed),
     * which is what lets the transaction be sent without holding up the client.
     */
    public static function canReleaseResponse(): bool
    {
        return function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
    }

    public function activeTransaction(): ?Transaction
    {
        return $this->transaction;
    }

    /**
     * Ends the current transaction and sends it. Call only after the response has gone out:
     * the send is a blocking HTTP call. Safe to call more than once; only the first call sends.
     */
    public function finishTransaction(?int $httpStatus = null, ?float $endTime = null, ?string $name = null): bool
    {
        $transaction = $this->transaction;
        $this->transaction = null;
        $this->traceDecided = false;
        if ($transaction === null) {
            return false;
        }

        try {
            $name ??= $this->transaction();
            if ($name !== null && $name !== '') {
                $transaction->setName($name);
            }
            $transaction->finish($httpStatus, $endTime);

            $tags = array_merge($this->scope->tags(), ['framework' => $this->framework]);
            $payload = $transaction->toPayload($this->options->environment(), $this->options->release(), $tags);

            $status = $this->transport->sendTransaction($this->options, $payload);

            return $status >= 200 && $status < 300;
        } catch (Throwable $ignored) {
            return false;
        }
    }

    public function markReported(): void
    {
        $this->reportedThisRequest = true;
    }

    /**
     * @return array<string, mixed>
     */
    public function exceptionPayload(Throwable $e): array
    {
        $culprit = $this->stacktrace->culprit($e);
        $file = $this->stacktrace->relative($this->stacktrace->sourceFile($e->getFile()));
        $message = $e->getMessage() !== '' ? $e->getMessage() : $this->stacktrace->exceptionType($e);

        $payload = $this->basePayload($this->stacktrace->level($e), [
            'type' => $this->stacktrace->exceptionType($e),
            'message' => $this->trimMessage($message),
            'file' => $file,
            'line' => $e->getLine(),
            'function' => $culprit,
        ]);
        $payload['culprit'] = $culprit;
        $payload['stacktrace'] = $this->stacktrace->frames($e);
        $payload['response'] = $this->exceptionResponse($e);
        if (is_array($payload['response']) && isset($payload['response']['status'])) {
            $payload['tags'] = array_merge($this->scope->tags(), [
                'http.status_code' => (string) $payload['response']['status'],
            ]);
        }
        $payload['extra'] = array_merge($this->scope->extra(), [
            'error_file_details' => $this->stacktrace->errorFileDetails($e),
        ]);

        return $this->filterPayload($payload);
    }

    /**
     * @param array<string, mixed> $exception
     * @return array<string, mixed>
     */
    private function basePayload(string $level, array $exception): array
    {
        $breadcrumbs = $this->scope->breadcrumbs($this->options->maxBreadcrumbs());
        $tags = $this->scope->tags();

        return $this->filterPayload([
            'event_id' => Uuid::v4(),
            'level' => $level,
            'environment' => $this->options->environment(),
            'platform' => 'php',
            'framework' => $this->framework,
            'release' => $this->options->release() !== '' ? $this->options->release() : null,
            'timestamp' => gmdate('c'),
            'transaction' => $this->transaction(),
            'server_name' => (string) ($_SERVER['SERVER_NAME'] ?? gethostname()),
            'exception' => $exception,
            'request' => $this->requestContext(),
            'user' => $this->scope->user(),
            'runtime' => $this->runtime(),
            'tags' => $tags === [] ? null : $tags,
            'breadcrumbs' => $breadcrumbs === [] ? null : $breadcrumbs,
            'extra' => $this->scope->extra() === [] ? null : $this->scope->extra(),
            'sdk' => [
                'name' => $this->options->sdkName(),
                'version' => $this->options->sdkVersion(),
            ],
        ]);
    }

    private function unwrap(Throwable $e): Throwable
    {
        if ($e::class === 'Illuminate\\View\\ViewException' && $e->getPrevious() !== null) {
            return $e->getPrevious();
        }

        return $e;
    }

    private function shouldSend(): bool
    {
        if (! $this->options->enabled()) {
            return false;
        }

        $dsn = $this->options->dsn();

        return $dsn->ingestUrl !== '' && $dsn->apiKey !== '';
    }

    private function sampled(): bool
    {
        $rate = $this->options->sampleRate();
        if ($rate >= 1.0) {
            return true;
        }
        if ($rate <= 0.0) {
            return false;
        }

        return (mt_rand() / mt_getrandmax()) <= $rate;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>|null
     */
    private function applyBeforeSend(array $payload): ?array
    {
        $callback = $this->options->beforeSend();
        if (! is_callable($callback)) {
            return $payload;
        }

        $result = $callback($payload);
        if ($result === null) {
            return null;
        }

        return is_array($result) ? $result : $payload;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function requestContext(): ?array
    {
        if ($this->isCli()) {
            return null;
        }

        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $https = (string) ($_SERVER['HTTPS'] ?? '');
        $scheme = ($https !== '' && strtolower($https) !== 'off') ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost'));

        return [
            'method' => $method,
            'url' => $scheme.'://'.$host.$this->requestPath(),
        ];
    }

    private function transaction(): ?string
    {
        $scoped = $this->scope->transaction();
        if ($scoped !== null) {
            return $scoped;
        }
        if ($this->isCli()) {
            return null;
        }

        return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')).' '.$this->requestPath();
    }

    private function requestPath(): string
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : '/';
    }

    /**
     * @return array<string, mixed>
     */
    private function runtime(): array
    {
        return array_filter(array_merge([
            'name' => 'php',
            'version' => PHP_VERSION,
            'os_name' => php_uname('s'),
            'os_version' => php_uname('r'),
            'framework' => $this->framework,
        ], $this->runtimeExtra), static fn ($value) => $value !== null && $value !== '');
    }

    /**
     * @return array{status: int}|null
     */
    private function exceptionResponse(Throwable $e): ?array
    {
        $fromException = HttpStatus::fromThrowable($e);
        if ($fromException !== null && HttpStatus::isError($fromException)) {
            return ['status' => $fromException];
        }

        if ($this->isCli() && ! $this->options->reportHttpInCli()) {
            return null;
        }

        $status = HttpStatus::current();
        if (HttpStatus::isError($status)) {
            return ['status' => $status];
        }

        if ($this->stacktrace->level($e) === 'warning') {
            return null;
        }

        return ['status' => 500];
    }

    private function isCli(): bool
    {
        return PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg';
    }

    private function trimMessage(string $message): string
    {
        return strlen($message) > self::MAX_MESSAGE ? substr($message, 0, self::MAX_MESSAGE) : $message;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function filterPayload(array $payload): array
    {
        return array_filter($payload, static fn ($value) => $value !== null && $value !== '');
    }
}
