<?php

namespace Tests\Unit\Tests\Ci;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Ci\FileCoverage;
use Tests\Ci\TestImpactMapBuilder;

#[Group('TestImpactMap')]
class TestImpactMapBuilderTest extends TestCase
{
    private const string ROOT = '/home/runner/work/keystone.guru/keystone.guru';

    private const string ROUTE_SERVICE_TEST = 'Tests\Feature\Service\DungeonRouteServiceTest';

    private const string ROUTE_CONTROLLER_TEST = 'Tests\Feature\Controller\DungeonRouteControllerTest';

    #[Test]
    public function build_givenLineCoverage_returnsTestClassesPerFileAndPerFunction(): void
    {
        // Arrange
        $file = new FileCoverage(
            sprintf('%s/app/Service/DungeonRoute/DungeonRouteService.php', self::ROOT),
            "<?php\n",
            [
                5  => [sprintf('%s::boot_givenApp_returnsService', self::ROUTE_CONTROLLER_TEST)],
                12 => [sprintf('%s::create_givenRoute_returnsRoute', self::ROUTE_SERVICE_TEST)],
                13 => [
                    sprintf('%s::create_givenRoute_returnsRoute', self::ROUTE_SERVICE_TEST),
                    sprintf('%s::create_givenRoute_returnsRoute#with key', self::ROUTE_SERVICE_TEST),
                ],
                14 => null,
                22 => [],
            ],
            [[20, 25], [10, 15], [4, 6]],
        );

        // Act
        $map = new TestImpactMapBuilder()->build([$file], [], self::ROOT, 'abc123', new DateTimeImmutable('2026-12-03T03:00:00+00:00'));

        // Assert
        $this->assertSame([
            'version'     => 3,
            'commit'      => 'abc123',
            'generatedAt' => '2026-12-03T03:00:00+00:00',
            'testClasses' => [self::ROUTE_CONTROLLER_TEST, self::ROUTE_SERVICE_TEST],
            'files'       => [
                'app/Service/DungeonRoute/DungeonRouteService.php' => [
                    'blob'      => 'b3d9bbc7f3711e882119cd6b3af051245d859d04',
                    'tests'     => [0, 1],
                    'functions' => [
                        [4, 6, [0]],
                        [10, 15, [1]],
                        [20, 25, []],
                    ],
                ],
            ],
            'views' => [],
        ], $map);
    }

    #[Test]
    public function build_givenRenderedViews_returnsTestClassesPerViewOfTheViewsDirectory(): void
    {
        // Arrange
        $file  = new FileCoverage(sprintf('%s/app/Bar.php', self::ROOT), '', [1 => [sprintf('%s::a', self::ROUTE_SERVICE_TEST)]], []);
        $views = [
            sprintf('%s/resources/views/vendor/l5-swagger/index.blade.php', self::ROOT) => [self::ROUTE_SERVICE_TEST],
            sprintf('%s/resources/views/dungeonroute/edit.blade.php', self::ROOT)       => [self::ROUTE_SERVICE_TEST, self::ROUTE_CONTROLLER_TEST],
            sprintf('%s/vendor/laravel/framework/views/401.blade.php', self::ROOT)      => ['Tests\Feature\PackageViewTest'],
            sprintf('%s/storage/framework/views/abc.blade.php', self::ROOT)             => ['Tests\Feature\BladeRenderTest'],
            '/tmp/resources/views/elsewhere.blade.php'                                  => ['Tests\Feature\ElsewhereTest'],
        ];

        // Act
        $map = new TestImpactMapBuilder()->build([$file], $views, self::ROOT, 'abc123', new DateTimeImmutable());

        // Assert
        $this->assertSame([self::ROUTE_CONTROLLER_TEST, self::ROUTE_SERVICE_TEST], $map['testClasses']);
        $this->assertSame([
            'resources/views/dungeonroute/edit.blade.php'       => [0, 1],
            'resources/views/vendor/l5-swagger/index.blade.php' => [1],
        ], $map['views']);
    }

    #[Test]
    public function build_givenTwoPathsToOneView_returnsItsTestClassesOnce(): void
    {
        // Arrange
        $rootDir = dirname(__DIR__, 4);
        $views   = [
            sprintf('%s/resources/views/layouts/app.blade.php', $rootDir)          => [self::ROUTE_SERVICE_TEST],
            sprintf('%s/resources/views/../views/layouts/app.blade.php', $rootDir) => [self::ROUTE_SERVICE_TEST, self::ROUTE_CONTROLLER_TEST],
        ];

        // Act
        $map = new TestImpactMapBuilder()->build([], $views, $rootDir, 'abc123', new DateTimeImmutable());

        // Assert
        $this->assertSame(['resources/views/layouts/app.blade.php' => [0, 1]], $map['views']);
    }

    #[Test]
    public function build_givenFileNoTestExecuted_returnsFileWithNoTestClasses(): void
    {
        // Arrange
        $file = new FileCoverage(sprintf('%s/app/Models/Unused.php', self::ROOT), '', [5 => [], 6 => null], [[4, 7]]);

        // Act
        $map = new TestImpactMapBuilder()->build([$file], [], self::ROOT, 'abc123', new DateTimeImmutable());

        // Assert
        $this->assertSame([], $map['testClasses']);
        $this->assertSame([], $map['files']['app/Models/Unused.php']['tests']);
        $this->assertSame([[4, 7, []]], $map['files']['app/Models/Unused.php']['functions']);
    }

    #[Test]
    public function build_givenFilesOutsideRootAndTestClassFiles_returnsMapWithoutThem(): void
    {
        // Arrange
        $coveredBy = [1 => ['Tests\Unit\BarTest::a_givenB_returnsC']];
        $files     = [
            new FileCoverage('/tmp/elsewhere/app/Foo.php', '', $coveredBy, []),
            new FileCoverage(sprintf('%s-other/app/Baz.php', self::ROOT), '', $coveredBy, []),
            new FileCoverage(sprintf('%s/tests/Unit/BarTest.php', self::ROOT), '', $coveredBy, []),
            new FileCoverage(sprintf('%s/tests/Fixtures/Helper.php', self::ROOT), '', $coveredBy, []),
            new FileCoverage(sprintf('%s/app/Bar.php', self::ROOT), '', $coveredBy, []),
        ];

        // Act
        $map = new TestImpactMapBuilder()->build($files, [], sprintf('%s/', self::ROOT), 'abc123', new DateTimeImmutable());

        // Assert
        $this->assertSame(['app/Bar.php', 'tests/Fixtures/Helper.php'], array_keys($map['files']));
    }

    #[Test]
    public function build_givenTestIdWithoutClass_returnsMapWithoutThatId(): void
    {
        // Arrange
        $file = new FileCoverage(
            sprintf('%s/app/Bar.php', self::ROOT),
            '',
            [1 => ['tests/some.phpt', '::orphan', 'Tests\Unit\BarTest::a_givenB_returnsC']],
            [],
        );

        // Act
        $map = new TestImpactMapBuilder()->build([$file], [], self::ROOT, 'abc123', new DateTimeImmutable());

        // Assert
        $this->assertSame(['Tests\Unit\BarTest'], $map['testClasses']);
        $this->assertSame([0], $map['files']['app/Bar.php']['tests']);
    }
}
