<?php

namespace Tests\Unit\Config;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('Config')]
final class ConfigFilesTest extends TestCase
{
    /**
     * A repeated key in a PHP array literal silently replaces the earlier entry, so a whole config
     * section vanishes without any error.
     */
    #[Test]
    #[DataProvider('configFileProvider')]
    public function configFile_givenItsReturnedArray_hasNoRepeatedTopLevelKey(string $path): void
    {
        // Arrange
        $source = (string)file_get_contents($path);

        // Act
        $keys = self::getTopLevelKeys($source);

        // Assert
        self::assertNotEmpty($keys, sprintf('%s returned no keyed array to check', basename($path)));
        self::assertSame([], array_keys(array_filter(array_count_values($keys), static fn(int $count): bool => $count > 1)));
    }

    #[Test]
    public function getTopLevelKeys_givenARepeatedKey_returnsItTwice(): void
    {
        // Arrange
        $source = "<?php\nreturn [\n    'notifications' => ['a' => 1, 'b' => ['c' => 2]],\n    'other' => [],\n    'notifications' => ['d' => 3],\n];\n";

        // Act
        $keys = self::getTopLevelKeys($source);

        // Assert
        self::assertSame(['notifications', 'other', 'notifications'], $keys);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function configFileProvider(): array
    {
        $files = [];
        foreach (glob(dirname(__DIR__, 3) . '/config/*.php') ?: [] as $path) {
            $files[basename($path)] = [$path];
        }

        return $files;
    }

    /**
     * The string keys of the array the file returns, in order, repeats included.
     *
     * @return array<int, string>
     */
    private static function getTopLevelKeys(string $source): array
    {
        $tokens = array_values(array_filter(
            token_get_all($source),
            static fn($token): bool => !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true),
        ));

        $keys      = [];
        $depth     = 0;
        $inReturn  = false;
        $lastIndex = count($tokens) - 1;

        foreach ($tokens as $index => $token) {
            if (is_array($token) && $token[0] === T_RETURN && $depth === 0) {
                $inReturn = true;

                continue;
            }

            if (!$inReturn) {
                continue;
            }

            if ($token === '[' || $token === '(') {
                $depth++;
            } elseif ($token === ']' || $token === ')') {
                $depth--;
            } elseif ($depth === 1
                && is_array($token)
                && $token[0] === T_CONSTANT_ENCAPSED_STRING
                && $index < $lastIndex
                && is_array($tokens[$index + 1])
                && $tokens[$index + 1][0] === T_DOUBLE_ARROW) {
                $keys[] = trim($token[1], '\'"');
            }
        }

        return $keys;
    }
}
