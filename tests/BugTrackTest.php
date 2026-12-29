<?php

declare(strict_types=1);

namespace Ciplnew\BugTracking\Tests;

use Ciplnew\BugTracking\BugTrack;
use Ciplnew\BugTracking\Client;
use Ciplnew\BugTracking\Options;
use Ciplnew\BugTracking\Transport;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class BugTrackTest extends TestCase
{
    protected function tearDown(): void
    {
        BugTrack::setClient(null);
    }

    public function testFacadeCapturesThroughInjectedClient(): void
    {
        $sent = [];
        $client = new Client(
            Options::fromEnvAndOverrides([
                'url' => 'https://appradar.colanapps.in/api/v1/ingest',
                'key' => 'btk_test_key',
            ]),
            new Transport(function (string $url, string $key, array $payload) use (&$sent): int {
                $sent[] = [$url, $key, $payload];

                return 202;
            }),
        );
        BugTrack::setClient($client);
        BugTrack::setUser(['id' => 9, 'email' => 'dev@example.com']);
        BugTrack::captureException(new RuntimeException('facade boom'));

        $this->assertCount(1, $sent);
        $this->assertSame('https://appradar.colanapps.in/api/v1/ingest', $sent[0][0]);
        $this->assertSame('btk_test_key', $sent[0][1]);
        $this->assertSame('9', $sent[0][2]['user']['id']);
        $this->assertSame('facade boom', $sent[0][2]['exception']['message']);
    }

    public function testLegacyPhpNamespaceAliasExists(): void
    {
        $this->assertTrue(class_exists(\Ciplnew\BugTrackingPhp\BugTrack::class));
        $this->assertTrue(is_a(\Ciplnew\BugTrackingPhp\BugTrack::class, BugTrack::class, true));
    }
}
