<?php

namespace Tests\Unit\Tests\Budget;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Budget\ChangedTests;
use Tests\TestCase;

#[Group('TestBudget')]
final class ChangedTestsTest extends TestCase
{
    /**
     * @param array<string, string> $expected
     */
    #[Test]
    #[DataProvider('compare_givenTwoVersions_returnsTheMethodsThatDiffer_dataProvider')]
    public function compare_givenTwoVersions_returnsTheMethodsThatDiffer(?string $before, string $after, array $expected): void
    {
        // Act
        $changes = ChangedTests::compare(
            $before === null ? null : sprintf('<?php final class FooTest { %s }', $before),
            sprintf('<?php final class FooTest { %s }', $after),
        );

        // Assert
        $this->assertSame($expected, $changes);
    }

    /**
     * @return array<string, array{?string, string, array<string, string>}>
     */
    public static function compare_givenTwoVersions_returnsTheMethodsThatDiffer_dataProvider(): array
    {
        $method = '#[Test] public function a(): void { $this->b(1); }';

        return [
            'a new file'           => [null, $method, ['a' => ChangedTests::ADDED]],
            'a new method'         => [$method, sprintf('%s public function c(): void {}', $method), ['c' => ChangedTests::ADDED]],
            'another body'         => [$method, str_replace('1', '2', $method), ['a' => ChangedTests::CHANGED]],
            'another attribute'    => [$method, str_replace('#[Test]', '#[Test, Slow]', $method), ['a' => ChangedTests::CHANGED]],
            'other indentation'    => [$method, str_replace('{ ', "{\n        ", $method), []],
            'another method above' => [$method, sprintf('private int $x = 1; %s', $method), []],
        ];
    }
}
