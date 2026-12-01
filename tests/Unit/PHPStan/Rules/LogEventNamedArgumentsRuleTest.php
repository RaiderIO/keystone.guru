<?php

namespace Tests\Unit\PHPStan\Rules;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\PHPStan\Rules\LogEventNamedArgumentsRule;

/**
 * Extends PHPStan's RuleTestCase rather than a Tests\TestCases base: the rule is exercised through PHPStan's own
 * analyser, which needs no Laravel application.
 *
 * @extends RuleTestCase<LogEventNamedArgumentsRule>
 */
#[Group('Logging')]
#[Group('EventStructuredLogging')]
#[Group('PHPStan')]
class LogEventNamedArgumentsRuleTest extends RuleTestCase
{
    #[Test]
    public function processNode_givenLogEventCalls_reportsOnlyThePositionalArguments(): void
    {
        // Arrange
        $message = static fn(string $event) => sprintf(
            'Log event %s() must be called with named arguments only: they become the log context keys.',
            $event,
        );

        // Act + Assert
        $this->analyse([__DIR__ . '/data/log-event-calls.php'], [
            [$message('somethingWarned'), 20],
            [$message('somethingBroke'), 22],
            [$message('somethingWarned'), 23],
            [$message('somethingWarned'), 24],
        ]);
    }

    protected function getRule(): Rule
    {
        return new LogEventNamedArgumentsRule();
    }
}
