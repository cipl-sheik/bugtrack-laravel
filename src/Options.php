<?php

declare(strict_types=1);

namespace Ciplnew\BugTracking;

final class Options
{
    /** @param array<string, mixed> $values */
    public function __construct(private array $values)
    {
    }

    /**
     * @param array<string, mixed> $overrides
     */
    public static function fromEnvAndOverrides(array $overrides = []): self
    {
        $key = self::envString('BUGTRACK_KEY');
        if ($key === '') {
            $key = self::envString('BUG_TRCAK_KEY');
        }

        $environment = self::envString('BUGTRACK_ENVIRONMENT');

        $defaults = [
            'enabled' => self::envBool('BUGTRACK_ENABLED', true),
            'dsn' => self::envString('BUGTRACK_DSN'),
            'url' => self::envString('BUGTRACK_URL'),
            'key' => $key,
            'environment' => $environment !== '' ? $environment : 'production',
            'release' => self::envString('BUGTRACK_RELEASE'),
            'project_root' => getcwd() ?: '',
            'error_types' => E_WARNING | E_USER_WARNING | E_RECOVERABLE_ERROR | E_USER_ERROR,
            'connect_timeout_ms' => self::envInt('BUGTRACK_CONNECT_TIMEOUT_MS', 2000),
            'timeout_ms' => self::envInt('BUGTRACK_TIMEOUT_MS', 3000),
            'sample_rate' => 1.0,
            'max_breadcrumbs' => 100,
            'capture_http_status' => true,
            'report_http_in_cli' => false,
            'ignore_exceptions' => [],
            'before_send' => null,
            'sdk_name' => 'bugtrack',
            'sdk_version' => BugTrack::VERSION,
        ];

        return new self(array_merge($defaults, $overrides));
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }

    public function enabled(): bool
    {
        $value = $this->values['enabled'] ?? true;
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value !== 0;
        }

        return ! in_array(strtolower(trim((string) $value)), ['0', 'false', 'off', 'no', ''], true);
    }

    public function dsn(): Dsn
    {
        return Dsn::fromOptions($this->values);
    }

    public function environment(): string
    {
        $value = trim((string) ($this->values['environment'] ?? 'production'));

        return $value !== '' ? $value : 'production';
    }

    public function release(): string
    {
        return trim((string) ($this->values['release'] ?? ''));
    }

    public function projectRoot(): string
    {
        return rtrim(str_replace('\\', '/', (string) ($this->values['project_root'] ?? '')), '/');
    }

    public function errorTypes(): int
    {
        return (int) ($this->values['error_types'] ?? (E_WARNING | E_USER_WARNING | E_RECOVERABLE_ERROR | E_USER_ERROR));
    }

    public function connectTimeoutMs(): int
    {
        return (int) ($this->values['connect_timeout_ms'] ?? 2000);
    }

    public function timeoutMs(): int
    {
        return (int) ($this->values['timeout_ms'] ?? 3000);
    }

    public function sampleRate(): float
    {
        $rate = (float) ($this->values['sample_rate'] ?? 1.0);

        return max(0.0, min(1.0, $rate));
    }

    public function maxBreadcrumbs(): int
    {
        return max(0, (int) ($this->values['max_breadcrumbs'] ?? 100));
    }

    public function captureHttpStatus(): bool
    {
        return (bool) ($this->values['capture_http_status'] ?? true);
    }

    public function reportHttpInCli(): bool
    {
        return (bool) ($this->values['report_http_in_cli'] ?? false);
    }

    /** @return list<string> */
    public function ignoreExceptions(): array
    {
        $ignore = $this->values['ignore_exceptions'] ?? [];

        return is_array($ignore) ? array_values(array_filter($ignore, 'is_string')) : [];
    }

    public function beforeSend(): mixed
    {
        return $this->values['before_send'] ?? null;
    }

    public function sdkName(): string
    {
        return (string) ($this->values['sdk_name'] ?? 'bugtrack');
    }

    public function sdkVersion(): string
    {
        return (string) ($this->values['sdk_version'] ?? BugTrack::VERSION);
    }

    public function framework(): string
    {
        return trim((string) ($this->values['framework'] ?? ''));
    }

    private static function envString(string $name): string
    {
        $value = getenv($name);

        return $value === false ? '' : trim($value);
    }

    private static function envBool(string $name, bool $default): bool
    {
        $value = getenv($name);
        if ($value === false || trim($value) === '') {
            return $default;
        }

        return ! in_array(strtolower(trim($value)), ['0', 'false', 'off', 'no'], true);
    }

    private static function envInt(string $name, int $default): int
    {
        $value = self::envString($name);
        if ($value === '' || ! is_numeric($value)) {
            return $default;
        }

        return (int) $value;
    }
}
