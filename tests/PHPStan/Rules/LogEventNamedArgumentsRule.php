<?php

namespace Tests\PHPStan\Rules;

use App\Logging\EventStructuredLoggingInterface;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;

/**
 * A log event on an EventStructuredLogging interface takes its context keys from the argument names. A positional
 * argument passes the @method type check, then logs as argumentN in production - losing the keys the Sentry
 * fingerprint relies on - so it is rejected here instead.
 *
 * A nullsafe call is covered too: PHPStan also visits it as a plain MethodCall.
 *
 * @implements Rule<MethodCall>
 */
final class LogEventNamedArgumentsRule implements Rule
{
    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->name instanceof Identifier) {
            return [];
        }

        $eventName    = $node->name->toString();
        $calledOnType = TypeCombinator::removeNull($scope->getType($node->var));
        if (!$calledOnType->isObject()->yes()
            || !new ObjectType(EventStructuredLoggingInterface::class)->isSuperTypeOf($calledOnType)->yes()
            || !$calledOnType->hasMethod($eventName)->yes()) {
            return [];
        }

        // A log event is a @method of an event logging interface: real methods (addContext(), __call() itself) and
        // another type's @method (a mock's method()) are not
        $declaringClass = $calledOnType->getMethod($eventName, $scope)->getDeclaringClass();
        if (!$declaringClass->implementsInterface(EventStructuredLoggingInterface::class)
            || $declaringClass->getNativeReflection()->hasMethod($eventName)) {
            return [];
        }

        foreach ($node->getArgs() as $argument) {
            if ($argument->name === null) {
                return [
                    RuleErrorBuilder::message(sprintf(
                        'Log event %s() must be called with named arguments only: they become the log context keys.',
                        $eventName,
                    ))
                        ->identifier('keystoneGuru.logEventPositionalArgument')
                        ->line($argument->getStartLine())
                        ->build(),
                ];
            }
        }

        return [];
    }
}
