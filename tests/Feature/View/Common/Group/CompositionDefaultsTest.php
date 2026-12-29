<?php

namespace Tests\Feature\View\Common\Group;

use App\Models\CharacterRace;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRoutePlayerRace;
use App\Models\Faction;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The group composition is rendered in the route settings modal and again in the lazily loaded create route modal, so its
 * options have to name the form they belong to.
 */
#[Group('View')]
#[Group(Tier::FULL)]
final class CompositionDefaultsTest extends PublicTestCase
{
    use ProvidesDungeon;

    #[Test]
    public function edit_givenARoute_passesItsPartyToTheRouteSettingsComposition(): void
    {
        // Arrange
        $owner        = null;
        $dungeonRoute = null;

        try {
            $owner                      = User::factory()->create();
            [$dungeon, $mappingVersion] = $this->findDungeon(
                facadeEnabled:       false,
                dungeonActive:       true,
                requireDefaultFloor: true,
                resolve:             static fn(Dungeon $dungeon) => true,
            );
            $dungeonRoute = DungeonRoute::factory()->create([
                'author_id'          => $owner->id,
                'dungeon_id'         => $dungeon->id,
                'mapping_version_id' => $mappingVersion->id,
                'expires_at'         => null,
                'faction_id'         => Faction::ALL[Faction::FACTION_ALLIANCE],
            ]);
            $race = CharacterRace::query()->firstOrFail();
            DungeonRoutePlayerRace::query()->create([
                'dungeon_route_id'  => $dungeonRoute->id,
                'character_race_id' => $race->id,
            ]);

            // Act
            $response = $this->actingAs($owner)->followingRedirects()->get(route('dungeonroute.edit', [
                'dungeon'      => $dungeonRoute->dungeon,
                'dungeonroute' => $dungeonRoute,
                'title'        => $dungeonRoute->getTitleSlug(),
            ]));

            // Assert
            $response->assertOk();
            $this->assertTrue(preg_match("/'common\\/group\\/composition', (\\{.*\\})\\);/", $response->content(), $matches) === 1);
            $options = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('#route_settings_composition', $options['rootSelector']);
            $this->assertSame((string)Faction::ALL[Faction::FACTION_ALLIANCE], $options['defaults']['faction']);
            $this->assertSame([['id' => $race->id]], $options['defaults']['races']);
        } finally {
            $dungeonRoute?->delete();
            $owner?->delete();
        }
    }
}
