<?php

namespace Tests\Unit\Tests\Ci;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Ci\FileCoverage;
use Tests\Ci\TestImpactMapWriter;

#[Group('TestImpactMap')]
class TestImpactMapWriterTest extends TestCase
{
    private const string ROOT = '/home/runner/work/keystone.guru/keystone.guru';

    #[Test]
    public function write_givenLineCoverage_writesMapJson(): void
    {
        // Arrange
        $outputPath = tempnam(sys_get_temp_dir(), 'test-impact-map');
        $writer     = new TestImpactMapWriter(
            $outputPath,
            self::ROOT,
            'abc123',
            static fn() => [new FileCoverage(sprintf('%s/app/Foo.php', self::ROOT), '', [3 => ['Tests\Unit\FooTest::a_givenB_returnsC']], [])],
            static fn() => [sprintf('%s/resources/views/foo.blade.php', self::ROOT) => ['Tests\Unit\FooTest']],
        );

        try {
            // Act
            $writer->write();

            // Assert
            $map = json_decode((string)file_get_contents($outputPath), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('abc123', $map['commit']);
            $this->assertSame(['Tests\Unit\FooTest'], $map['testClasses']);
            $this->assertSame([0], $map['files']['app/Foo.php']['tests']);
            $this->assertSame(['resources/views/foo.blade.php' => [0]], $map['views']);
        } finally {
            @unlink($outputPath);
        }
    }

    #[Test]
    public function write_givenNoCoverageCollected_throws(): void
    {
        // Arrange
        $outputPath = sprintf('%s/test-impact-map-%s.json', sys_get_temp_dir(), uniqid());
        $writer     = new TestImpactMapWriter($outputPath, self::ROOT, 'abc123', static fn() => null, static fn() => []);

        try {
            // Act & Assert
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('No code coverage was collected');
            $writer->write();
        } finally {
            $this->assertFileDoesNotExist($outputPath);
        }
    }

    #[Test]
    public function write_givenNoViewRecorded_throws(): void
    {
        // Arrange
        $outputPath = sprintf('%s/test-impact-map-%s.json', sys_get_temp_dir(), uniqid());
        $writer     = new TestImpactMapWriter($outputPath, self::ROOT, 'abc123', static fn() => [], static fn() => []);

        try {
            // Act & Assert
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('No rendered view was recorded');
            $writer->write();
        } finally {
            $this->assertFileDoesNotExist($outputPath);
        }
    }

    #[Test]
    public function write_givenWholeSuiteThatRecordedFewViews_throws(): void
    {
        // Arrange
        $rootDir    = $this->makeRoot(4, 4);
        $outputPath = sprintf('%s/map.json', $rootDir);

        try {
            // Act & Assert
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Only 1 of 4 views were recorded over the whole suite');
            $this->writerOf($rootDir, $outputPath, testCount: 3, viewCount: 1)->write();
        } finally {
            $this->assertFileDoesNotExist($outputPath);
            new Filesystem()->deleteDirectory($rootDir);
        }
    }

    #[Test]
    #[DataProvider('write_givenEnoughViewsForTheTestsRun_writesMap_dataProvider')]
    public function write_givenEnoughViewsForTheTestsRun_writesMap(int $testCount, int $viewCount): void
    {
        // Arrange
        $rootDir    = $this->makeRoot(4, 4);
        $outputPath = sprintf('%s/map.json', $rootDir);

        try {
            // Act
            $this->writerOf($rootDir, $outputPath, $testCount, $viewCount)->write();

            // Assert
            $map = json_decode((string)file_get_contents($outputPath), true, flags: JSON_THROW_ON_ERROR);
            $this->assertCount($viewCount, $map['views']);
        } finally {
            new Filesystem()->deleteDirectory($rootDir);
        }
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function write_givenEnoughViewsForTheTestsRun_writesMap_dataProvider(): array
    {
        return [
            'whole suite, half of the views' => [4, 2],
            'part of the suite, one view'    => [2, 1],
        ];
    }

    private function makeRoot(int $testCount, int $viewCount): string
    {
        $rootDir    = sprintf('%s/test-impact-map-%s', sys_get_temp_dir(), uniqid());
        $filesystem = new Filesystem();
        $filesystem->ensureDirectoryExists(sprintf('%s/tests/Unit', $rootDir));
        $filesystem->ensureDirectoryExists(sprintf('%s/resources/views/foo', $rootDir));
        foreach (range(1, $testCount) as $number) {
            $filesystem->put(sprintf('%s/tests/Unit/Foo%dTest.php', $rootDir, $number), '');
        }
        foreach (range(1, $viewCount) as $number) {
            $filesystem->put(sprintf('%s/resources/views/foo/%d.blade.php', $rootDir, $number), '');
        }

        return $rootDir;
    }

    private function writerOf(string $rootDir, string $outputPath, int $testCount, int $viewCount): TestImpactMapWriter
    {
        $testIds = array_map(static fn(int $number): string => sprintf('Tests\Unit\Foo%dTest::a_givenB_returnsC', $number), range(1, $testCount));
        $views   = array_map(static fn(int $number): string => sprintf('%s/resources/views/foo/%d.blade.php', $rootDir, $number), range(1, $viewCount));

        return new TestImpactMapWriter(
            $outputPath,
            $rootDir,
            'abc123',
            static fn() => [new FileCoverage(sprintf('%s/app/Foo.php', $rootDir), '', [3 => $testIds], [])],
            static fn() => array_fill_keys($views, ['Tests\Unit\Foo1Test']),
        );
    }
}
