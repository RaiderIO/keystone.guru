<?php

namespace Tests\Unit\Tests\Budget;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\Process;
use Tests\Budget\TestUsage;
use Tests\Budget\TestUsageExtension;
use Tests\Fixtures\Budget\BudgetFixture;
use Tests\TestCase;
use Tests\Tier\Tier;

#[Group('TestBudget')]
final class TestUsageExtensionTest extends TestCase
{
    /**
     * PHPUnit turns an exception in an extension into a warning, so a recorder that broke would go unnoticed in CI.
     */
    #[Test]
    public function bootstrap_givenAUsageDirectory_recordsWhatEveryTestUsedAndWhetherItPassed(): void
    {
        // Arrange
        $directory = sprintf('%s/test-usage-%s', sys_get_temp_dir(), bin2hex(random_bytes(8)));
        $process   = new Process(
            ['vendor/bin/phpunit', 'tests/Fixtures/Budget/BudgetFixture.php'],
            base_path(),
            [TestUsageExtension::DIRECTORY_VARIABLE => $directory],
        );

        try {
            // Act
            $process->run();

            // Assert
            $usages = TestUsage::readFrom($directory);
            $this->assertSame(
                [['light', Tier::LIGHT, 0, true], ['light', Tier::LIGHT, 0, true], ['full', Tier::FULL, 2, true], ['fails', Tier::LIGHT, 0, false]],
                array_map(static fn(TestUsage $usage): array => [$usage->method, $usage->tier, $usage->queries, $usage->hasPassed], $usages),
                $process->getOutput(),
            );
            $this->assertSame(BudgetFixture::class, $usages[0]->class);
            $this->assertSame('tests/Fixtures/Budget/BudgetFixture.php', $usages[0]->file);
            $this->assertGreaterThan(0, $usages[2]->seconds);
        } finally {
            new Filesystem()->deleteDirectory($directory);
        }
    }
}
