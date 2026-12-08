<?php

namespace Tests\Unit\App\Models\Npc;

use App\Mcp\Support\NpcFormatter;
use App\Models\GameVersion\GameVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcAggressiveness;
use App\Models\Npc\NpcClass;
use App\Models\Npc\NpcType;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

/**
 * npcs.aggressiveness reads as a NpcAggressiveness case, while everything that serializes the NPC (map context,
 * mapping:save's npcs.json, MCP tools) keeps seeing the stored string.
 */
#[Group('Models')]
#[Group('Npc')]
final class NpcAggressivenessCastTest extends PublicTestCase
{
    #[Test]
    #[DataProvider('aggressivenessProvider')]
    public function getAttribute_givenAStoredAggressiveness_returnsTheEnumCase(string $storedValue, NpcAggressiveness $expectedCase): void
    {
        // Arrange
        $npc = new Npc();
        $npc->setRawAttributes(['aggressiveness' => $storedValue]);

        // Act
        $result = $npc->getAttribute('aggressiveness');

        // Assert
        $this->assertSame($expectedCase, $result);
    }

    #[Test]
    #[DataProvider('aggressivenessProvider')]
    public function attributesToArray_givenAStoredAggressiveness_returnsTheStoredString(string $storedValue, NpcAggressiveness $expectedCase): void
    {
        // Arrange
        $npc = new Npc();
        $npc->setRawAttributes([
            'id'             => 1,
            'name'           => 'Test Npc',
            'aggressiveness' => $storedValue,
        ]);

        // Act
        $result = $npc->attributesToArray();

        // Assert
        $this->assertSame($storedValue, $result['aggressiveness'] ?? null);
    }

    /**
     * @return array<string, array{string, NpcAggressiveness}>
     */
    public static function aggressivenessProvider(): array
    {
        return [
            'aggressive' => ['aggressive', NpcAggressiveness::Aggressive],
            'unfriendly' => ['unfriendly', NpcAggressiveness::Unfriendly],
            'neutral'    => ['neutral', NpcAggressiveness::Neutral],
            'friendly'   => ['friendly', NpcAggressiveness::Friendly],
            'awakened'   => ['awakened', NpcAggressiveness::Awakened],
        ];
    }

    #[Test]
    public function getAttribute_givenANewNpc_returnsTheColumnDefaultAggressive(): void
    {
        // Arrange
        $npc = new Npc();

        // Act
        $result = $npc->getAttribute('aggressiveness');

        // Assert
        $this->assertSame(NpcAggressiveness::Aggressive, $result);
    }

    #[Test]
    public function format_givenAnUnfriendlyNpc_returnsTheStoredString(): void
    {
        // Arrange
        $npc = new Npc();
        $npc->setRawAttributes([
            'id'             => 1,
            'name'           => 'Test Npc',
            'aggressiveness' => NpcAggressiveness::Unfriendly->value,
        ]);
        $npc->setRelation('classification', null);
        $npc->setRelation('type', new NpcType(['type' => 'Humanoid']));
        $npc->setRelation('class', new NpcClass(['key' => 'melee']));
        $npc->setRelation('npcHealths', new Collection());
        $gameVersion = new GameVersion();

        // Act
        $result = (new NpcFormatter())->format($npc, $gameVersion, null, null, [], false);

        // Assert
        $this->assertSame('unfriendly', $result['aggressiveness']);
    }
}
