<?php

declare(strict_types=1);

namespace Ciplnew\BugTracking\Tests;

use Ciplnew\BugTracking\Framework\Detector;
use PHPUnit\Framework\TestCase;

final class DetectorTest extends TestCase
{
    public function testDefaultsToCorePhpWhenNoFrameworkIsLoaded(): void
    {
        $this->assertSame('php', Detector::detect());
        $this->assertFalse(Detector::isLaravel());
        $this->assertFalse(Detector::isSymfony());
        $this->assertFalse(Detector::isCodeIgniter4());
        $this->assertFalse(Detector::isCodeIgniter3());
    }
}
