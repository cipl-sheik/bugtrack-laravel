<?php

declare(strict_types=1);

namespace Ciplnew\BugTracking;

/**
 * Parses BugTrack DSN and URL/key pairs into an ingest endpoint.
 *
 * DSN forms:
 *   http://btk_<prefix>_<secret>@host[:port]/<project>
 *   http://<prefix>:<secret>@host[:port]/<project>
 */
final class Dsn
{
    public function __construct(
        public readonly string $ingestUrl,
        public readonly string $apiKey,
    ) {
    }

    /**
     * Endpoint for performance transactions, on the same host as the ingest endpoint.
     */
    public function performanceUrl(): string
    {
        if ($this->ingestUrl === '') {
            return '';
        }

        $path = '/api/v1/performance/transactions';
        $base = preg_replace('#/api/v\d+/ingest/?(\?.*)?$#', '', $this->ingestUrl, 1, $count);
        if (is_string($base) && $count === 1) {
            return $base.$path;
        }

        $parts = parse_url($this->ingestUrl);
        if (! is_array($parts) || empty($parts['host'])) {
            return '';
        }
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return ($parts['scheme'] ?? 'http').'://'.$parts['host'].$port.$path;
    }

    /**
     * @param array<string, mixed> $options
     */
    public static function fromOptions(array $options): self
    {
        $dsn = trim((string) ($options['dsn'] ?? ''));
        $url = rtrim(trim((string) ($options['url'] ?? '')), '/');
        $key = trim((string) ($options['key'] ?? ''));

        if ($dsn !== '') {
            $parsed = self::parse($dsn);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        if ($url === '') {
            $url = 'http://127.0.0.1:8080/api/v1/ingest';
        } elseif (! preg_match('#/api/#', $url)) {
            $url .= '/api/v1/ingest';
        }

        return new self($url, $key);
    }

    public static function parse(string $dsn): ?self
    {
        $parts = parse_url(trim($dsn));
        if (! is_array($parts) || empty($parts['host']) || empty($parts['user'])) {
            return null;
        }

        $user = rawurldecode((string) $parts['user']);
        $pass = isset($parts['pass']) ? rawurldecode((string) $parts['pass']) : '';
        $key = $user;
        if ($pass !== '' && ! str_starts_with($user, 'btk_')) {
            $key = 'btk_'.$user.'_'.$pass;
        }

        $scheme = $parts['scheme'] ?? 'http';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $url = $scheme.'://'.$parts['host'].$port.'/api/v1/ingest';

        return new self($url, $key);
    }
}
