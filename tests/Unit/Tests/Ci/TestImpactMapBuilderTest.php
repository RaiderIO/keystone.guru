<?php

namespace Tests\Unit\Tests\Ci;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Ci\TestImpactMapBuilder;

#[Group('TestImpactMap')]
class TestImpactMapBuilderTest extends TestCase
{
    private const string ROOT = '/home/runner/work/keystone.guru/keystone.guru';

    #[Test]
    public function build_givenLineCoverage_returnsTestClassesPerRelativeFile(): void
    {
        // Arrange
        $lineCoverage = [
            sprintf('%s/app/Service/DungeonRoute/DungeonRouteService.php', self::ROOT) => [
                10 => ['Tests\Feature\Service\DungeonRouteServiceTest::create_givenRoute_returnsRoute'],
                11 => [
                    'Tests\Feature\Service\DungeonRouteServiceTest::create_givenRoute_returnsRoute',
                    'Tests\Feature\Controller\DungeonRouteControllerTest::store_givenData_returnsOk#with key',
                ],
                12 => null,
            ],
        ];

        // Act
        $map = new TestImpactMapBuilder()->build($lineCoverage, self::ROOT, 'abc123', new DateTimeImmutable('2026-12-03T03:00:00+00:00'));

        // Assert
        $this->assertSame([
            'version'     => 1,
            'commit'      => 'abc123',
            'generatedAt' => '2026-12-03T03:00:00+00:00',
            'files'       => [
                'app/Service/DungeonRoute/DungeonRouteService.php' => [
                    'Tests\Feature\Controller\DungeonRouteControllerTest',
                    'Tests\Feature\Service\DungeonRouteServiceTest',
                ],
            ],
        ], $map);
    }

    #[Test]
    public function build_givenFileNoTestExecuted_returnsFileWithNoTestClasses(): void
    {
        // Arrange
        $lineCoverage = [
            sprintf('%s/app/Models/Unused.php', self::ROOT) => [
                5 => [],
                6 => null,
            ],
        ];

        // Act
        $map = new TestImpactMapBuilder()->build($lineCoverage, self::ROOT, 'abc123', new DateTimeImmutable());

        // Assert
        $this->assertSame(['app/Models/Unused.php' => []], $map['files']);
    }

    #[Test]
    public function build_givenFileOutsideRoot_returnsMapWithoutThatFile(): void
    {
        // Arrange
        $lineCoverage = [
            '/tmp/elsewhere/app/Foo.php'                => [1 => ['Tests\Unit\FooTest::a_givenB_returnsC']],
            sprintf('%s/app/Bar.php', self::ROOT)       => [1 => ['Tests\Unit\BarTest::a_givenB_returnsC']],
            sprintf('%s-other/app/Baz.php', self::ROOT) => [1 => ['Tests\Unit\BazTest::a_givenB_returnsC']],
        ];

        // Act
        $map = new TestImpactMapBuilder()->build($lineCoverage, sprintf('%s/', self::ROOT), 'abc123', new DateTimeImmutable());

        // Assert
        $this->assertSame(['app/Bar.php' => ['Tests\Unit\BarTest']], $map['files']);
    }

    #[Test]
    public function build_givenTestIdWithoutClass_returnsMapWithoutThatId(): void
    {
        // Arrange
        $lineCoverage = [
            sprintf('%s/app/Bar.php', self::ROOT) => [
                1 => ['tests/some.phpt', '::orphan', 'Tests\Unit\BarTest::a_givenB_returnsC'],
            ],
        ];

        // Act
        $map = new TestImpactMapBuilder()->build($lineCoverage, self::ROOT, 'abc123', new DateTimeImmutable());

        // Assert
        $this->assertSame(['app/Bar.php' => ['Tests\Unit\BarTest']], $map['files']);
    }
}
