<?php

namespace Tests\Unit\Tests\Ci;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Ci\RenderedViewRecorder;

#[Group('TestImpactMap')]
class RenderedViewRecorderTest extends TestCase
{
    #[Test]
    public function testClassesByPath_givenViewsCreatedInTests_returnsEachTestClassOnce(): void
    {
        // Arrange
        $recorder = new RenderedViewRecorder();
        foreach (['Tests\Unit\FooTest', 'Tests\Unit\FooTest', 'Tests\Unit\BarTest'] as $testClass) {
            $recorder->startTest($testClass);
            $recorder->record('/views/layout.blade.php');
            $recorder->finishTest();
        }

        // Act
        $testClassesByPath = $recorder->testClassesByPath();

        // Assert
        $this->assertSame(['/views/layout.blade.php' => ['Tests\Unit\FooTest', 'Tests\Unit\BarTest']], $testClassesByPath);
    }

    #[Test]
    public function testClassesByPath_givenViewAlsoCreatedOutsideATest_returnsNoTestClassesForThatView(): void
    {
        // Arrange
        $recorder = new RenderedViewRecorder();
        $recorder->startTest('Tests\Unit\FooTest');
        $recorder->record('/views/layout.blade.php');
        $recorder->record('/views/page.blade.php');
        $recorder->finishTest();
        $recorder->record('/views/layout.blade.php');

        // Act
        $testClassesByPath = $recorder->testClassesByPath();

        // Assert
        $this->assertSame(['/views/page.blade.php' => ['Tests\Unit\FooTest']], $testClassesByPath);
    }
}
