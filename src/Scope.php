<?php

declare(strict_types=1);

namespace Ciplnew\BugTracking;

final class Scope
{
    /** @var array{id?: string, email?: string, username?: string}|null */
    private ?array $user = null;

    /** @var array<string, string> */
    private array $tags = [];

    /** @var array<string, mixed> */
    private array $extra = [];

    /** @var list<array<string, mixed>> */
    private array $breadcrumbs = [];

    private ?string $transaction = null;

    /** @param array{id?: string|int, email?: string, username?: string}|null $user */
    public function setUser(?array $user): void
    {
        if ($user === null) {
            $this->user = null;

            return;
        }

        $normalized = array_filter([
            'id' => isset($user['id']) ? (string) $user['id'] : null,
            'email' => isset($user['email']) ? (string) $user['email'] : null,
            'username' => isset($user['username']) ? (string) $user['username'] : null,
        ], static fn ($value) => $value !== null && $value !== '');

        $this->user = $normalized === [] ? null : $normalized;
    }

    /** @return array{id?: string, email?: string, username?: string}|null */
    public function user(): ?array
    {
        return $this->user;
    }

    public function setTag(string $key, string $value): void
    {
        $key = trim($key);
        if ($key === '') {
            return;
        }

        $this->tags[$key] = $value;
    }

    /** @return array<string, string> */
    public function tags(): array
    {
        return $this->tags;
    }

    public function setExtra(string $key, mixed $value): void
    {
        $key = trim($key);
        if ($key === '') {
            return;
        }

        $this->extra[$key] = $value;
    }

    /** @return array<string, mixed> */
    public function extra(): array
    {
        return $this->extra;
    }

    /**
     * @param array<string, mixed> $metadata
     */
    public function addBreadcrumb(string $category, string $message = '', array $metadata = [], string $level = 'info'): void
    {
        $this->breadcrumbs[] = array_filter([
            'timestamp' => gmdate('c'),
            'category' => $category,
            'message' => $message,
            'level' => $level,
            'data' => $metadata === [] ? null : $metadata,
        ], static fn ($value) => $value !== null && $value !== '');
    }

    /** @return list<array<string, mixed>> */
    public function breadcrumbs(int $max): array
    {
        if ($max <= 0) {
            return [];
        }

        return array_slice($this->breadcrumbs, -$max);
    }

    public function setTransaction(?string $transaction): void
    {
        $this->transaction = $transaction !== null && $transaction !== '' ? $transaction : null;
    }

    public function transaction(): ?string
    {
        return $this->transaction;
    }

    public function clearBreadcrumbs(): void
    {
        $this->breadcrumbs = [];
    }
}
