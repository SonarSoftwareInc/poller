<?php

namespace Poller\Tests\Services;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Poller\Services\SonarInstance;

class SonarInstanceTest extends TestCase
{
    private string|false $originalSuffix;

    protected function setUp(): void
    {
        // The test rig sets this variable, so start every test from the production default.
        $this->originalSuffix = getenv(SonarInstance::DOMAIN_SUFFIX_ENV);
        putenv(SonarInstance::DOMAIN_SUFFIX_ENV);
    }

    protected function tearDown(): void
    {
        if ($this->originalSuffix === false) {
            putenv(SonarInstance::DOMAIN_SUFFIX_ENV);
        } else {
            putenv(SonarInstance::DOMAIN_SUFFIX_ENV . '=' . $this->originalSuffix);
        }
    }

    public function testBuildsUrlUnderTheSonarDomain(): void
    {
        $this->assertSame('https://example.sonar.software', SonarInstance::url('example'));
    }

    public function testNormalizesCaseAndWhitespace(): void
    {
        $this->assertSame('https://my-isp2.sonar.software', SonarInstance::url('  My-ISP2 '));
        // Surrounding whitespace and control characters are stripped, never passed through.
        $this->assertSame('https://example.sonar.software', SonarInstance::url("example\n\0"));
    }

    /**
     * Each of these would send the poller, and the credentials typed into the login form,
     * to a host outside the Sonar domain if it were concatenated into the URL.
     */
    public static function hostileNames(): array
    {
        return [
            'query string' => ['evil.example/x?'],
            'fragment' => ['evil.example#'],
            'path' => ['evil.example/'],
            'userinfo' => ['user@evil.example'],
            'port' => ['evil.example:8443'],
            'dot' => ['evil.example'],
            'backslash' => ['evil.example\\'],
            'embedded newline' => ["example\nevil"],
            'embedded null byte' => ["exam\0ple"],
            'space' => ['exa mple'],
            'leading hyphen' => ['-example'],
            'trailing hyphen' => ['example-'],
            'underscore' => ['exa_mple'],
            'percent encoding' => ['example%2e'],
            'unicode' => ['exämple'],
            'empty' => [''],
            'too long' => [str_repeat('a', 64)],
        ];
    }

    #[DataProvider('hostileNames')]
    public function testRejectsAnythingThatIsNotASingleDnsLabel(string $name): void
    {
        $this->assertFalse(SonarInstance::isValidName($name));

        $this->expectException(InvalidArgumentException::class);
        SonarInstance::url($name);
    }

    public function testNamesMatchIgnoresCaseAndWhitespace(): void
    {
        $this->assertTrue(SonarInstance::namesMatch('Example ', 'example'));
        $this->assertFalse(SonarInstance::namesMatch('example', 'example2'));
    }

    public function testDomainSuffixCanBeOverriddenFromTheEnvironment(): void
    {
        putenv(SonarInstance::DOMAIN_SUFFIX_ENV . '=staging.example.test');

        $this->assertSame('https://example.staging.example.test', SonarInstance::url('example'));
    }

    public function testEmptyOverrideFallsBackToTheDefault(): void
    {
        putenv(SonarInstance::DOMAIN_SUFFIX_ENV . '=');

        $this->assertSame('sonar.software', SonarInstance::domainSuffix());
    }

    public function testInvalidOverrideIsRejected(): void
    {
        putenv(SonarInstance::DOMAIN_SUFFIX_ENV . '=evil.example/x?');

        $this->expectException(InvalidArgumentException::class);
        SonarInstance::domainSuffix();
    }
}
