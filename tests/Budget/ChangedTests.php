<?php

namespace Tests\Budget;

use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

/**
 * The test methods a branch adds or changes. A method whose own lines are the same is neither, whatever happened to
 * the code it calls: a pull request answers for the tests it writes.
 */
final readonly class ChangedTests
{
    public const string ADDED = 'added';

    public const string CHANGED = 'changed';

    /**
     * @param array<string, array<string, string>> $methods  Test file => method => ADDED or CHANGED
     * @param array<string, string>                $oldPaths Test file => its path before the branch renamed it
     */
    public function __construct(
        private array $methods,
        private array $oldPaths = [],
    ) {
    }

    public static function since(string $commit, Repository $repository): self
    {
        $changes = $repository->git(['diff', '--name-status', '--find-renames', '--diff-filter=AMR', '-z', $commit, '--', 'tests/Feature', 'tests/Unit']);
        $fields  = $changes === '' ? [] : explode("\0", rtrim($changes, "\0"));

        $methods  = [];
        $oldPaths = [];
        while ($fields !== []) {
            $status  = (string)array_shift($fields);
            $oldPath = (string)array_shift($fields);
            $path    = str_starts_with($status, 'R') ? (string)array_shift($fields) : $oldPath;
            if (!str_ends_with($path, 'Test.php')) {
                continue;
            }

            $before         = $status === 'A' ? null : $repository->git(['show', sprintf('%s:%s', $commit, $oldPath)]);
            $methods[$path] = self::compare($before, $repository->file($path));
            if ($path !== $oldPath) {
                $oldPaths[$path] = $oldPath;
            }
        }

        return new self($methods, $oldPaths);
    }

    /**
     * @return array<string, string> Method => ADDED or CHANGED
     */
    public static function compare(?string $before, string $after): array
    {
        $methodsBefore = $before === null ? [] : self::methodSources($before);

        $changes = [];
        foreach (self::methodSources($after) as $method => $source) {
            if (!isset($methodsBefore[$method])) {
                $changes[$method] = self::ADDED;
            } elseif ($methodsBefore[$method] !== $source) {
                $changes[$method] = self::CHANGED;
            }
        }

        return $changes;
    }

    public function isAdded(TestUsage $usage): bool
    {
        return ($this->methods[$usage->file][$usage->method] ?? null) === self::ADDED;
    }

    public function isAddedOrChanged(TestUsage $usage): bool
    {
        return isset($this->methods[$usage->file][$usage->method]);
    }

    /**
     * @return array<int, string>
     */
    public function files(): array
    {
        return array_keys($this->methods);
    }

    /**
     * @return array<string, string> Test file => its path before the branch renamed it
     */
    public function renames(): array
    {
        return $this->oldPaths;
    }

    public function oldPath(string $file): string
    {
        return $this->oldPaths[$file] ?? $file;
    }

    /**
     * @return array<string, string> Method => its source, attributes included and indentation left out
     */
    private static function methodSources(string $code): array
    {
        $sources = [];
        foreach (new NodeFinder()->findInstanceOf(new ParserFactory()->createForHostVersion()->parse($code) ?? [], ClassMethod::class) as $method) {
            $source                             = substr($code, $method->getStartFilePos(), $method->getEndFilePos() - $method->getStartFilePos() + 1);
            $sources[$method->name->toString()] = (string)preg_replace('/\s+/', ' ', $source);
        }

        return $sources;
    }
}
