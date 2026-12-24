<?php

namespace Tests\Feature\App\Models\CombatLog;

use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\CombatLog\CombatLogSpellEvent;
use App\Models\CombatLog\CombatLogSpellEventType;
use App\Models\GameVersion\GameVersion;
use App\Models\Spell\Spell;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('CombatLog')]
#[Group('CombatLogEventGameVersionScope')]
#[Group(Tier::FULL)]
final class CombatLogEventGameVersionScopeTest extends PublicTestCase
{
    #[Test]
    public function forGameVersion_givenRetail_returnsRetailAndUnrecordedNpcEvents(): void
    {
        // Arrange
        $combatLogPath = sprintf('/tmp/scope-test-%d.txt', random_int(1, PHP_INT_MAX));

        try {
            $eventIds = $this->createNpcEventPerGameVersion($combatLogPath);

            // Act
            $foundIds = CombatLogNpcEvent::query()
                ->where('combat_log_path', $combatLogPath)
                ->forGameVersion(GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail())
                ->pluck('id')
                ->sort()
                ->values()
                ->all();

            // Assert
            $this->assertSame([$eventIds['unrecorded'], $eventIds['retail']], $foundIds);
        } finally {
            CombatLogNpcEvent::query()->where('combat_log_path', $combatLogPath)->delete();
        }
    }

    #[Test]
    public function forGameVersion_givenNonRetail_returnsOnlyItsOwnNpcEvents(): void
    {
        // Arrange
        $combatLogPath = sprintf('/tmp/scope-test-%d.txt', random_int(1, PHP_INT_MAX));

        try {
            $eventIds = $this->createNpcEventPerGameVersion($combatLogPath);

            // Act
            $foundIds = CombatLogNpcEvent::query()
                ->where('combat_log_path', $combatLogPath)
                ->forGameVersion(GameVersion::query()->where('key', GameVersion::GAME_VERSION_MOP)->firstOrFail())
                ->pluck('id')
                ->all();

            // Assert
            $this->assertSame([$eventIds['mop']], $foundIds);
        } finally {
            CombatLogNpcEvent::query()->where('combat_log_path', $combatLogPath)->delete();
        }
    }

    #[Test]
    public function forGameVersion_givenNonRetail_returnsOnlyItsOwnSpellEvents(): void
    {
        // Arrange
        $combatLogPath = sprintf('/tmp/scope-test-%d.txt', random_int(1, PHP_INT_MAX));

        try {
            $mopEventId = 0;
            foreach ([null, GameVersion::ALL[GameVersion::GAME_VERSION_RETAIL], GameVersion::ALL[GameVersion::GAME_VERSION_MOP]] as $gameVersionId) {
                $event = CombatLogSpellEvent::create([
                    'spell_id'        => 1,
                    'game_version_id' => $gameVersionId,
                    'event_type'      => CombatLogSpellEventType::SpellCreated,
                    'combat_log_path' => $combatLogPath,
                ]);
                $mopEventId = $event->id;
            }

            // Act
            $foundIds = CombatLogSpellEvent::query()
                ->where('combat_log_path', $combatLogPath)
                ->forGameVersion(GameVersion::query()->where('key', GameVersion::GAME_VERSION_MOP)->firstOrFail())
                ->pluck('id')
                ->all();

            // Assert
            $this->assertSame([$mopEventId], $foundIds);
        } finally {
            CombatLogSpellEvent::query()->where('combat_log_path', $combatLogPath)->delete();
        }
    }

    /**
     * @return array{unrecorded: int, retail: int, mop: int}
     */
    private function createNpcEventPerGameVersion(string $combatLogPath): array
    {
        $result = [];
        foreach ([
            'unrecorded' => null,
            'retail'     => GameVersion::ALL[GameVersion::GAME_VERSION_RETAIL],
            'mop'        => GameVersion::ALL[GameVersion::GAME_VERSION_MOP],
        ] as $name => $gameVersionId) {
            $result[$name] = CombatLogNpcEvent::create([
                'npc_id'          => 1,
                'game_version_id' => $gameVersionId,
                'event_type'      => CombatLogNpcEventType::SpellAssigned,
                'model_class'     => Spell::class,
                'model_id'        => 1,
                'combat_log_path' => $combatLogPath,
            ])->id;
        }

        return $result;
    }
}
