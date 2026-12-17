<?php

namespace Poller\Services;

use InvalidArgumentException;

/**
 * Builds the URL of a Sonar instance from its instance name.
 *
 * The instance name is the only part that comes from user input or stored settings, so it is
 * restricted to a single DNS label. Anything else (a dot, slash, '?', '#', '@', ':' ...) could
 * point the poller at a host outside the Sonar domain.
 */
class SonarInstance
{
    public const DEFAULT_DOMAIN_SUFFIX = 'sonar.software';

    /**
     * Server-side override of the domain instances live under, for development and testing.
     * This is read from the environment only and can never be set through the web UI.
     */
    public const DOMAIN_SUFFIX_ENV = 'SONAR_DOMAIN_SUFFIX';

    private const NAME_PATTERN = '/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/';
    private const SUFFIX_PATTERN = '/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/';

    public static function normalizeName(string $name): string
    {
        return strtolower(trim($name));
    }

    public static function isValidName(string $name): bool
    {
        return preg_match(self::NAME_PATTERN, self::normalizeName($name)) === 1;
    }

    public static function domainSuffix(): string
    {
        $suffix = getenv(self::DOMAIN_SUFFIX_ENV);
        if ($suffix === false || trim($suffix) === '') {
            return self::DEFAULT_DOMAIN_SUFFIX;
        }

        $suffix = strtolower(trim($suffix));
        if (preg_match(self::SUFFIX_PATTERN, $suffix) !== 1) {
            throw new InvalidArgumentException(
                self::DOMAIN_SUFFIX_ENV . ' is not a valid domain name.'
            );
        }

        return $suffix;
    }

    /**
     * @throws InvalidArgumentException if the name is not a valid instance name
     */
    public static function url(string $name): string
    {
        if (!self::isValidName($name)) {
            throw new InvalidArgumentException(
                'The Sonar instance name may only contain letters, numbers and hyphens.'
            );
        }

        return 'https://' . self::normalizeName($name) . '.' . self::domainSuffix();
    }

    public static function namesMatch(string $a, string $b): bool
    {
        return self::normalizeName($a) === self::normalizeName($b);
    }
}
