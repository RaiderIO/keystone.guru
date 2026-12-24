<?php

namespace Tests\Tier;

use PHPUnit\Framework\Attributes\Group;
use ReflectionClass;
use ReflectionMethod;

/**
 * The test classes of undeclared-full-tests.txt: they run on the full application although they declare no tier.
 *
 * The file holds one path per line. An entry goes as soon as its class declares its tier, and this class, its extension
 * and its parser go with the last entry. An entry may name a file that is not in the checkout.
 */
final readonly class UndeclaredFullTests
{
    private const string LIST_PATH = __DIR__ . '/undeclared-full-tests.txt';

    /** @var array<string, string> Test class => path of its file from the repository root */
    private array $paths;

    /**
     * @param array<int, string> $paths
     */
    public function __construct(array $paths)
    {
        $pathByClass = [];
        foreach ($paths as $path) {
            $pathByClass[self::classOf($path)] = $path;
        }

        $this->paths = $pathByClass;
    }

    public static function fromFile(): self
    {
        return new self(file(self::LIST_PATH, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);
    }

    public function contains(string $class): bool
    {
        return isset($this->paths[$class]);
    }

    /**
     * @return array<int, string>
     */
    public function paths(): array
    {
        return array_values($this->paths);
    }

    /**
     * The entries that have to go, because their class or one of its methods declares a tier.
     *
     * @return array<int, string>
     */
    public function declaredPaths(): array
    {
        $declared = [];
        foreach ($this->paths as $class => $path) {
            // The file first: an optimized autoloader fails on a class whose file is gone
            if (is_file(sprintf('%s/%s', dirname(__DIR__, 2), $path)) && class_exists($class) && self::declaresTier(new ReflectionClass($class))) {
                $declared[] = $path;
            }
        }

        return $declared;
    }

    /**
     * @param ReflectionClass<object> $class
     */
    private static function declaresTier(ReflectionClass $class): bool
    {
        foreach ([$class, ...$class->getMethods(ReflectionMethod::IS_PUBLIC)] as $declaration) {
            foreach ($declaration->getAttributes(Group::class) as $group) {
                if (in_array($group->newInstance()->name(), [Tier::FULL, Tier::LIGHT], true)) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function classOf(string $path): string
    {
        return sprintf('Tests\\%s', str_replace('/', '\\', substr($path, strlen('tests/'), -strlen('.php'))));
    }
}
