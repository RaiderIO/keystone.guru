<?php

namespace Tests\Ci;

final readonly class FileCoverage
{
    /**
     * @param array<int, list<string>|null> $lineCoverage   Line => ids of the tests that executed it
     * @param list<array{int, int}>         $functionRanges First and last line of every method and function in the file
     */
    public function __construct(
        public string $absolutePath,
        public string $content,
        public array  $lineCoverage,
        public array  $functionRanges,
    ) {
    }
}
