<?php

namespace Tests\Unit\Tests\Tier;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\Process;
use Tests\Fixtures\Tier\OverTierFixture;
use Tests\TestCase;

#[Group('TestTier')]
final class OverTierCheckTest extends TestCase
{
    #[Test]
    public function check_givenTestsThatDeclareTheFullTier_failsOnlyOnTheOneThatNeedsNothing(): void
    {
        // Arrange
        $process = new Process(['scripts/ci/check-over-tier.sh', 'tests/Fixtures/Tier/OverTierFixture.php'], base_path());

        // Act
        $process->run();

        // Assert
        $output = $process->getOutput();
        $this->assertSame(1, $process->getExitCode(), $output);
        $this->assertStringContainsString('4 tests that declare the full tier ran on the light runtime.', $output);
        $this->assertStringContainsString('remove the full declaration', $output);
        preg_match_all(sprintf('/%s::(\w+)/', preg_quote(OverTierFixture::class, '/')), $output, $reported);
        $this->assertSame(['needsNothing'], $reported[1]);
    }

    #[Test]
    public function check_givenATestFileThatDoesNotLoad_failsWithPhpunitsOutput(): void
    {
        // Arrange
        $process = new Process(['scripts/ci/check-over-tier.sh', 'tests/Fixtures/Tier/Missing.php'], base_path());

        // Act
        $process->run();

        // Assert
        $this->assertSame(2, $process->getExitCode());
        $this->assertStringContainsString('did not finish', $process->getOutput());
        $this->assertStringContainsString('Missing.php', $process->getOutput());
    }
}
