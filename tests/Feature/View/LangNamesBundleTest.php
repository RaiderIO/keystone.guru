<?php

namespace Tests\Feature\View;

use App\Models\GameVersion\GameVersion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * JavaScript looks npc and spell names up on the pages with a map and in the compendium's npc and spell tables. Their
 * translations are a bundle of their own, which only those pages load.
 */
#[Group('View')]
#[Group('Layout')]
#[Group(Tier::FULL)]
final class LangNamesBundleTest extends PublicTestCase
{
    use ProvidesDungeon;

    private const string LANG_BUNDLE       = 'js/lang-en_US-';
    private const string LANG_NAMES_BUNDLE = 'js/lang-names-en_US-';

    #[Test]
    #[DataProvider('namesPageProvider')]
    public function page_givenJavaScriptThatLooksUpNames_loadsTheNamesAfterTheMainBundle(string $routeName): void
    {
        // Arrange
        $this->actingAsGuest();
        $gameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
        [$dungeon]   = $this->findDungeon(gameVersion: $gameVersion, dungeonActive: true, requireDefaultFloor: true);

        // Act
        $response = $this->followingRedirects()->get(route($routeName, ['gameVersion' => $gameVersion, 'dungeon' => $dungeon]));

        // Assert
        $response->assertOk();
        $response->assertSeeInOrder([self::LANG_BUNDLE, self::LANG_NAMES_BUNDLE], false);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function namesPageProvider(): array
    {
        return [
            'map'                    => ['dungeon.explore.gameversion.view'],
            'compendium npc table'   => ['npc.compendium.index.dungeon'],
            'compendium spell table' => ['spell.compendium.index.dungeon'],
        ];
    }

    #[Test]
    public function page_givenNoMapOrNameTable_loadsOnlyTheMainBundle(): void
    {
        // Arrange
        $this->actingAsGuest();

        // Act
        $response = $this->get(route('misc.credits'));

        // Assert
        $response->assertOk();
        $response->assertSee(self::LANG_BUNDLE, false);
        $response->assertDontSee(self::LANG_NAMES_BUNDLE, false);
    }
}
