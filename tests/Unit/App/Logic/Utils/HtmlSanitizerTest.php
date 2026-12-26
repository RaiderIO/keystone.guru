<?php

namespace Tests\Unit\App\Logic\Utils;

use App\Logic\Utils\HtmlSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class HtmlSanitizerTest extends TestCase
{
    #[Test]
    #[Group('HtmlSanitizer')]
    #[DataProvider('sanitize_dataProvider')]
    public function sanitize_shouldSanitizeHtml(string $input, string $expected): void
    {
        // Arrange
        $sanitizer = new HtmlSanitizer();

        // Act
        $result = $sanitizer->sanitize($input);

        // Assert
        $this->assertEquals($expected, $result);
    }

    /**
     * @return array<int, mixed>
     */
    public static function sanitize_dataProvider(): array
    {
        return [
            [
                'Click me<br><a href="https://raider.io/weekly-route" onclick="alert(\'xss\');">Click me</a>',
                'Click me<br><a href="https://raider.io/weekly-route">Click me</a>',
            ],
            [
                'Click me<br><a href="https://google.com" onclick="alert(\'xss\');">Click me</a>',
                'Click me<br>Click me',
            ],
            [
                '<h4>Title</h4><script>alert("xss");</script><p>Paragraph</p>',
                '<h4>Title</h4>alert("xss");Paragraph',
            ],
            [
                '<b>Bold</b><i>Italic</i><u>Underline</u>',
                '<b>Bold</b><i>Italic</i>Underline',
            ],
            [
                "Line 1\nLine 2",
                'Line 1<br>Line 2',
            ],
            [
                '<h6>Small Title</h6>',
                '<h6>Small Title</h6>',
            ],
            [
                '<b onclick="alert(\'xss\');"><a href="https://google.com" onclick="alert(\'xss\');">Nested</a></b>',
                '<b>Nested</b>',
            ],
            [
                '<a href="https://keystone.guru">Keystone.guru</a>',
                '<a href="https://keystone.guru">Keystone.guru</a>',
            ],
            [
                '<a href="/test">Relative</a>',
                '<a href="/test">Relative</a>',
            ],
            [
                '<a href="#anchor">Anchor</a>',
                '<a href="#anchor">Anchor</a>',
            ],
            [
                '<a href="HTTPS://Raider.IO/weekly-route">Uppercase</a>',
                '<a href="HTTPS://Raider.IO/weekly-route">Uppercase</a>',
            ],
            [
                '<a href="javascript:doSomething()">Scheme without a host</a>',
                'Scheme without a host',
            ],
            [
                '<a href="JaVaScRiPt:doSomething()">Mixed case scheme</a>',
                'Mixed case scheme',
            ],
            [
                "<a href=\"java\tscript:doSomething()\">Scheme with an embedded tab</a>",
                'Scheme with an embedded tab',
            ],
            [
                '<a href="data:text/html,Test">Data scheme</a>',
                'Data scheme',
            ],
            [
                '<a href="mailto:someone@example.com">Mail scheme</a>',
                'Mail scheme',
            ],
            [
                '<a href="//google.com/test">Protocol relative</a>',
                'Protocol relative',
            ],
            [
                '<a href="\\\\google.com/test">Leading backslashes</a>',
                'Leading backslashes',
            ],
            [
                '<a href="ftp://keystone.guru/test">Disallowed scheme on an allowed domain</a>',
                'Disallowed scheme on an allowed domain',
            ],
        ];
    }

    #[Test]
    #[Group('HtmlSanitizer')]
    #[DataProvider('sanitize_otherNodeTypes_dataProvider')]
    public function sanitize_givenOtherNodeTypes_returnsOnlyElementsAndText(string $input, string $expected): void
    {
        // Arrange
        $sanitizer = new HtmlSanitizer();

        // Act
        $result = $sanitizer->sanitize($input);

        // Assert
        $this->assertSame($expected, $result);
        $this->assertSame($expected, $sanitizer->sanitize($result, false), 'Sanitizing the result again changes nothing');
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function sanitize_otherNodeTypes_dataProvider(): array
    {
        return [
            'comment'                            => ['before<!-- note -->after', 'beforeafter'],
            'comment holding an element'         => ['before<!-- <i title="x">note</i> -->after', 'beforeafter'],
            'empty comment'                      => ['before<!---->after', 'beforeafter'],
            'comment ending in a bang'           => ['before<!--note--!><i title="x">text</i>', 'before<i>text</i>'],
            'several comments'                   => ['a<!--1-->b<!--2--><!--3-->c', 'abc'],
            'comment over several lines'         => ["a<!--1\n2-->b", 'ab'],
            'processing instruction'             => ['before<?note text?>after', 'beforeafter'],
            'processing instruction in elements' => ['<b>x<?note <i title="x">?>y</b>', '<b>x?&gt;y</b>'],
        ];
    }

    /**
     * What follows a short comment is part of the comment to older libxml versions and content to newer ones, so only
     * what holds for both is asserted.
     *
     * @param non-empty-string $start
     * @param non-empty-string $end
     */
    #[Test]
    #[Group('HtmlSanitizer')]
    #[DataProvider('sanitize_shortComment_dataProvider')]
    public function sanitize_givenShortComment_returnsOnlyAllowedElementsAndText(string $input, string $start, string $end): void
    {
        // Arrange
        $sanitizer = new HtmlSanitizer();

        // Act
        $result = $sanitizer->sanitize($input);

        // Assert
        $this->assertStringStartsWith($start, $result);
        $this->assertStringEndsWith($end, $result);
        $this->assertSame('', preg_replace('/[^<>]+|<\/?(?:h4|b|i)>/', '', $result), $result);
        $this->assertSame($result, $sanitizer->sanitize($result, false), 'Sanitizing the result again changes nothing');
    }

    /**
     * @return array<string, array{0: string, 1: non-empty-string, 2: non-empty-string}>
     */
    public static function sanitize_shortComment_dataProvider(): array
    {
        return [
            'between text'              => ['before<!--><i title="x">note</i> -->after', 'before', 'after'],
            'with an extra dash'        => ['before<!---><i title="x">note</i> -->after', 'before', 'after'],
            'inside an allowed element' => ['<b>x<!--><i title="x">note</i> --></b>', '<b>x', '</b>'],
            'inside nested elements'    => ['<h4><b>x<!--><i title="x">note</i> -->y</b></h4>', '<h4><b>x', 'y</b></h4>'],
            'inside a removed element'  => ['<p>x<!--><i title="x">note</i> -->y</p>', 'x', 'y'],
        ];
    }

    #[Test]
    #[Group('HtmlSanitizer')]
    public function sanitize_givenCdataSection_removesTheSection(): void
    {
        // Arrange - the parser only creates a CDATA section for the content of a style or script element
        config(['keystoneguru.sanitize_text.allowed_tags' => ['b', 'style']]);
        $sanitizer = new HtmlSanitizer();

        // Act
        $result = $sanitizer->sanitize('<b>x</b><style>note</style>');

        // Assert
        $this->assertSame('<b>x</b><style></style>', $result);
    }

    #[Test]
    #[Group('HtmlSanitizer')]
    #[DataProvider('sanitize_regularContent_dataProvider')]
    public function sanitize_givenRegularContent_keepsTheContent(string $input, string $expected): void
    {
        // Arrange
        $sanitizer = new HtmlSanitizer();

        // Act
        $result = $sanitizer->sanitize($input);

        // Assert
        $this->assertSame($expected, $result);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function sanitize_regularContent_dataProvider(): array
    {
        return [
            'link to raiderio.com'      => ['<a href="https://raiderio.com/weekly-routes">Routes</a>', '<a href="https://raiderio.com/weekly-routes">Routes</a>'],
            'link between text'         => ['See <a href="https://raider.io/x?a=1&amp;b=2">this</a> first', 'See <a href="https://raider.io/x?a=1&amp;b=2">this</a> first'],
            'list keeps its text'       => ['<ul><li>one</li><li>two</li></ul>', 'onetwo'],
            'table keeps its text'      => ['<table><tr><td>one</td></tr></table>', 'one'],
            'escaped markup'            => ['&lt;b&gt; &amp; &lt;!-- note --&gt;', '&lt;b&gt; &amp; &lt;!-- note --&gt;'],
            'emoji and non-Latin text'  => ['<b>Überpull 💀</b> 드루이드 друид', '<b>Überpull 💀</b> 드루이드 друид'],
            'unclosed elements'         => ['<b>one <i>two', '<b>one <i>two</i></b>'],
            'less than sign and arrows' => ['a < b --> c', 'a &lt; b --&gt; c'],
            'long text'                 => [str_repeat('<b>pull</b> pack ', 5000), str_repeat('<b>pull</b> pack ', 5000)],
        ];
    }

    #[Test]
    #[Group('HtmlSanitizer')]
    #[DataProvider('sanitize_href_dataProvider')]
    public function sanitize_givenHref_writesTheNormalizedHref(string $href, string $expected): void
    {
        // Arrange
        $sanitizer = new HtmlSanitizer();

        // Act
        $result = $sanitizer->sanitize(sprintf('<a href="%s">Link</a>', $href));

        // Assert
        $this->assertSame($expected, $result);
        $this->assertSame($expected, $sanitizer->sanitize($result, false), 'Sanitizing the result again changes nothing');
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function sanitize_href_dataProvider(): array
    {
        return [
            'backslash after the domain'        => ['https://raider.io\\@example.com/', '<a href="https://raider.io/@example.com/">Link</a>'],
            'backslashes in the path'           => ['https://raider.io\\a\\b', '<a href="https://raider.io/a/b">Link</a>'],
            'backslashes after the scheme'      => ['https:\\\\raider.io/a', '<a href="https://raider.io/a">Link</a>'],
            'backslash in a relative path'      => ['\\routes', '<a href="/routes">Link</a>'],
            'slash and backslash before a host' => ['/\\example.com', 'Link'],
            'backslash in the query string'     => ['https://raider.io/a?q=x\\y', '<a href="https://raider.io/a?q=x%5Cy">Link</a>'],
            'backslash in the fragment'         => ['https://raider.io/a#x\\y', '<a href="https://raider.io/a#x%5Cy">Link</a>'],
            'surrounding spaces'                => ['  https://raider.io/a  ', '<a href="https://raider.io/a">Link</a>'],
            'tab in the path'                   => ["https://raider.io/a\tb", '<a href="https://raider.io/ab">Link</a>'],
            'space in the path'                 => ['https://raider.io/a b', '<a href="https://raider.io/a%20b">Link</a>'],
            'space in the query string'         => ['/search?q=a b', '<a href="/search?q=a%20b">Link</a>'],
            'less than sign'                    => ['https://raider.io/a<b', '<a href="https://raider.io/a%3Cb">Link</a>'],
            'comment markers around an entity'  => ['/a<!--&amp;amp;-->', '<a href="/a%3C!--&amp;amp;--%3E">Link</a>'],
            'only spaces'                       => ['  ', 'Link'],
        ];
    }

    #[Test]
    #[Group('HtmlSanitizer')]
    public function sanitize_givenLinkToAllowedDomain_keepsTheLink(): void
    {
        // Arrange
        $sanitizer      = new HtmlSanitizer();
        $allowedDomains = config('keystoneguru.sanitize_text.allowed_domains');
        $links          = array_map(
            static fn(string $domain): string => sprintf('<a href="https://%s/a/b-c_d.html?x=1&amp;y=%%20z&amp;u=a%%2Fb#part-2">Link</a>', $domain),
            $allowedDomains,
        );

        // Act
        $result = array_map(static fn(string $link): string => $sanitizer->sanitize($link), $links);

        // Assert
        $this->assertNotEmpty($allowedDomains);
        $this->assertSame($links, $result);
    }

    #[Test]
    #[Group('HtmlSanitizer')]
    #[DataProvider('sanitize_attributes_dataProvider')]
    public function sanitize_givenAttributes_keepsOnlyTheHrefOfALink(string $input, string $expected): void
    {
        // Arrange
        $sanitizer = new HtmlSanitizer();

        // Act
        $result = $sanitizer->sanitize($input);

        // Assert
        $this->assertSame($expected, $result);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function sanitize_attributes_dataProvider(): array
    {
        return [
            'xmlns'                    => ['<b xmlns="x">text</b>', '<b>text</b>'],
            'xmlns with a prefix'      => ['<b xmlns:x="x">text</b>', '<b>text</b>'],
            'xml:lang'                 => ['<b xml:lang="en">text</b>', '<b>text</b>'],
            'xml:href'                 => ['<a xml:href="/x">text</a>', '<a>text</a>'],
            'prefixed next to an href' => ['<a xmlns:href="/x" href="/routes" xml:href="/x" title="x">text</a>', '<a href="/routes">text</a>'],
        ];
    }

    #[Test]
    #[Group('HtmlSanitizer')]
    public function sanitize_givenLineEndingConversionDisabled_keepsTheLineBreaks(): void
    {
        // Arrange
        $sanitizer = new HtmlSanitizer();

        // Act
        $result = $sanitizer->sanitize("Line 1\nLine 2", false);

        // Assert
        $this->assertSame("Line 1\nLine 2", $result);
    }

    #[Test]
    #[Group('HtmlSanitizer')]
    #[DataProvider('stripAllTags_dataProvider')]
    public function stripAllTags_givenInput_returnsTextWithoutTags(?string $input, ?string $expected): void
    {
        // Arrange
        $sanitizer = new HtmlSanitizer();

        // Act
        $result = $sanitizer->stripAllTags($input);

        // Assert
        $this->assertSame($expected, $result);
    }

    /**
     * @return array<string, array{0: string|null, 1: string|null}>
     */
    public static function stripAllTags_dataProvider(): array
    {
        return [
            'null'                                  => [null, null],
            'empty'                                 => ['', ''],
            'plain text'                            => ['Pull the pack left of the boss', 'Pull the pack left of the boss'],
            'plain text with line breaks'           => ["Line 1\nLine 2", "Line 1\nLine 2"],
            'unicode'                               => ['Überpull — 50% 💀', 'Überpull — 50% 💀'],
            'bold'                                  => ['<b>x</b>', 'x'],
            'image with an event handler'           => ['<img src=x onerror=alert(1)>', ''],
            'script keeps its text inert'           => ['<script>alert(1)</script>', 'alert(1)'],
            'allowed link'                          => ['<a href="https://raider.io">Raider.IO</a>', 'Raider.IO'],
            'attribute value containing a bracket'  => ['<img alt=">" src=x>after', '" src=x>after'],
            'comment'                               => ['before<!-- hidden -->after', 'beforeafter'],
            'uppercase tag'                         => ['<SCRIPT>x</SCRIPT>', 'x'],
            'unterminated tag'                      => ['text<img src=x onerror=alert(1)', 'text'],
            'tag rebuilt by stripping another'      => ['<<b>script>alert(1)<</b>/script>', 'alert(1)'],
            'less than with spaces'                 => ['a < b', 'a < b'],
            'less than without spaces before digit' => ['I <3 this route', 'I <3 this route'],
            'less than or equal'                    => ['x <= 5', 'x <= 5'],
            'greater than'                          => ['a > b', 'a > b'],
            'escaped markup stays escaped'          => ['&lt;b&gt;x&lt;/b&gt;', '&lt;b&gt;x&lt;/b&gt;'],
        ];
    }

    #[Test]
    #[Group('HtmlSanitizer')]
    #[DataProvider('toEditableText_dataProvider')]
    public function toEditableText_givenSanitizedInput_returnsTheTypedText(string $typed): void
    {
        // Arrange
        $sanitizer = new HtmlSanitizer();
        $sanitized = $sanitizer->sanitize($typed);

        // Act
        $result = $sanitizer->toEditableText($sanitized);

        // Assert
        $this->assertSame($typed, $result);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function toEditableText_dataProvider(): array
    {
        return [
            'ampersand'             => ['Tom & Jerry'],
            'allowed markup'        => ['<b>bold</b> and <i>italic</i>'],
            'quotes'                => ['They said "pull" and it\'s fine'],
            'less than with spaces' => ['a < b'],
            'non-ascii'             => ['Café crème — 50%'],
        ];
    }
}
