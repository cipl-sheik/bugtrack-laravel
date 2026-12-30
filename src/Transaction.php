<?php

declare(strict_types=1);

namespace Ciplnew\BugTracking;

use DateTimeImmutable;
use DateTimeZone;

/**
 * One timed request, sent to POST /api/v1/performance/transactions.
 */
final class Transaction
{
    public const OPERATION = 'http.server';

    private const MAX_NAME = 255;

    private string $traceId;

    private string $transactionId;

    private string $name;

    private float $startTime;

    private ?float $endTime = null;

    private ?string $httpMethod;

    private ?int $httpStatus = null;

    public function __construct(string $name, ?float $startTime = null, ?string $httpMethod = null)
    {
        $this->traceId = bin2hex(random_bytes(16));
        $this->transactionId = bin2hex(random_bytes(8));
        $this->name = $name;
        $this->startTime = $startTime ?? microtime(true);
        $method = strtoupper(trim((string) $httpMethod));
        $this->httpMethod = $method !== '' ? $method : null;
    }

    public function traceId(): string
    {
        return $this->traceId;
    }

    public function transactionId(): string
    {
        return $this->transactionId;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        if (trim($name) !== '') {
            $this->name = $name;
        }
    }

    public function finish(?int $httpStatus = null, ?float $endTime = null): void
    {
        if ($this->endTime !== null) {
            return;
        }

        $this->endTime = max($this->startTime, $endTime ?? microtime(true));
        if ($httpStatus !== null && HttpStatus::isValid($httpStatus)) {
            $this->httpStatus = $httpStatus;
        }
    }

    public function isFinished(): bool
    {
        return $this->endTime !== null;
    }

    public function durationMs(): int
    {
        $end = $this->endTime ?? microtime(true);

        return max(0, (int) round(($end - $this->startTime) * 1000));
    }

    /** "error" for a 5xx response, "ok" otherwise. */
    public function status(): string
    {
        return $this->httpStatus !== null && $this->httpStatus >= 500 ? 'error' : 'ok';
    }

    /**
     * @param array<string, string> $tags
     * @return array<string, mixed>
     */
    public function toPayload(string $environment = 'production', string $release = '', array $tags = []): array
    {
        $end = $this->endTime ?? microtime(true);
        $name = trim($this->name) !== '' ? trim($this->name) : 'unknown';
        if (strlen($name) > self::MAX_NAME) {
            $name = substr($name, 0, self::MAX_NAME);
        }

        $payload = [
            'trace_id' => $this->traceId,
            'transaction_id' => $this->transactionId,
            'transaction_name' => $name,
            'operation' => self::OPERATION,
            'duration_ms' => $this->durationMs(),
            'status' => $this->status(),
            'environment' => $environment !== '' ? $environment : 'production',
            'release' => $release !== '' ? $release : null,
            'http_method' => $this->httpMethod,
            'http_status_code' => $this->httpStatus,
            'tags' => $tags === [] ? null : $tags,
            'started_at' => self::iso($this->startTime),
            'ended_at' => self::iso($end),
        ];

        return array_filter($payload, static fn ($value) => $value !== null);
    }

    private static function iso(float $time): string
    {
        $date = DateTimeImmutable::createFromFormat('U.u', sprintf('%.6F', $time), new DateTimeZone('UTC'));
        if ($date === false) {
            return gmdate('Y-m-d\TH:i:s\Z', (int) $time);
        }

        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
    }
}
