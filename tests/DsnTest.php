<?php

declare(strict_types=1);

namespace Ciplnew\BugTracking\Tests;

use Ciplnew\BugTracking\Dsn;
use PHPUnit\Framework\TestCase;

final class DsnTest extends TestCase
{
    public function testParsesOpaqueKeyDsn(): void
    {
        $dsn = Dsn::parse('https://btk_abc123_def456@appradar.colanapps.in/1');

        $this->assertNotNull($dsn);
        $this->assertSame('https://appradar.colanapps.in/api/v1/ingest', $dsn->ingestUrl);
        $this->assertSame('btk_abc123_def456', $dsn->apiKey);
    }

    public function testParsesPrefixSecretDsn(): void
    {
        $dsn = Dsn::parse('http://abc123:def456@127.0.0.1:8080/42');

        $this->assertNotNull($dsn);
        $this->assertSame('http://127.0.0.1:8080/api/v1/ingest', $dsn->ingestUrl);
        $this->assertSame('btk_abc123_def456', $dsn->apiKey);
    }

    public function testUrlWithoutApiPathGetsIngestSuffix(): void
    {
        $dsn = Dsn::fromOptions([
            'url' => 'https://appradar.colanapps.in',
            'key' => 'btk_abc_def',
        ]);

        $this->assertSame('https://appradar.colanapps.in/api/v1/ingest', $dsn->ingestUrl);
        $this->assertSame('btk_abc_def', $dsn->apiKey);
    }
}
