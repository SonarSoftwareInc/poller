<?php

namespace Poller\Tests\Services;

use PHPUnit\Framework\TestCase;
use Poller\Services\Log;

class LogTest extends TestCase
{
    public function testTestsDoNotWriteToTheRealLog(): void
    {
        $realLog = realpath(__DIR__ . '/../../logs') . '/poller.log';
        $marker = 'log-test-' . bin2hex(random_bytes(6));

        (new Log())->error($marker);

        $this->assertNotSame($realLog, Log::path());
        $this->assertStringContainsString($marker, file_get_contents(Log::path()));
        if (is_file($realLog)) {
            $this->assertStringNotContainsString($marker, file_get_contents($realLog));
        }
    }

    public function testDefaultsToTheLogTheWebUiReads(): void
    {
        $override = getenv('SONAR_POLLER_LOG_PATH');
        putenv('SONAR_POLLER_LOG_PATH');
        try {
            $this->assertStringEndsWith('/logs/poller.log', Log::path());
        } finally {
            putenv('SONAR_POLLER_LOG_PATH=' . $override);
        }
    }
}
