<?php

declare(strict_types=1);

namespace Ciplnew\BugTracking\Tests;

use Ciplnew\BugTracking\Client;
use Ciplnew\BugTracking\Options;
use Ciplnew\BugTracking\Transport;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ClientTest extends TestCase
{
    public function testExceptionPayloadMatchesIngestContract(): void
    {
        $client = $this->client();
        $client->scope()->setUser(['id' => '7', 'email' => 'a@b.c']);
        $client->scope()->setTag('queue', 'billing');
        $client->scope()->addBreadcrumb('app', 'checkout started');

        try {
            throw new RuntimeException('payment gateway timeout');
        } catch (RuntimeException $e) {
            $payload = $client->exceptionPayload($e);
        }

        $this->assertSame('RuntimeException', $payload['exception']['type']);
        $this->assertSame('payment gateway timeout', $payload['exception']['message']);
        $this->assertSame('php', $payload['platform']);
        $this->assertSame('bugtrack', $payload['sdk']['name']);
        $this->assertSame('7', $payload['user']['id']);
        $this->assertSame('billing', $payload['tags']['queue']);
        $this->assertNotEmpty($payload['stacktrace']);
        $this->assertArrayHasKey('context_line', $payload['stacktrace'][0]);
        $this->assertArrayHasKey('error_file_details', $payload['extra']);
        $this->assertNotEmpty($payload['event_id']);
    }

    public function testCaptureSendsOncePerException(): void
    {
        $sent = [];
        $transport = new Transport(function (string $url, string $key, array $payload) use (&$sent): int {
            $sent[] = $payload;

            return 202;
        });
        $client = $this->client($transport);
        $exception = new RuntimeException('boom');

        $client->captureException($exception);
        $client->captureException($exception);

        $this->assertCount(1, $sent);
        $this->assertSame(202, $client->lastHttpStatus());
        $this->assertSame('RuntimeException', $sent[0]['exception']['type']);
    }

    public function testBeforeSendCanDropEvent(): void
    {
        $sent = 0;
        $transport = new Transport(function () use (&$sent): int {
            $sent++;

            return 202;
        });
        $options = Options::fromEnvAndOverrides([
            'url' => 'https://appradar.colanapps.in/api/v1/ingest',
            'key' => 'btk_test_key',
            'before_send' => static fn () => null,
        ]);
        $client = new Client($options, $transport);
        $client->captureException(new RuntimeException('drop me'));

        $this->assertSame(0, $sent);
    }

    public function testIgnoredExceptionIsNotSent(): void
    {
        $sent = 0;
        $transport = new Transport(function () use (&$sent): int {
            $sent++;

            return 202;
        });
        $options = Options::fromEnvAndOverrides([
            'url' => 'https://appradar.colanapps.in/api/v1/ingest',
            'key' => 'btk_test_key',
            'ignore_exceptions' => [RuntimeException::class],
        ]);
        $client = new Client($options, $transport);
        $client->captureException(new RuntimeException('ignored'));

        $this->assertSame(0, $sent);
    }

    private function client(?Transport $transport = null): Client
    {
        $options = Options::fromEnvAndOverrides([
            'url' => 'https://appradar.colanapps.in/api/v1/ingest',
            'key' => 'btk_test_key',
            'environment' => 'testing',
            'project_root' => dirname(__DIR__),
        ]);

        return new Client($options, $transport ?? new Transport(static fn () => 202));
    }
}
