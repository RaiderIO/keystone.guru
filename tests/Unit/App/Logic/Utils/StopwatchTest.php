<?php

namespace Tests\Unit\App\Logic\Utils;

use App\Logic\Utils\Stopwatch;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\VarDumper\VarDumper;
use Tests\TestCase;

#[Group('Stopwatch')]
final class StopwatchTest extends TestCase
{
    /** @var list<mixed> */
    private array $dumped = [];

    protected function setUp(): void
    {
        parent::setUp();

        Stopwatch::clear();
        $this->dumped = [];
        VarDumper::setHandler(function (mixed $var): void {
            $this->dumped[] = $var;
        });
    }

    protected function tearDown(): void
    {
        VarDumper::setHandler(null);
        Stopwatch::clear();

        parent::tearDown();
    }

    #[Test]
    public function clear_givenRunningTimers_returnsNoTimers(): void
    {
        // Arrange
        Stopwatch::start('first');
        Stopwatch::start('second');
        Stopwatch::pause('second');

        // Act
        Stopwatch::clear();

        // Assert
        $this->assertSame([], Stopwatch::getAll());
        $this->assertSame(0.0, Stopwatch::elapsed('first'));
    }

    #[Test]
    public function clear_givenNoTimers_returnsNoTimers(): void
    {
        // Act
        Stopwatch::clear();

        // Assert
        $this->assertSame([], Stopwatch::getAll());
    }

    #[Test]
    public function dump_givenNamedTimerStartedTwice_dumpsNameElapsedAndCount(): void
    {
        // Arrange
        Stopwatch::start('parse');
        Stopwatch::pause('parse');
        Stopwatch::start('parse');

        // Act
        Stopwatch::dump('parse');

        // Assert
        $this->assertCount(1, $this->dumped);
        $this->assertMatchesRegularExpression('/^Elapsed time \(parse\): [0-9.E+-]+ ms \(2x\)$/', $this->dumped[0]);
    }

    #[Test]
    public function dump_givenDefaultTimer_dumpsWithoutName(): void
    {
        // Arrange
        Stopwatch::start();

        // Act
        Stopwatch::dump();

        // Assert
        $this->assertCount(1, $this->dumped);
        $this->assertMatchesRegularExpression('/^Elapsed time: [0-9.E+-]+ ms \(1x\)$/', $this->dumped[0]);
    }

    #[Test]
    public function dump_givenUnknownTimer_dumpsZeroElapsedAndCount(): void
    {
        // Act
        Stopwatch::dump('missing');

        // Assert
        $this->assertSame(['Elapsed time (missing): 0 ms (0x)'], $this->dumped);
    }

    #[Test]
    public function dumpAll_givenTwoTimers_dumpsEachInStartOrder(): void
    {
        // Arrange
        Stopwatch::start('first');
        Stopwatch::start('second');

        // Act
        Stopwatch::dumpAll();

        // Assert
        $this->assertCount(2, $this->dumped);
        $this->assertStringStartsWith('Elapsed time (first): ', $this->dumped[0]);
        $this->assertStringStartsWith('Elapsed time (second): ', $this->dumped[1]);
    }

    #[Test]
    public function dumpAll_givenNoTimers_dumpsNothing(): void
    {
        // Act
        Stopwatch::dumpAll();

        // Assert
        $this->assertSame([], $this->dumped);
    }
}
