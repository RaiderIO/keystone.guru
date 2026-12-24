<?php

namespace Tests\Tier;

use LogicException;

/**
 * A light test reached for something only the booted application has.
 */
final class NeedsFullApplicationException extends LogicException
{
    public const string ADVICE = 'Declare the full tier on the test method or its class with #[Group(Tier::FULL)] (Tests\Tier\Tier), or inject a double.';

    /** @var array<int, self> */
    private static array $raised = [];

    /**
     * Records the refusal as well as returning it: code under test that catches every Throwable would otherwise
     * swallow it, and the test would pass on the error path.
     */
    public static function refuse(string $what): self
    {
        return self::$raised[] = new self(sprintf('A light test used %s, which the light runtime does not have. %s', $what, self::ADVICE));
    }

    /**
     * The refusals since the last call, which forgets them.
     *
     * @return array<int, self>
     */
    public static function takeRaised(): array
    {
        $raised       = self::$raised;
        self::$raised = [];

        return $raised;
    }
}
