<?php

namespace Tests\Feature\View\Common\Dungeon;

use App\Models\Dungeon;
use DOMDocument;
use DOMNameSpaceNode;
use DOMNode;
use DOMNodeList;
use DOMXPath;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('View')]
#[Group('GridCards')]
#[Group(Tier::FULL)]
final class GridCardsTest extends PublicTestCase
{
    private const string PUG_FRIENDLY_HREF = '/route/test/pug-friendly';
    private const string EXPERT_HREF       = '/route/test/expert';

    #[Test]
    public function render_givenLinks_neverHidesALinkAtAnyBreakpoint(): void
    {
        // Arrange
        $dungeon = Dungeon::query()->firstOrFail();

        // Act
        $xpath = $this->renderGridCards($dungeon, [
            ['href' => self::PUG_FRIENDLY_HREF, 'text' => 'Pug friendly'],
            ['href' => self::EXPERT_HREF, 'text' => 'Expert'],
        ]);

        // Assert
        foreach ([self::PUG_FRIENDLY_HREF, self::EXPERT_HREF] as $href) {
            $this->assertSame(1, $this->queryXPath($xpath, sprintf('//a[@href="%s"]', $href))->length);
            $this->assertSame(
                0,
                $this->queryXPath($xpath, sprintf('//a[@href="%s"]/ancestor-or-self::*[%s]', $href, $this->hasClass('d-none')))->length,
                sprintf('The link to %s sits inside an element that is hidden below a breakpoint', $href),
            );
        }
    }

    #[Test]
    public function render_givenTwoLinks_separatesThemWithADotOnlyFromLgUp(): void
    {
        // Arrange
        $dungeon = Dungeon::query()->firstOrFail();

        // Act
        $xpath = $this->renderGridCards($dungeon, [
            ['href' => self::PUG_FRIENDLY_HREF, 'text' => 'Pug friendly'],
            ['href' => self::EXPERT_HREF, 'text' => 'Expert'],
        ]);

        // Assert
        $separators = $this->queryXPath($xpath, sprintf('//*[%s][%s]', $this->hasClass('d-none'), $this->hasClass('d-lg-inline')));
        $this->assertSame(1, $separators->length);
        $separator = $separators->item(0);
        $this->assertInstanceOf(DOMNode::class, $separator);
        $this->assertSame('·', trim($separator->textContent));
        $this->assertSame(
            1,
            $this->queryXPath($xpath, sprintf('//a[@href="%s"]/following-sibling::*[1][%s]', self::PUG_FRIENDLY_HREF, $this->hasClass('d-none')))->length,
            'The separator sits between the two links',
        );
    }

    #[Test]
    public function render_givenOneLink_rendersNoSeparator(): void
    {
        // Arrange
        $dungeon = Dungeon::query()->firstOrFail();

        // Act
        $xpath = $this->renderGridCards($dungeon, [
            ['href' => self::EXPERT_HREF, 'text' => 'Expert'],
        ]);

        // Assert
        $this->assertSame(1, $this->queryXPath($xpath, sprintf('//a[@href="%s"]', self::EXPERT_HREF))->length);
        $this->assertStringNotContainsString('·', $xpath->document->textContent);
    }

    #[Test]
    public function render_givenDungeon_centersTheDungeonNameVerticallyOnItsImage(): void
    {
        // Arrange
        $dungeon = Dungeon::query()->firstOrFail();

        // Act
        $xpath = $this->renderGridCards($dungeon, [
            ['href' => self::EXPERT_HREF, 'text' => 'Expert'],
        ]);

        // Assert
        $this->assertSame(1, $this->queryXPath($xpath, sprintf('//*[%s]', $this->hasClass('dungeon_card_dungeon_name')))->length);
        $this->assertSame(
            1,
            $this->queryXPath($xpath, sprintf(
                '//*[%s][%s][%s]',
                $this->hasClass('dungeon_card_dungeon_name'),
                $this->hasClass('top-50'),
                $this->hasClass('translate-middle-y'),
            ))->length,
            'The dungeon name is offset to the middle of its positioning parent',
        );
        $this->assertSame(
            1,
            $this->queryXPath($xpath, sprintf(
                '//a[%s][img][*[%s]]',
                $this->hasClass('position-relative'),
                $this->hasClass('dungeon_card_dungeon_name'),
            ))->length,
            'The dungeon name is positioned against the image link, not the whole card',
        );
    }

    /**
     * @param list<array{href: string, text: string}> $links
     */
    private function renderGridCards(Dungeon $dungeon, array $links): DOMXPath
    {
        $html = view('common.dungeon.gridcards', [
            'dungeons'        => collect([$dungeon]),
            'colCount'        => 12,
            'useAbbreviation' => true,
            'links'           => collect([$dungeon->key => collect($links)]),
            'imageLinks'      => [$dungeon->key => '/discover/test'],
        ])->render();

        $document = new DOMDocument();
        @$document->loadHTML(sprintf('<?xml encoding="UTF-8">%s', $html));

        return new DOMXPath($document);
    }

    private function hasClass(string $class): string
    {
        return sprintf('contains(concat(" ", normalize-space(@class), " "), " %s ")', $class);
    }

    /**
     * @return DOMNodeList<DOMNameSpaceNode|DOMNode>
     */
    private function queryXPath(DOMXPath $xpath, string $expression): DOMNodeList
    {
        $nodes = $xpath->query($expression);
        $this->assertInstanceOf(DOMNodeList::class, $nodes);

        return $nodes;
    }
}
