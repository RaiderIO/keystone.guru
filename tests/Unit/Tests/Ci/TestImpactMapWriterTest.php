<?php

namespace Tests\Unit\Tests\Ci;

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
}
