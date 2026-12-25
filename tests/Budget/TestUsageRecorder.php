<?php

namespace Tests\Budget;

use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Metadata\Api\Groups;
use ReflectionClass;
use Tests\Tier\Tier;

/**
 * A test in a process of its own (#[RunInSeparateProcess]) is recorded without its queries: they are counted over there.
 */
final readonly class TestUsageRecorder
{
    public function __construct(private string $directory)
    {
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
        );

        if (!is_dir($this->directory)) {
            mkdir($this->directory, recursive: true);
        }
        file_put_contents(sprintf('%s/%d.jsonl', $this->directory, getmypid()), sprintf("%s\n", $usage->toJson()), FILE_APPEND);
    }
}
