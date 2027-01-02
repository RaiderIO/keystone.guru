<?php

namespace Tests\Feature\View\Compendium;

use App\Models\Characteristic;
use App\Models\Dungeon;
use App\Models\Expansion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcClassification;
use App\Models\Spell\Spell;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ReadsHeadTags;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('View')]
#[Group('Compendium')]
#[Group(Tier::FULL)]
final class NpcLinkPreviewTest extends PublicTestCase
{
    use ReadsHeadTags;

    /**
     * @param list<string> $dungeonNames
     * @param list<string> $spellNames
     */
    #[Test]
    #[DataProvider('npcProvider')]
    public function render_givenNpc_returnsDescriptionOfWhatIsKnownAboutIt(
        ?string $classificationKey,
        array   $dungeonNames,
        array   $spellNames,
        bool    $hasCharacteristics,
        string  $expectedDescription,
    ): void {
        // Arrange
        $npc = $this->makeNpc($classificationKey, $dungeonNames, $spellNames, $hasCharacteristics);

        // Act
        $html = view('compendium.npc.sections.linkpreview', ['npc' => $npc])->render();

        // Assert
        $this->assertSame($expectedDescription, $this->readHeadTag($html, 'description'));
    }

    /**
     * @return array<string, array{0: string|null, 1: list<string>, 2: list<string>, 3: bool, 4: string}>
     */
    public static function npcProvider(): array
    {
        return [
            'final boss with spells' => [
                NpcClassification::NPC_CLASSIFICATION_FINAL_BOSS,
                ["King's Rest"],
                ['Quaking Leap', 'Gilded Destruction', 'Blade Combo'],
                true,
                "King Dazar is the final boss of King's Rest. See spells such as Quaking Leap and Gilded Destruction, with their damage school, dispel type and what counters them.",
            ],
            'boss with one spell under two ids' => [
                NpcClassification::NPC_CLASSIFICATION_BOSS,
                ["King's Rest"],
                ['Quaking Leap', 'Quaking Leap'],
                true,
                "King Dazar is a boss in King's Rest. See the spell Quaking Leap, with its damage school, dispel type and what counters it.",
            ],
            'elite in two dungeons without spells' => [
                NpcClassification::NPC_CLASSIFICATION_ELITE,
                ["King's Rest", 'Freehold'],
                [],
                true,
                "King Dazar is an elite enemy in King's Rest and Freehold. See its health, creature type and which crowd control works on it.",
            ],
            'boss in two versions of one dungeon' => [
                NpcClassification::NPC_CLASSIFICATION_BOSS,
                ['Naxxramas', 'Naxxramas'],
                [],
                false,
                'King Dazar is a boss in Naxxramas. See its health, creature type and how it reacts to players.',
            ],
            'unknown classification in three dungeons with nothing recorded' => [
                null,
                ["King's Rest", 'Freehold', 'Tol Dagor'],
                [],
                false,
                "King Dazar is an enemy in King's Rest and 2 other dungeons. See its health, creature type and how it reacts to players.",
            ],
            'no dungeon' => [
                NpcClassification::NPC_CLASSIFICATION_NORMAL,
                [],
                [],
                false,
                'King Dazar is an enemy in World of Warcraft. See its health, creature type and how it reacts to players.',
            ],
        ];
    }

    #[Test]
    public function render_givenNpcInDungeon_returnsTheDungeonImageAndTheNpcTitle(): void
    {
        // Arrange
        $npc = $this->makeNpc(NpcClassification::NPC_CLASSIFICATION_BOSS, ["King's Rest"], [], false);

        // Act
        $html = view('compendium.npc.sections.linkpreview', ['npc' => $npc])->render();

        // Assert
        $this->assertStringEndsWith('/images/dungeons/bfa/test_dungeon_0.jpg', (string)$this->readHeadTag($html, 'og:image'));
        $this->assertSame('King Dazar - NPC Compendium | Keystone.guru', $this->readHeadTag($html, 'og:title'));
    }

    /**
     * @param list<string> $dungeonNames
     * @param list<string> $spellNames
     */
    private function makeNpc(?string $classificationKey, array $dungeonNames, array $spellNames, bool $hasCharacteristics): Npc
    {
        $npc = new Npc(['id' => 136160, 'name' => 'King Dazar']);
        $npc->setRelation('classification', $classificationKey === null ? null : new NpcClassification()->forceFill(['key' => $classificationKey]));
        $npc->setRelation('dungeons', new EloquentCollection(array_map(
            static fn(string $name, int $index): Dungeon => new Dungeon([
                'expansion_id' => Expansion::ALL[Expansion::EXPANSION_BFA],
                'key'          => sprintf('test_dungeon_%d', $index),
                'name'         => $name,
            ]),
            $dungeonNames,
            array_keys($dungeonNames),
        )));
        $npc->setRelation('spells', new EloquentCollection(array_map(static fn(string $name): Spell => new Spell(['name' => $name]), $spellNames)));
        $npc->setRelation('characteristics', new EloquentCollection($hasCharacteristics ? [new Characteristic()] : []));

        return $npc;
    }
}
