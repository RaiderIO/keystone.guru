<?php

namespace Tests\Budget;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * A git checkout and what it held at an earlier commit.
 */
final readonly class Repository
{
    public function __construct(private string $directory)
    {
    }

    /**
     * @param array<int, string> $arguments
     */
    public function git(array $arguments): string
    {
        $process = new Process(['git', ...$arguments], $this->directory);
        $process->run();
        if (!$process->isSuccessful()) {
            throw new RuntimeException(sprintf('git %s: %s', implode(' ', $arguments), trim($process->getErrorOutput())));
        }

        return $process->getOutput();
    }

    /**
     * Null when the commit has no such file.
     */
    public function fileAt(string $commit, string $path): ?string
    {
        return $this->git(['ls-tree', '--name-only', $commit, '--', $path]) === '' ? null : $this->git(['show', sprintf('%s:%s', $commit, $path)]);
    }

    public function file(string $path): string
    {
        return (string)file_get_contents(sprintf('%s/%s', $this->directory, $path));
    }
}
