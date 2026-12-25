<?php

namespace Tests\Budget;

use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Metadata\Api\Groups;
use ReflectionClass;
use Tests\Tier\Tier;

/**
 * A test in a process of its own (#[RunInSeparateProcess]) is recorded without its queries: they are counted over there.
 */
final class TestUsageRecorder
{
    private bool $hasPassed = false;

    public function __construct(private readonly string $directory)
    {
    }

    /**
     * PHPUnit reports a pass just before the end of the test, and nothing of the kind for any other outcome.
     */
    public function pass(): void
    {
        $this->hasPassed = true;
    }

    public function finish(TestMethod $test): void
    {
        $usage = new TestUsage(
            $test->className(),
            $test->methodName(),
            $test->nameWithClass(),
            substr((string)new ReflectionClass($test->className())->getFileName(), strlen(dirname(__DIR__, 2)) + 1),
            Tier::fromGroups(new Groups()->groups($test->className(), $test->methodName())),
            UsageCounter::queries(),
            round(UsageCounter::seconds(), 3),
            $this->hasPassed,
        );
        $this->hasPassed = false;

        if (!is_dir($this->directory)) {
            mkdir($this->directory, recursive: true);
        }
        file_put_contents(sprintf('%s/%d.jsonl', $this->directory, getmypid()), sprintf("%s\n", $usage->toJson()), FILE_APPEND);
    }
}
