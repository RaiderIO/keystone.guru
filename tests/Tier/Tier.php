<?php

namespace Tests\Tier;

use LogicException;

/**
 * What a test runs on. A test that needs the booted application declares it, on the class or on the method, with
 * `#[Group(Tier::FULL)]`; phpunit.xml's TEST_DEFAULT_TIER says what a test without a declaration gets, unless
 * UndeclaredFullTests lists its class.
 *
 * The declaration is PHPUnit's own Group attribute, so --group and --exclude-group select by the same fact the
 * runtime is chosen by. PHPUnit reads it from the test's own class and method only: on a base class it does nothing.
 */
final class Tier
{
    /** The booted application: routes, views, the kernels, the database and the leak guard. */
    public const string FULL = 'full';

    /** A container with config, translator, facades and bindings (LightApplication); nothing booted, no database. */
    public const string LIGHT = 'light';

    public const string DEFAULT_TIER_VARIABLE = 'TEST_DEFAULT_TIER';

    private static bool $lightForced = false;

    private function __construct()
    {
    }

    /**
     * @param array<int, string> $groups The groups PHPUnit read for the test, its class's included
     */
    public static function fromGroups(array $groups, ?string $default = null): string
    {
        $declared = array_values(array_intersect([self::FULL, self::LIGHT], $groups));

        if (count($declared) > 1) {
            throw new LogicException(sprintf(
                'A test cannot be in both the "%s" and the "%s" group: declare one tier per test, on its method when the tests of its class differ.',
                self::FULL,
                self::LIGHT,
            ));
        }

        if (self::$lightForced) {
            return self::LIGHT;
        }

        return $declared[0] ?? self::validated($default ?? self::configuredDefault());
    }

    /**
     * For the rest of the process, whatever a test declares: how OverTierCheckExtension finds a needless declaration.
     */
    public static function forceLight(): void
    {
        self::$lightForced = true;
    }

    private static function configuredDefault(): string
    {
        $default = $_SERVER[self::DEFAULT_TIER_VARIABLE] ?? $_ENV[self::DEFAULT_TIER_VARIABLE] ?? getenv(self::DEFAULT_TIER_VARIABLE);

        return is_string($default) ? $default : '';
    }

    private static function validated(string $tier): string
    {
        if (!in_array($tier, [self::FULL, self::LIGHT], true)) {
            throw new LogicException(sprintf(
                '%s has to be "%s" or "%s", got "%s".',
                self::DEFAULT_TIER_VARIABLE,
                self::FULL,
                self::LIGHT,
                $tier,
            ));
        }

        return $tier;
    }
}
