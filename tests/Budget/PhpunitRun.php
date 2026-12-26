<?php

namespace Tests\Budget;

use Closure;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Runs tests in a PHPUnit of their own and reads what they used.
 */
final readonly class PhpunitRun
{
    /** All tests passed, a test failed, a test errored. PHP itself ends with 255 on a fatal error. */
    private const array EXIT_CODES_OF_A_FINISHED_RUN = [0, 1, 2];

    /**
     * @param array<int, TestUsage> $usages
     */
    private function __construct(public array $usages, public int $exitCode, public bool $hasFinished)
    {
    }

    /**
     * @param array<int, string> $arguments
     */
    public static function of(string $root, array $arguments, ?float $timeout = null, ?Closure $onOutput = null): self
    {
        $directory = sprintf('%s/test-usage-%s', sys_get_temp_dir(), bin2hex(random_bytes(8)));
        $process   = new Process([PHP_BINARY, 'vendor/bin/phpunit', ...$arguments], $root, [TestUsageExtension::DIRECTORY_VARIABLE => $directory], timeout: $timeout);

        try {
            $exitCode    = $process->run($onOutput);
            $hasFinished = in_array($exitCode, self::EXIT_CODES_OF_A_FINISHED_RUN, true);
        } catch (ProcessTimedOutException) {
            $exitCode    = 1;
            $hasFinished = false;
        }

        $usages = TestUsage::readFrom($directory);
        array_map(unlink(...), glob(sprintf('%s/*', $directory)) ?: []);
        if (is_dir($directory)) {
            rmdir($directory);
        }

        return new self($usages, $exitCode, $hasFinished);
    }
}
