<?php

declare(strict_types=1);

namespace Ciplnew\BugTracking\Tests;

use Ciplnew\BugTracking\Client;
use Ciplnew\BugTracking\Dsn;
use Ciplnew\BugTracking\Options;
use Ciplnew\BugTracking\Transaction;
use Ciplnew\BugTracking\Transport;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PerformanceTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('BUGTRACK_TRACES_SAMPLE_RATE');
    }

    public function testTransactionPayloadMatchesPerformanceContract(): void
    {
        $transaction = new Transaction('GET /orders/{id}', 1767000000.25, 'get');
        $transaction->finish(200, 1767000000.75);

        $payload = $transaction->toPayload('staging', '1.4.2', ['framework' => 'laravel']);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $payload['trace_id']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $payload['transaction_id']);
        $this->assertSame('GET /orders/{id}', $payload['transaction_name']);
        $this->assertSame('http.server', $payload['operation']);
        $this->assertSame(500, $payload['duration_ms']);
        $this->assertSame('ok', $payload['status']);
        $this->assertSame('staging', $payload['environment']);
        $this->assertSame('1.4.2', $payload['release']);
        $this->assertSame('GET', $payload['http_method']);
        $this->assertSame(200, $payload['http_status_code']);
        $this->assertSame(['framework' => 'laravel'], $payload['tags']);
        $this->assertSame('2025-12-29T09:20:00.250000Z', $payload['started_at']);
        $this->assertSame('2025-12-29T09:20:00.750000Z', $payload['ended_at']);
        $this->assertArrayNotHasKey('spans', $payload);
    }

    public function testServerErrorStatusMarksTransactionAsError(): void
    {
        $failed = new Transaction('POST /pay', 10.0, 'POST');
        $failed->finish(503, 10.1);
        $this->assertSame('error', $failed->toPayload()['status']);

        $notFound = new Transaction('GET /missing', 10.0, 'GET');
        $notFound->finish(404, 10.1);
        $this->assertSame('ok', $notFound->toPayload()['status']);
    }

    public function testPayloadOmitsEmptyFieldsAndCapsTheName(): void
    {
        $transaction = new Transaction(str_repeat('a', 400), 10.0);
        $transaction->finish(null, 5.0);
        $payload = $transaction->toPayload();

        $this->assertSame(255, strlen($payload['transaction_name']));
        $this->assertSame(0, $payload['duration_ms']);
        $this->assertSame('production', $payload['environment']);
        $this->assertArrayNotHasKey('release', $payload);
        $this->assertArrayNotHasKey('http_method', $payload);
        $this->assertArrayNotHasKey('http_status_code', $payload);
        $this->assertArrayNotHasKey('tags', $payload);
    }

    public function testPerformanceUrlIsDerivedFromIngestUrl(): void
    {
        $this->assertSame(
            'https://appradar.colanapps.in/api/v1/performance/transactions',
            Dsn::fromOptions(['url' => 'https://appradar.colanapps.in/api/v1/ingest'])->performanceUrl()
        );
        $this->assertSame(
            'https://appradar.colanapps.in/api/v1/performance/transactions',
            Dsn::fromOptions(['url' => 'https://appradar.colanapps.in/'])->performanceUrl()
        );
        $this->assertSame(
            'https://host.test/radar/api/v1/performance/transactions',
            Dsn::fromOptions(['url' => 'https://host.test/radar/api/v1/ingest/'])->performanceUrl()
        );
        $this->assertSame(
            'http://127.0.0.1:8095/api/v1/performance/transactions',
            Dsn::fromOptions(['dsn' => 'http://btk_abc_secret@127.0.0.1:8095/3'])->performanceUrl()
        );
        $this->assertSame(
            'https://host.test:8443/api/v1/performance/transactions',
            Dsn::fromOptions(['url' => 'https://host.test:8443/api/custom'])->performanceUrl()
        );
    }

    public function testTracingIsOffByDefault(): void
    {
        $sent = [];
        $client = $this->client($sent);

        $this->assertSame(0.0, $client->options()->tracesSampleRate());
        $this->assertNull($client->startTransaction());
        $this->assertFalse($client->finishTransaction(200));
        $this->assertSame([], $sent);
    }

    public function testSampleRateIsClampedAndReadFromEnv(): void
    {
        $this->assertSame(1.0, Options::fromEnvAndOverrides(['traces_sample_rate' => 7])->tracesSampleRate());
        $this->assertSame(0.0, Options::fromEnvAndOverrides(['traces_sample_rate' => -1])->tracesSampleRate());
        $this->assertSame(0.0, Options::fromEnvAndOverrides(['traces_sample_rate' => 'abc'])->tracesSampleRate());
        $this->assertSame(0.2, Options::fromEnvAndOverrides(['traces_sample_rate' => '0.2'])->tracesSampleRate());

        putenv('BUGTRACK_TRACES_SAMPLE_RATE=0.5');
        $this->assertSame(0.5, Options::fromEnvAndOverrides()->tracesSampleRate());
    }

    public function testFinishSendsOnceThroughInjectedSender(): void
    {
        $sent = [];
        $client = $this->client($sent, ['traces_sample_rate' => 1.0, 'release' => '2.1.0']);
        $client->scope()->setTransaction('GET /users/{id}');

        $transaction = $client->startTransaction(microtime(true) - 0.2);
        $this->assertInstanceOf(Transaction::class, $transaction);
        $this->assertSame($transaction, $client->startTransaction(), 'one transaction per request');
        $this->assertSame([], $sent, 'nothing is sent while the request is running');

        $this->assertTrue($client->finishTransaction(500));
        $this->assertFalse($client->finishTransaction(500), 'second finish must not send again');

        $this->assertCount(1, $sent);
        [$url, $key, $payload] = $sent[0];
        $this->assertSame('https://appradar.colanapps.in/api/v1/performance/transactions', $url);
        $this->assertSame('btk_test_key', $key);
        $this->assertSame('GET /users/{id}', $payload['transaction_name']);
        $this->assertSame(500, $payload['http_status_code']);
        $this->assertSame('error', $payload['status']);
        $this->assertSame('2.1.0', $payload['release']);
        $this->assertGreaterThanOrEqual(200, $payload['duration_ms']);
        $this->assertSame(0, $client->lastHttpStatus(), 'error-event status is left alone');
    }

    public function testUnsampledDecisionHoldsForTheWholeRequest(): void
    {
        $sent = [];
        $client = $this->client($sent, ['traces_sample_rate' => 0.000001]);

        // The first call decides; with a near-zero rate it is "no" and stays "no".
        mt_srand(1);
        $first = $client->startTransaction();
        for ($i = 0; $i < 50; $i++) {
            $this->assertSame($first, $client->startTransaction());
        }
        mt_srand();
    }

    public function testNothingIsSentWithoutKeyOrWhenDisabled(): void
    {
        $sent = [];
        $noKey = $this->client($sent, ['traces_sample_rate' => 1.0, 'key' => '']);
        $this->assertNull($noKey->startTransaction());

        $disabled = $this->client($sent, ['traces_sample_rate' => 1.0, 'enabled' => false]);
        $this->assertNull($disabled->startTransaction());
        $this->assertSame([], $sent);
    }

    public function testSenderFailureNeverThrows(): void
    {
        $client = new Client(
            Options::fromEnvAndOverrides([
                'url' => 'https://appradar.colanapps.in/api/v1/ingest',
                'key' => 'btk_test_key',
                'traces_sample_rate' => 1.0,
            ]),
            new Transport(static function (): int {
                throw new RuntimeException('network down');
            }),
        );

        $this->assertNotNull($client->startTransaction());
        $this->assertFalse($client->finishTransaction(200));
    }

    /**
     * @param list<array{0: string, 1: string, 2: array<string, mixed>}> $sent
     * @param array<string, mixed> $overrides
     */
    private function client(array &$sent, array $overrides = []): Client
    {
        return new Client(
            Options::fromEnvAndOverrides(array_merge([
                'url' => 'https://appradar.colanapps.in/api/v1/ingest',
                'key' => 'btk_test_key',
            ], $overrides)),
            new Transport(function (string $url, string $key, array $payload) use (&$sent): int {
                $sent[] = [$url, $key, $payload];

                return 202;
            }),
        );
    }
}
