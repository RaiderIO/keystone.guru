<?php

namespace Tests\Unit\View;

use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

#[Group('View')]
final class InlineIncludeTest extends TestCase
{
    /** The variables common/general/inline.blade.php reads. */
    private const array INLINE_VARIABLES = ['path', 'options', 'section', 'modal', 'async', 'id'];

    /**
     * Blade ignores a variable the included view does not read, so an option passed next to 'options' instead of
     * inside it never reaches the script and nothing reports it.
     */
    #[Test]
    #[DataProvider('viewProvider')]
    public function inlineInclude_givenItsArguments_passesOnlyVariablesTheViewReads(string $path): void
    {
        // Arrange
        $source = (string)file_get_contents($path);

        // Act
        $keys = self::getInlineIncludeKeys($source);

        // Assert
        self::assertContains('path', $keys);
        self::assertSame([], array_values(array_diff($keys, self::INLINE_VARIABLES)));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function viewProvider(): array
    {
        $views = [];
        $files = Finder::create()
            ->files()
            ->in(sprintf('%s/resources/views', dirname(__DIR__, 3)))
            ->name('*.blade.php')
            ->contains("@include('common.general.inline'");
        foreach ($files as $file) {
            $views[$file->getRelativePathname()] = [$file->getPathname()];
        }

        return $views;
    }

    #[Test]
    public function getInlineIncludeKeys_givenAKeyNextToAndInsideTheOptions_returnsOnlyTheOneNextToThem(): void
    {
        // Arrange
        $source = "@section('a')\n@include('common.general.inline', ['path' => 'a/b', 'dependencies' => ['c'], 'options' => ['d' => fn() => ')']])\n@endsection";

        // Act
        $keys = self::getInlineIncludeKeys($source);

        // Assert
        self::assertSame(['path', 'dependencies', 'options'], $keys);
    }

    /**
     * The top-level keys every include of common.general.inline in the view passes.
     *
     * @return list<string>
     */
    private static function getInlineIncludeKeys(string $source): array
    {
        $keys   = [];
        $offset = 0;
        while (($start = strpos($source, "@include('common.general.inline'", $offset)) !== false) {
            $call = '';
            // The tokenizer keeps brackets inside strings and comments apart from the ones that close the call
            $depth = 0;
            foreach (token_get_all(sprintf('<?php view%s', substr($source, $start + strlen('@include')))) as $token) {
                $text = is_array($token) ? $token[1] : $token;
                $call .= $text;
                $depth += match ($text) {
                    '('     => 1,
                    ')'     => -1,
                    default => 0,
                };
                if ($text === ')' && $depth === 0) {
                    break;
                }
            }

            $statements = (new ParserFactory())->createForHostVersion()->parse(sprintf('%s;', $call)) ?? [];
            /** @var FuncCall $include */
            $include = (new NodeFinder())->findFirstInstanceOf($statements, FuncCall::class);
            /** @var ArrayItem $item */
            foreach ($include->getArgs()[1]->value->items ?? [] as $item) {
                self::assertInstanceOf(String_::class, $item->key);
                $keys[] = $item->key->value;
            }

            $offset = $start + 1;
        }

        return $keys;
    }
}
