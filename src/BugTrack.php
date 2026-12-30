<?php

declare(strict_types=1);

namespace Ciplnew\BugTracking;

use Ciplnew\BugTracking\Framework\Integrations;
use Throwable;

/**
 * BugTrack PHP SDK.
 *
 * One package for Core PHP, Laravel, Symfony, and CodeIgniter.
 * Call BugTrack::init() from a shared bootstrap. Laravel also auto-discovers
 * the service provider when this package is installed in a Laravel app.
 */
class BugTrack
{
    public const VERSION = '2.1.0';

    private static ?Client $client = null;

    private static bool $booted = false;

    /**
     * @param array<string, mixed> $options
     */
    public static function init(array $options = []): void
    {
        $merged = $options;
        if (self::$client !== null && $options === []) {
            return;
        }

        $clientOptions = Options::fromEnvAndOverrides($merged);
        self::$client = new Client($clientOptions);

        if (! self::$booted) {
            self::$booted = true;
            ErrorHandler::instance()->register(self::$client);
            Integrations::boot(self::$client);
        } else {
            Integrations::boot(self::$client);
        }

        // Web requests only: CLI and queue runs are not timed in this version.
        if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
            $start = $_SERVER['REQUEST_TIME_FLOAT'] ?? null;
            self::$client->startTransaction(is_numeric($start) ? (float) $start : null);
        }
    }

    public static function client(): ?Client
    {
        return self::$client;
    }

    public static function lastHttpStatus(): int
    {
        return self::$client?->lastHttpStatus() ?? 0;
    }

    public static function captureException(Throwable $e): void
    {
        self::ensureClient();
        self::$client?->captureException($e);
    }

    public static function captureMessage(string $message, string $level = 'info'): void
    {
        self::ensureClient();
        self::$client?->captureMessage($message, $level);
    }

    public static function captureHttpStatus(?int $status = null): void
    {
        self::ensureClient();
        self::$client?->captureHttpStatus($status);
    }

    /**
     * @param array{id?: string|int, email?: string, username?: string}|null $user
     */
    public static function setUser(?array $user): void
    {
        self::ensureClient();
        self::$client?->scope()->setUser($user);
    }

    public static function setTag(string $key, string $value): void
    {
        self::ensureClient();
        self::$client?->scope()->setTag($key, $value);
    }

    public static function setExtra(string $key, mixed $value): void
    {
        self::ensureClient();
        self::$client?->scope()->setExtra($key, $value);
    }

    /**
     * @param array<string, mixed> $metadata
     */
    public static function addBreadcrumb(string $category, string $message = '', array $metadata = [], string $level = 'info'): void
    {
        self::ensureClient();
        self::$client?->scope()->addBreadcrumb($category, $message, $metadata, $level);
    }

    public static function setTransaction(?string $transaction): void
    {
        self::ensureClient();
        self::$client?->scope()->setTransaction($transaction);
    }

    public static function bindSymfony(object $kernel): void
    {
        Integrations::bindSymfony($kernel);
    }

    /**
     * Test helper: replace the active client.
     *
     * @internal
     */
    public static function setClient(?Client $client): void
    {
        self::$client = $client;
        self::$booted = $client !== null;
    }

    private static function ensureClient(): void
    {
        if (self::$client === null) {
            self::init();
        }
    }
}
