<?php

namespace Tests\Unit\App\Service\CombatLog\Filters;

use App\Models\Npc\Npc;
use App\Service\CombatLog\Filters\MappingVersion\CombatFilter;
use App\Service\CombatLog\ResultEvents\EnemyKilled;
use Exception;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;
use Wotuu\WowCombatLog\CombatLogEntry;
use Wotuu\WowCombatLog\CombatLogVersion;

/**
 * Encounter 2128 (Lord and Lady Waycrest) is seeded with both NPCs.
 */
#[Group('CombatLog')]
#[Group('BaseCombatFilter')]
final class BaseCombatFilterEncounterEndTest extends PublicTestCase
{
    private const string ZONE_CHANGE = '3/7/2026 21:12:36.6071  ZONE_CHANGE,1862,"Waycrest Manor",23';

    private const string LORD_WAYCREST_GUID = 'Creature-0-4252-1862-51410-131527-00022C86B2';
    private const string LADY_WAYCREST_GUID = 'Creature-0-4252-1862-51410-131545-00022C86B3';

    #[Test]
    #[Group(Tier::FULL)]
    public function parse_givenDefeatedEncounter_returnsEnemyKilledForEveryEngagedEncounterNpc(): void
    {
        // Arrange
        $resultEvents = collect();
        $filter       = new CombatFilter($resultEvents);
        $this->assertEqualsCanonicalizing([131_527, 131_545], Npc::query()->where('encounter_id', 2_128)->pluck('id')->all());

        // Act
        $this->feed($filter, [
            self::ZONE_CHANGE,
            $this->spellDamage(self::LORD_WAYCREST_GUID),
            $this->spellDamage(self::LADY_WAYCREST_GUID),
            '3/7/2026 21:16:11.2031  ENCOUNTER_END,2128,"Lord and Lady Waycrest",8,5,1,60000',
        ]);

        // Assert
        $killedGuids = $resultEvents->filter(static fn($e) => $e instanceof EnemyKilled)
            ->map(static fn(EnemyKilled $e) => $e->getGuid()->getGuid())->values()->all();
        $this->assertEqualsCanonicalizing([self::LORD_WAYCREST_GUID, self::LADY_WAYCREST_GUID], $killedGuids);
    }

    #[Test]
    public function parse_givenWipedEncounter_returnsNoEnemyKilled(): void
    {
        // Arrange
        $resultEvents = collect();
        $filter       = new CombatFilter($resultEvents);

        // Act
        $this->feed($filter, [
            self::ZONE_CHANGE,
            $this->spellDamage(self::LORD_WAYCREST_GUID),
            '3/7/2026 21:16:11.2031  ENCOUNTER_END,2128,"Lord and Lady Waycrest",8,5,0,60000',
        ]);

        // Assert
        $this->assertCount(0, $resultEvents->filter(static fn($e) => $e instanceof EnemyKilled));
    }

    /**
     * A player damaging a creature - the advanced data's info GUID is what puts the creature in combat.
     */
    private function spellDamage(string $creatureGuid): string
    {
        return sprintf(
            '3/7/2026 21:14:55.1021  SPELL_DAMAGE,Player-633-0A64192A,"Virgilus-Darkspear-EU",0x512,0x80000000,'
            . '%s,"Waycrest",0x10a48,0x80000000,52174,"Heroic Leap",0x1,'
            . '%s,0000000000000000,943271,943740,0,0,1176,0,0,0,0,21262,21262,0,'
            . '1305.82,2076.09,2500,5.3831,90,469,629,-1,1,0,0,0,nil,nil,nil,AOE',
            $creatureGuid,
            $creatureGuid,
        );
    }

    /**
     * @param string[] $rawEvents
     *
     * @throws Exception
     */
    private function feed(CombatFilter $filter, array $rawEvents): void
    {
        foreach ($rawEvents as $lineNr => $rawEvent) {
            $parsedEvent = new CombatLogEntry($rawEvent)->parseEvent([], CombatLogVersion::RETAIL_12_0_1);

            if ($parsedEvent !== null) {
                $filter->parse($parsedEvent, $lineNr + 1);
            }
        }
    }
}
