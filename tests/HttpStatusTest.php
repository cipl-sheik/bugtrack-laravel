<?php

declare(strict_types=1);

namespace Ciplnew\BugTracking\Tests;

use Ciplnew\BugTracking\Client;
use Ciplnew\BugTracking\HttpStatus;
use Ciplnew\BugTracking\Options;
use Ciplnew\BugTracking\Transport;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class HttpStatusTest extends TestCase
{
    public function testMapsHttpExceptionStatus(): void
    {
        $this->assertSame(403, HttpStatus::fromThrowable(new ForbiddenException('denied')));
        $this->assertSame(404, HttpStatus::fromThrowable(new NotFoundHttpException('missing')));
        $this->assertTrue(HttpStatus::isError(422));
        $this->assertFalse(HttpStatus::isError(200));
    }

    public function testExceptionPayloadIncludesResponseStatus(): void
    {
        $client = $this->client();
        $payload = $client->exceptionPayload(new ForbiddenException('access denied'));

        $this->assertSame(403, $payload['response']['status']);
        $this->assertSame('403', $payload['tags']['http.status_code']);
        $this->assertSame(ForbiddenException::class, $payload['exception']['type']);
    }

    public function testCaptureHttpStatusSendsStatusOnlyEvent(): void
    {
        $sent = [];
        $transport = new Transport(function (string $url, string $key, array $payload) use (&$sent): int {
            $sent[] = $payload;

            return 202;
        });
        $client = $this->client($transport, ['report_http_in_cli' => true]);

        $client->captureHttpStatus(403);
        $client->captureHttpStatus(403);
        $client->captureHttpStatus(200);

        $this->assertCount(1, $sent);
        $this->assertSame(403, $sent[0]['response']['status']);
        $this->assertSame('HTTP 403', $sent[0]['exception']['type']);
        $this->assertSame('HTTP 403 Forbidden', $sent[0]['exception']['message']);
        $this->assertSame('403', $sent[0]['tags']['http.status_code']);
    }

    public function testCaptureHttpStatusSkipsSuccessAndCliByDefault(): void
    {
        $sent = 0;
        $transport = new Transport(function () use (&$sent): int {
            $sent++;

            return 202;
        });
        $client = $this->client($transport);

        $client->captureHttpStatus(200);
        $client->captureHttpStatus(500);

        $this->assertSame(0, $sent);
    }

    public function testGenericCliExceptionOmitsInferredStatus(): void
    {
        $client = $this->client();
        $payload = $client->exceptionPayload(new RuntimeException('boom'));

        $this->assertArrayNotHasKey('response', $payload);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function client(?Transport $transport = null, array $overrides = []): Client
    {
        $options = Options::fromEnvAndOverrides(array_merge([
            'url' => 'https://appradar.colanapps.in/api/v1/ingest',
            'key' => 'btk_test_key',
            'environment' => 'testing',
            'project_root' => dirname(__DIR__),
        ], $overrides));

        return new Client($options, $transport ?? new Transport(static fn () => 202));
    }
}

final class ForbiddenException extends RuntimeException
{
    public function getStatusCode(): int
    {
        return 403;
    }
}

final class NotFoundHttpException extends RuntimeException
{
}
