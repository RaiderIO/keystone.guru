<?php

namespace Tests\Unit\App\Logic\Utils;

use App\Logic\Utils\Counter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\VarDumper\VarDumper;
use Tests\TestCase;

#[Group('Counter')]
final class CounterTest extends TestCase
{
    /** @var list<mixed> */
    private array $dumped = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->dumped = [];
        VarDumper::setHandler(function (mixed $var): void {
            $this->dumped[] = $var;
        });
    }

    protected function tearDown(): void
    {
        VarDumper::setHandler(null);

        parent::tearDown();
    }

    #[Test]
    public function dump_givenCounterIncreasedThreeTimes_dumpsNameAndCount(): void
    {
        // Arrange
        $name = uniqid('counter-test-', true);
        Counter::increase($name);
        Counter::increase($name);
        Counter::increase($name);

        // Act
        Counter::dump($name);

        // Assert
        $this->assertSame([sprintf('%s 3x', $name)], $this->dumped);
    }

    #[Test]
    public function dump_givenCounterIncreasedOnce_dumpsCountOfOne(): void
    {
        // Arrange
        $name = uniqid('counter-test-', true);
        Counter::increase($name);

        // Act
        Counter::dump($name);

        // Assert
        $this->assertSame([sprintf('%s 1x', $name)], $this->dumped);
    }

    #[Test]
    public function dump_givenUnknownCounter_dumpsZeroCount(): void
    {
        // Arrange
        $name = uniqid('counter-test-unknown-', true);

        // Act
        Counter::dump($name);

        // Assert
        $this->assertSame([sprintf('%s 0x', $name)], $this->dumped);
    }

    #[Test]
    public function dumpAll_givenTwoCounters_dumpsEachCounter(): void
    {
        // Arrange
        $first  = uniqid('counter-test-first-', true);
        $second = uniqid('counter-test-second-', true);
        Counter::increase($first);
        Counter::increase($second);
        Counter::increase($second);

        // Act
        Counter::dumpAll();

        // Assert
        $this->assertSame(array_values(Counter::getAll()), $this->dumped);
        $this->assertContains(sprintf('%s 1x', $first), $this->dumped);
        $this->assertContains(sprintf('%s 2x', $second), $this->dumped);
    }
}
