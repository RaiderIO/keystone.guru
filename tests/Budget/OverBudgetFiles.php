<?php

namespace Tests\Budget;

/**
 * The test files that were over the query budget when it was introduced (over-query-budget.txt, one path per line).
 * A test in one of them never fails the check. The list only shrinks; an entry may name a file that is gone.
 */
final readonly class OverBudgetFiles
{
    public const string LIST_PATH = 'tests/Budget/over-query-budget.txt';

    /** @var array<int, string> */
    private array $paths;

    public function __construct(string $list)
    {
        $this->paths = array_values(array_filter(array_map(trim(...), explode("\n", $list)), static fn(string $path): bool => $path !== ''));
    }

    /**
     * A file the branch renamed keeps its place under either name.
     */
    public function contains(string $path, ChangedTests $changedTests): bool
    {
        return in_array($path, $this->paths, true) || in_array($changedTests->oldPath($path), $this->paths, true);
    }

    /**
     * The files the branch renamed while their line kept the old name.
     *
     * @return array<string, string> New path => the path in the list
     */
    public function listedUnderOldName(ChangedTests $changedTests): array
    {
        return array_filter($changedTests->renames(), fn(string $oldPath): bool => in_array($oldPath, $this->paths, true));
    }

    /**
     * The entries this list has and the older one has not, a renamed file left out.
     *
     * @return array<int, string>
     */
    public function addedSince(self $older, ChangedTests $changedTests): array
    {
        return array_values(array_filter(
            $this->paths,
            static fn(string $path): bool => !$older->contains($path, $changedTests),
        ));
    }

    /**
     * @return array<int, string>
     */
    public function paths(): array
    {
        return $this->paths;
    }
}
