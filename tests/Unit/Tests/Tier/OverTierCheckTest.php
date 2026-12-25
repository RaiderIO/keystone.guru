<?php

namespace Tests\Unit\Tests\Tier;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\Process;
use Tests\Fixtures\Tier\OverTierFixture;
use Tests\TestCase;

#[Group('TestTier')]
final class OverTierCheckTest extends TestCase
{
    #[Test]
    public function check_givenTestsThatDeclareTheFullTier_failsOnlyOnTheOnesThatNeedNothing(): void
    {
        // Arrange
        $process = new Process(['scripts/ci/check-over-tier.sh', 'tests/Fixtures/Tier/OverTierFixture.php'], base_path());

        // Act
        $process->run();

        // Assert
        $output = $process->getOutput();
        $this->assertSame(1, $process->getExitCode(), $output);
        $this->assertStringContainsString('6 tests that declare the full tier ran on the light runtime.', $output);
        $this->assertStringContainsString('remove the full declaration', $output);
        $this->assertStringContainsString('composer run fix', $output);
        $this->assertStringContainsString('php artisan test --compact <test file>', $output);
        preg_match_all(sprintf('/%s::(\w+)/', preg_quote(OverTierFixture::class, '/')), $output, $reported);
        $this->assertSame(['needsNothing', 'needsNothingInItsOwnProcess', 'statesAnEmptyReason'], $reported[1]);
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

    #[Test]
    public function check_givenAnUnknownCommit_failsInsteadOfFindingNoTests(): void
    {
        // Arrange
        $directory = $this->createRepository();

        try {
            // Act
            $process = $this->runIn($directory, ['--changed-since', 'no-such-commit']);

            // Assert
            $this->assertSame(2, $process->getExitCode(), $process->getOutput());
            $this->assertStringContainsString('::error::', $process->getOutput());
            $this->assertStringNotContainsString('No changed test files', $process->getOutput());
        } finally {
            new Filesystem()->deleteDirectory($directory);
        }
    }

    #[Test]
    public function check_givenNoChangeSinceTheCommit_succeeds(): void
    {
        // Arrange
        $directory = $this->createRepository();

        try {
            // Act
            $process = $this->runIn($directory, ['--changed-since', 'HEAD']);

            // Assert
            $this->assertSame(0, $process->getExitCode(), $process->getOutput());
            $this->assertStringContainsString('No changed test files.', $process->getOutput());
        } finally {
            new Filesystem()->deleteDirectory($directory);
        }
    }

    #[Test]
    public function check_givenAChangedTestFileWithANonAsciiName_runsIt(): void
    {
        // Arrange
        $directory = $this->createRepository();

        try {
            file_put_contents(sprintf('%s/tests/Unit/ÉénTest.php', $directory), '<?php');
            $this->git($directory, ['add', '.']);

            // Act
            $process = $this->runIn($directory, ['--changed-since', 'HEAD']);

            // Assert
            $this->assertStringContainsString("arguments end with: tests/Unit/ÉénTest.php\n", $process->getOutput());
        } finally {
            new Filesystem()->deleteDirectory($directory);
        }
    }

    #[Test]
    public function check_givenARunThatHangs_endsItAndSaysWhatToDo(): void
    {
        // Arrange
        $directory = $this->createRepository('<?php sleep(3); echo "slept";');

        try {
            // Act
            $process = $this->runIn($directory, ['tests/Unit/FooTest.php'], ['OVER_TIER_TIMEOUT' => '0.2']);

            // Assert
            $this->assertSame(2, $process->getExitCode(), $process->getOutput());
            $this->assertStringNotContainsString('slept', $process->getOutput());
            $this->assertStringContainsString('NeedsFullApplication', $process->getOutput());
        } finally {
            new Filesystem()->deleteDirectory($directory);
        }
    }

    /**
     * A git repository with one commit, the script and a stand-in for PHPUnit that prints its last argument.
     */
    private function createRepository(string $phpunit = '<?php printf("arguments end with: %s\n", end($argv));'): string
    {
        $directory  = sprintf('%s/over-tier-check-%s', sys_get_temp_dir(), bin2hex(random_bytes(8)));
        $filesystem = new Filesystem();
        foreach (['scripts/ci', 'tests/Unit', 'vendor/bin'] as $path) {
            $filesystem->makeDirectory(sprintf('%s/%s', $directory, $path), recursive: true);
        }
        copy(base_path('scripts/ci/check-over-tier.sh'), sprintf('%s/scripts/ci/check-over-tier.sh', $directory));
        file_put_contents(sprintf('%s/vendor/bin/phpunit', $directory), $phpunit);

        $this->git($directory, ['init', '--quiet']);
        $this->git($directory, ['add', '.']);
        $this->git($directory, ['-c', 'user.name=test', '-c', 'user.email=test@example.com', '-c', 'commit.gpgsign=false', 'commit', '--quiet', '--message=test']);

        return $directory;
    }

    /**
     * @param array<int, string> $arguments
     */
    private function git(string $directory, array $arguments): void
    {
        new Process(['git', ...$arguments], $directory)->mustRun();
    }

    /**
     * @param array<int, string>    $arguments
     * @param array<string, string> $environment
     */
    private function runIn(string $directory, array $arguments, array $environment = []): Process
    {
        $process = new Process(['bash', 'scripts/ci/check-over-tier.sh', ...$arguments], $directory, $environment);
        $process->run();

        return $process;
    }
}
