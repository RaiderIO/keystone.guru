<?php

namespace Tests\Feature\View\Compendium;

use App\Models\Dungeon;
use App\Models\Expansion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcClassification;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellCategory;
use App\Models\Spell\SpellSchool;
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
final class SpellLinkPreviewTest extends PublicTestCase
{
    use ReadsHeadTags;

    private const string DETAILS = 'See its damage school, cast time, dispel type and what counters it.';

    /**
     * @param array<string, mixed> $spellAttributes
     * @param list<string>         $dungeonNames
     * @param list<string>         $npcNames
     */
    #[Test]
    #[DataProvider('spellProvider')]
    public function render_givenSpell_returnsDescriptionOfWhatIsKnownAboutIt(
        array  $spellAttributes,
        array  $dungeonNames,
        array  $npcNames,
        string $expectedDescription,
    ): void {
        // Arrange
        $spell = $this->makeSpell($spellAttributes, $dungeonNames);
        $npcs  = new EloquentCollection(array_map(fn(string $name): Npc => $this->makeNpc($name), $npcNames));

        // Act
        $html = view('compendium.spell.sections.linkpreview', ['spell' => $spell, 'npcs' => $npcs])->render();

        // Assert
        $this->assertSame($expectedDescription, $this->readHeadTag($html, 'description'));
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: list<string>, 2: list<string>, 3: string}>
     */
    public static function spellProvider(): array
    {
        $fire = ['schools_mask' => SpellSchool::Fire->value];

        return [
            'caster, dungeon and tooltip' => [
                [...$fire, 'description_format' => "Burns the target.\n\nThis stacks."],
                ["King's Rest"],
                ['King Dazar'],
                "Gilded Destruction (Fire) is a spell cast by King Dazar in King's Rest. Burns the target. This stacks.",
            ],
            'several casters and dungeons' => [
                $fire,
                ["King's Rest", 'Freehold'],
                ['King Dazar', 'Zanazal', 'Kula'],
                sprintf("Gilded Destruction (Fire) is a spell cast by King Dazar and 2 other enemies in King's Rest and Freehold. %s", self::DETAILS),
            ],
            'two versions of one dungeon' => [
                $fire,
                ['Naxxramas', 'Naxxramas'],
                ['King Dazar'],
                sprintf('Gilded Destruction (Fire) is a spell cast by King Dazar in Naxxramas. %s', self::DETAILS),
            ],
            'caster without a dungeon' => [
                $fire,
                [],
                ['King Dazar', 'Zanazal'],
                sprintf('Gilded Destruction (Fire) is a spell cast by King Dazar and Zanazal. %s', self::DETAILS),
            ],
            'dungeon without a caster, of no school' => [
                ['category' => SpellCategory::Unknown->translationKey()],
                ["King's Rest"],
                [],
                sprintf("Gilded Destruction is a spell used in King's Rest. %s", self::DETAILS),
            ],
            'class spell' => [
                [...$fire, 'category' => SpellCategory::Mage->translationKey()],
                [],
                [],
                sprintf('Gilded Destruction (Fire) is a spell of the Mage class. %s', self::DETAILS),
            ],
            'nothing known' => [
                ['category' => SpellCategory::Unknown->translationKey()],
                [],
                [],
                sprintf('Gilded Destruction is a spell in World of Warcraft. %s', self::DETAILS),
            ],
        ];
    }

    #[Test]
    public function render_givenBossAmongCasters_namesTheBossFirst(): void
    {
        // Arrange
        $spell = $this->makeSpell([], []);
        $npcs  = new EloquentCollection([
            $this->makeNpc('Zanazal'),
            $this->makeNpc('Kula'),
            $this->makeNpc('King Dazar', NpcClassification::NPC_CLASSIFICATION_FINAL_BOSS),
        ]);

        // Act
        $html = view('compendium.spell.sections.linkpreview', ['spell' => $spell, 'npcs' => $npcs])->render();

        // Assert
        $this->assertStringContainsString('cast by King Dazar and 2 other enemies', (string)$this->readHeadTag($html, 'description'));
    }

    #[Test]
    public function render_givenSpellWithoutOwnDungeon_returnsTheDungeonOfItsCaster(): void
    {
        // Arrange
        $spell = $this->makeSpell([], []);
        $npc   = $this->makeNpc('King Dazar');
        $npc->setRelation('dungeons', new EloquentCollection([$this->makeDungeon("King's Rest", 0)]));

        // Act
        $html = view('compendium.spell.sections.linkpreview', ['spell' => $spell, 'npcs' => new EloquentCollection([$npc])])->render();

        // Assert
        $this->assertStringContainsString("cast by King Dazar in King's Rest.", (string)$this->readHeadTag($html, 'description'));
        $this->assertStringEndsWith('/images/dungeons/bfa/test_dungeon_0.jpg', (string)$this->readHeadTag($html, 'og:image'));
    }

    #[Test]
    public function render_givenLongTooltip_cutsTheDescriptionBetweenWords(): void
    {
        // Arrange
        $spell = $this->makeSpell(['description_format' => str_repeat('inflicting damage ', 40)], []);

        // Act
        $html = view('compendium.spell.sections.linkpreview', ['spell' => $spell, 'npcs' => new EloquentCollection()])->render();

        // Assert
        $description = (string)$this->readHeadTag($html, 'description');
        $this->assertLessThanOrEqual(303, mb_strlen($description));
        $this->assertMatchesRegularExpression('/ (inflicting|damage)\.\.\.$/', $description);
    }

    /**
     * @param array<string, mixed> $attributes
     * @param list<string>         $dungeonNames
     */
    private function makeSpell(array $attributes, array $dungeonNames): Spell
    {
        $spell = new Spell(['id' => 1303267, 'name' => 'Gilded Destruction', ...$attributes]);
        $spell->setRelation('dungeons', new EloquentCollection(array_map($this->makeDungeon(...), $dungeonNames, array_keys($dungeonNames))));

        return $spell;
    }

    private function makeDungeon(string $name, int $index): Dungeon
    {
        return new Dungeon([
            'expansion_id' => Expansion::ALL[Expansion::EXPANSION_BFA],
            'key'          => sprintf('test_dungeon_%d', $index),
            'name'         => $name,
        ]);
    }

    private function makeNpc(string $name, string $classificationKey = NpcClassification::NPC_CLASSIFICATION_ELITE): Npc
    {
        $npc = new Npc(['name' => $name, 'classification_id' => NpcClassification::ALL[$classificationKey]]);
        $npc->setRelation('dungeons', new EloquentCollection());

        return $npc;
    }
}
