<?php

namespace Tests\Feature\Controller\Compendium;

use App\Models\CharacterClass;
use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\Npc\Npc;
use App\Service\Season\SeasonServiceInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ReadsHeadTags;
use Tests\Fixtures\Traits\CreatesSpell;
use Tests\Fixtures\Traits\GeneratesRetailCompendiumUrls;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('Compendium')]
#[Group(Tier::FULL)]
final class CompendiumLinkPreviewTest extends PublicTestCase
{
    use CreatesSpell;
    use GeneratesRetailCompendiumUrls;
    use ReadsHeadTags;

    #[Test]
    #[DataProvider('dungeonPageProvider')]
    public function page_givenDungeon_returnsTitleDescriptionAndImageOfThatDungeon(string $routeName): void
    {
        // Arrange - a dungeon of the current season, the activity page redirects away from any other
        $dungeon = $this->findCurrentSeasonDungeon();

        // Act
        $response = $this->get(route($routeName, array_filter([
            'dungeon'        => $dungeon,
            'date'           => $routeName === 'compendium.activity.day' ? now()->subDay()->format('Y-m-d') : null,
            'characterClass' => $routeName === 'compendium.class.show.dungeon' ? CharacterClass::query()->firstOrFail() : null,
        ])));

        // Assert
        $response->assertOk();
        $html        = (string)$response->getContent();
        $dungeonName = __($dungeon->name);
        $this->assertStringContainsString($dungeonName, (string)$this->readHeadTag($html, 'description'));
        $this->assertStringContainsString($dungeonName, (string)$this->readHeadTag($html, 'og:title'));
        $this->assertSame($dungeon->getLinkPreviewImageUrl(), $this->readHeadTag($html, 'og:image'));
        $this->assertMatchesRegularExpression(sprintf('/<title>[^<]*%s[^<]*<\/title>/', preg_quote(e($dungeonName), '/')), $html);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function dungeonPageProvider(): array
    {
        return [
            'npcs'         => ['npc.compendium.index.dungeon'],
            'spells'       => ['spell.compendium.index.dungeon'],
            'activity'     => ['compendium.activity'],
            'activity day' => ['compendium.activity.day'],
            'tuning'       => ['compendium.tuning'],
            'class'        => ['compendium.class.show.dungeon'],
        ];
    }

    #[Test]
    #[DataProvider('generalPageProvider')]
    public function page_givenNoDungeon_returnsItsOwnDescription(string $routeName, string $descriptionKey): void
    {
        // Act
        $response = $this->get(route($routeName));

        // Assert
        $response->assertOk();
        $this->assertSame(__($descriptionKey), $this->readHeadTag((string)$response->getContent(), 'description'));
        $this->assertNotSame($descriptionKey, __($descriptionKey));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function generalPageProvider(): array
    {
        return [
            'landing page' => ['compendium.index', 'view_compendium.index.linkpreview_description'],
            'tuning'       => ['compendium.tuning.index', 'view_compendium.tuning.index.linkpreview_description'],
            'classes'      => ['compendium.class.index', 'view_compendium.class.index.linkpreview_description'],
        ];
    }

    #[Test]
    public function npcShow_givenNpc_returnsDescriptionThatNamesIt(): void
    {
        // Arrange
        $npc = Npc::query()->whereHas('dungeons')->firstOrFail();

        // Act
        $response = $this->get(route('npc.compendium.show', $npc));

        // Assert
        $response->assertOk();
        $this->assertStringStartsWith(sprintf('%s is ', __($npc->name)), (string)$this->readHeadTag((string)$response->getContent(), 'description'));
    }

    #[Test]
    public function spellShow_givenSpell_returnsDescriptionThatNamesIt(): void
    {
        // Arrange
        $spell = $this->createSpell(['name' => 'Quaking Leap', 'schools_mask' => 0]);

        // Act
        $response = $this->get(route('spell.compendium.show', $spell));

        // Assert
        $response->assertOk();
        $this->assertStringStartsWith('Quaking Leap is ', (string)$this->readHeadTag((string)$response->getContent(), 'description'));
    }

    private function findCurrentSeasonDungeon(): Dungeon
    {
        $season = app(SeasonServiceInterface::class)->getCurrentSeason(GameServerRegion::getDefaultRegion());
        $this->assertNotNull($season);

        return $season->dungeons()->firstOrFail();
    }
}
