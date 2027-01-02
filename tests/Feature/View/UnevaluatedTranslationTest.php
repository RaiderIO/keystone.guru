<?php

namespace Tests\Feature\View;

use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\Finder;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * A __() call outside {{ }}, a directive or a PHP block is plain text to Blade, so the page shows the code itself.
 */
#[Group('View')]
#[Group(Tier::FULL)]
final class UnevaluatedTranslationTest extends PublicTestCase
{
    #[Test]
    public function views_givenTranslationCalls_returnsNoneAsPlainText(): void
    {
        // Arrange
        $files = Finder::create()->files()->in(resource_path('views'))->name('*.blade.php')->contains('/\b(?:__|trans|trans_choice)\(/');

        // Act
        $scanned     = 0;
        $unevaluated = [];
        foreach ($files as $file) {
            $scanned++;
            foreach ($this->getUnevaluatedTranslations($file->getContents()) as $call) {
                $unevaluated[] = sprintf('%s: %s', $file->getRelativePathname(), $call);
            }
        }

        // Assert
        $this->assertGreaterThan(0, $scanned);
        $this->assertSame([], $unevaluated);
    }

    /**
     * @param list<string> $expected
     */
    #[Test]
    #[DataProvider('sourceProvider')]
    public function getUnevaluatedTranslations_givenSource_returnsOnlyThePlainTextCalls(string $source, array $expected): void
    {
        // Act
        $result = $this->getUnevaluatedTranslations($source);

        // Assert
        $this->assertSame($expected, $result);
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function sourceProvider(): array
    {
        return [
            'attribute without braces' => ['<img alt="__(\'a.b\')" title="{{ __(\'a.b\') }}"/>', ["__('a.b')"]],
            'text without braces'      => ["<p>trans_choice('a.b', 2)</p>", ["trans_choice('a.b', 2)"]],
            'echoes'                   => ["{{ __('a.b') }}{!! __('a.b') !!}", []],
            'directive argument'       => ["@include('a', ['b' => fn() => ')', 'c' => __('a.b')])", []],
            'inline php directive'     => ["@php(\$a = __('a.b'))", []],
            'php directive block'      => ["@php\n\$a = __('a.b');\n@endphp", []],
            'php tags'                 => ["<?php \$a = __('a.b'); ?>", []],
            'comment'                  => ["{{-- __('a.b') --}}", []],
        ];
    }

    /**
     * @return list<string>
     */
    private function getUnevaluatedTranslations(string $source): array
    {
        $result = [];
        foreach (token_get_all(Blade::compileString($source)) as $token) {
            if (is_array($token) && $token[0] === T_INLINE_HTML) {
                preg_match_all('/\b(?:__|trans|trans_choice)\([^)\n]*\)?/', $token[1], $matches);
                $result = array_merge($result, $matches[0]);
            }
        }

        return $result;
    }
}
