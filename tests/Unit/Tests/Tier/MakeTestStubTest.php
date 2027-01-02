<?php

namespace Tests\Unit\Tests\Tier;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Console\TestMakeCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\TestCase;

#[Group('TestTier')]
final class MakeTestStubTest extends TestCase
{
    /**
     * @param array<string, bool|string> $arguments
     */
    #[Test]
    #[DataProvider('argumentsProvider')]
    public function makeTest_givenAName_writesATestThatDeclaresNoTier(array $arguments, string $expectedNamespace): void
    {
        // Arrange
        $written    = [];
        $filesystem = $this->createPartialMock(Filesystem::class, ['exists', 'isDirectory', 'put']);
        $filesystem->method('exists')->willReturn(false);
        $filesystem->method('isDirectory')->willReturn(true);
        $filesystem->expects($this->once())->method('put')->willReturnCallback(
            static function (string $path, string $contents) use (&$written): int {
                $written = [$path, $contents];

                return strlen($contents);
            },
        );
        $command = new TestMakeCommand($filesystem);
        $command->setLaravel($this->app);

        // Act
        $command->run(new ArrayInput($arguments), new NullOutput());

        // Assert
        [$path, $contents] = $written;
        $this->assertSame(base_path(sprintf('tests/%s/FooTest.php', $expectedNamespace)), $path);
        $this->assertStringContainsString(sprintf('namespace Tests\%s;', $expectedNamespace), $contents);
        $this->assertStringContainsString('final class FooTest extends PublicTestCase', $contents);
        $this->assertStringNotContainsString('Tier::', $contents);
        $this->assertStringNotContainsString('$this->get(', $contents);
    }

    /**
     * @return array<string, array{array<string, bool|string>, string}>
     */
    public static function argumentsProvider(): array
    {
        return [
            'feature' => [['name' => 'FooTest'], 'Feature'],
            'unit'    => [['name' => 'FooTest', '--unit' => true], 'Unit'],
        ];
    }
}
