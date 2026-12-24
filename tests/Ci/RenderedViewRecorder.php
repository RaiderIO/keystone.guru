<?php

namespace Tests\Ci;

/**
 * Collects which test class creates which view while the suite runs. A view created outside a test
 * (setUpBeforeClass, a data provider) cannot be tied to the test that needed it, so it is reported for no
 * test at all, which makes scripts/ci/select-php-tests.mjs run everything when it changes.
 */
final class RenderedViewRecorder
{
    private ?string $testClass = null;

    /** @var array<string, array<string, true>> */
    private array $testClassesByPath = [];

    /** @var array<string, true> */
    private array $pathsOutsideTests = [];

    public function startTest(string $testClass): void
    {
        $this->testClass = $testClass;
    }

    public function finishTest(): void
    {
        $this->testClass = null;
    }

    public function record(string $viewPath): void
    {
        if ($this->testClass === null) {
            $this->pathsOutsideTests[$viewPath] = true;
        } else {
            $this->testClassesByPath[$viewPath][$this->testClass] = true;
        }
    }

    /**
     * @return array<string, list<string>> Absolute view path => the test classes that created it
     */
    public function testClassesByPath(): array
    {
        return array_map(
            static fn(array $testClasses): array => array_keys($testClasses),
            array_diff_key($this->testClassesByPath, $this->pathsOutsideTests),
        );
    }
}
