<?php

namespace Tests\Feature\App\Service\RaiderIO\Dtos;

use App\Models\CharacterClass;
use App\Models\CharacterClassSpecialization;
use App\Models\CombatLog\CombatLogEventDataType;
use App\Models\CombatLog\CombatLogEventEventType;
use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\Spell\Spell;
use App\Service\RaiderIO\Dtos\HeatmapDataFilter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('RaiderIO')]
#[Group('HeatmapDataFilter')]
final class HeatmapDataFilterTest extends PublicTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'keystoneguru.heatmap.api.min_required_sample_factor_default' => 0.0005,
            'keystoneguru.heatmap.api.floors_as_array'                    => true,
        ]);
    }

    #[Test]
    public function toArray_givenDungeon_returnsTheMythicPlusParametersInTheirOriginalOrder(): void
    {
        // Arrange
        $dungeon = Dungeon::where('key', DungeonKey::THE_STONEVAULT->value)->firstOrFail();
        $filter  = HeatmapDataFilter::fromArray($this->getRequestArray($dungeon), GameServerRegion::getDefaultRegion())
            ->setSeason(Season::query()->findOrFail(Season::SEASON_MIDNIGHT_S1));

        // Act
        $result = $filter->toArray();

        // Assert
        $this->assertSame([
            'challengeModeId'          => $dungeon->challenge_mode_id,
            'type'                     => CombatLogEventEventType::PlayerDeath->value,
            'dataType'                 => CombatLogEventDataType::PlayerPosition->value,
            'minMythicLevel'           => 10,
            'maxMythicLevel'           => 12,
            'minItemLevel'             => 600,
            'maxItemLevel'             => 700,
            'minPlayerDeaths'          => 0,
            'maxPlayerDeaths'          => 3,
            'minTimerFraction'         => 0.5,
            'maxTimerFraction'         => 1.0,
            'excludeAffixIds'          => '9',
            'excludeClassIds'          => '1',
            'season'                   => 'season-mn-1',
            'region'                   => 'eu',
            'minRequiredSamplesFactor' => 0.0005,
            'floorsAsArray'            => 'true',
        ], $result);
    }

    #[Test]
    public function toArray_givenDungeonWithClassSpecSpellAndWeekFilters_keepsThemAll(): void
    {
        // Arrange
        $dungeon = Dungeon::where('key', DungeonKey::THE_STONEVAULT->value)->firstOrFail();
        $filter  = HeatmapDataFilter::fromArray($this->getClassSpecSpellAndWeekRequestArray($dungeon), GameServerRegion::getDefaultRegion());

        // Act
        $result = $filter->toArray();

        // Assert - every parameter but the dungeon id, which toArray() sends as the challengeModeId
        $requestArray = $this->getClassSpecSpellAndWeekRequestArray($dungeon);
        unset($requestArray['dungeonId']);
        $this->assertEqualsCanonicalizing(array_keys($requestArray), array_keys(array_intersect_key($result, $requestArray)));
    }

    /**
     * @return array<string, mixed>
     */
    private function getClassSpecSpellAndWeekRequestArray(Dungeon $dungeon): array
    {
        return [
            'dungeonId'                  => $dungeon->id,
            'type'                       => CombatLogEventEventType::PlayerDeath->value,
            'dataType'                   => CombatLogEventDataType::PlayerPosition->value,
            'includeClassIds'            => [CharacterClass::query()->firstOrFail()->class_id],
            'excludeClassIds'            => '2',
            'includeSpecIds'             => [CharacterClassSpecialization::query()->firstOrFail()->specialization_id],
            'excludeSpecIds'             => '3',
            'includePlayerDeathClassIds' => [CharacterClass::query()->firstOrFail()->class_id],
            'excludePlayerDeathClassIds' => '4',
            'includePlayerDeathSpecIds'  => [CharacterClassSpecialization::query()->firstOrFail()->specialization_id],
            'excludePlayerDeathSpecIds'  => '5',
            'includePlayerSpellIds'      => [Spell::query()->firstOrFail()->id],
            'minPeriod'                  => 1000,
            'maxPeriod'                  => 1003,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getRequestArray(Dungeon $dungeon): array
    {
        return [
            'dungeonId'        => $dungeon->id,
            'type'             => CombatLogEventEventType::PlayerDeath->value,
            'dataType'         => CombatLogEventDataType::PlayerPosition->value,
            'region'           => 'eu',
            'minMythicLevel'   => 10,
            'maxMythicLevel'   => 12,
            'minItemLevel'     => 600,
            'maxItemLevel'     => 700,
            'minPlayerDeaths'  => 0,
            'maxPlayerDeaths'  => 3,
            'minTimerFraction' => 0.5,
            'maxTimerFraction' => 1.0,
            'excludeAffixIds'  => '9',
            'excludeClassIds'  => '1',
        ];
    }
}
