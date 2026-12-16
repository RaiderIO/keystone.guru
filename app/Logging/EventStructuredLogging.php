<?php

namespace App\Logging;

use App\Logging\Attributes\LogEvent;
use BadMethodCallException;
use Illuminate\Support\Str;
use Monolog\Level;
use ReflectionClass;

/**
 * StructuredLogging whose events are declared once, on the interface, instead of once per method on the interface
 * and once on the implementation: a #[LogEvent] attribute gives the name and level, a @method annotation gives the
 * typed signature. The implementation is an empty subclass.
 *
 * The message is the declaring interface's name without the Interface suffix, plus the event name: an event a parent
 * interface declares keeps its parent's message when a subclass logs it, as __METHOD__ did in a hand-written method.
 *
 * Events must be called with named arguments - the argument names become the context keys (and the Sentry
 * fingerprint keys such as exceptionClass), exactly as the parameter names do for a hand-written method.
 */
abstract class EventStructuredLogging extends StructuredLogging implements EventStructuredLoggingInterface
{
    /** @var array<class-string, array<string, array{Level, string}>> Event name => level and message, per concrete class. Immutable once built, so safe under Octane. */
    private static array $events = [];

    /**
     * @param array<int|string, mixed> $arguments
     */
    public function __call(string $name, array $arguments): void
    {
        $event = self::resolveEvents(static::class)[$name] ?? null;
        if ($event === null) {
            throw new BadMethodCallException(sprintf('%s has no #[LogEvent] named "%s"', static::class, $name));
        }

        [$level, $functionName] = $event;
        $context                = $this->toContext($name, $arguments);

        if (str_ends_with($name, 'Start')) {
            $this->start($functionName, $context);
        } elseif (str_ends_with($name, 'End')) {
            $this->end($functionName, $context);
        } else {
            match ($level) {
                Level::Debug     => $this->debug($functionName, $context),
                Level::Info      => $this->info($functionName, $context),
                Level::Notice    => $this->notice($functionName, $context),
                Level::Warning   => $this->warning($functionName, $context),
                Level::Error     => $this->error($functionName, $context),
                Level::Critical  => $this->critical($functionName, $context),
                Level::Alert     => $this->alert($functionName, $context),
                Level::Emergency => $this->emergency($functionName, $context),
            };
        }
    }

    /**
     * @param array<int|string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function toContext(string $name, array $arguments): array
    {
        if (empty($arguments)) {
            return [];
        }

        if (array_is_list($arguments) && config('app.debug')) {
            throw new BadMethodCallException(sprintf('%s::%s must be called with named arguments', static::class, $name));
        }

        $context = [];
        foreach ($arguments as $key => $value) {
            $context[is_int($key) ? sprintf('argument%d', $key) : $key] = $value;
        }

        return $context;
    }

    /**
     * @param class-string $class
     *
     * @return array<string, array{Level, string}>
     */
    private static function resolveEvents(string $class): array
    {
        if (isset(self::$events[$class])) {
            return self::$events[$class];
        }

        $events = [];
        foreach ((new ReflectionClass($class))->getInterfaces() as $interface) {
            $declaringClass = Str::replaceEnd('Interface', '', $interface->getName());
            foreach ($interface->getAttributes(LogEvent::class) as $attribute) {
                $event                = $attribute->newInstance();
                $events[$event->name] = [$event->level, sprintf('%s::%s', $declaringClass, $event->name)];
            }
        }

        return self::$events[$class] = $events;
    }
}
