<?php

namespace Tests\Tier;

use Illuminate\Contracts\Container\BindingResolutionException;
use LogicException;

/**
 * A light test reached for something only the booted application has.
 */
final class NeedsFullApplicationException extends LogicException
{
    public const string ADVICE = 'Declare the full tier on the test method or its class with #[Group(Tier::FULL)] (Tests\Tier\Tier), or inject a double.';

    /** @var array<int, self|BindingResolutionException> */
    private static array $raised = [];

    public static function refuse(string $what): self
    {
        $refusal = new self(sprintf('A light test used %s, which the light runtime does not have. %s', $what, self::ADVICE));
        self::record($refusal);

        return $refusal;
    }

    /**
     * Code under test that catches every Throwable would otherwise swallow the failure, and the test would pass on the
     * error path.
     */
    public static function record(self|BindingResolutionException $failure): void
    {
        self::$raised[] = $failure;
    }

    /**
     * The failures recorded since the last call, which forgets them.
     *
     * @return array<int, self|BindingResolutionException>
     */
    public static function takeRaised(): array
    {
        $raised       = self::$raised;
        self::$raised = [];

        return $raised;
    }
}
