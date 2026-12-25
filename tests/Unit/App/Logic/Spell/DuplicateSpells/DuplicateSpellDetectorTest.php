<?php

namespace Tests\Unit\App\Logic\Spell\DuplicateSpells;

use App\Logic\Spell\DuplicateSpells\DuplicateSpellDetector;
use App\Logic\Spell\DuplicateSpells\DuplicateSpellDifference;
use App\Logic\Spell\DuplicateSpells\DuplicateSpellGroup;
use App\Models\Spell\Spell;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Spell')]
#[Group('DuplicateSpells')]
final class DuplicateSpellDetectorTest extends PublicTestCase
{
    private const int CAST_ID = 100;

    private const int EFFECT_ID = 101;

    private const array NAMES_BY_SPELL_ID = [self::CAST_ID => 'Runic Brand', self::EFFECT_ID => 'runic brand '];

    private const int NPC_ID = 1;

    private const int OTHER_NPC_ID = 2;

    #[Test]
    public function detect_givenCastAndItsEffect_returnsTheEffectToHide(): void
    {
        // Act
        $groups = $this->detect([$this->makeCast(), $this->makeEffect()]);

        // Assert
        $this->assertCount(1, $groups);
        $this->assertSame([self::EFFECT_ID => self::CAST_ID], $groups->firstOrFail()->keptIdByHiddenId);
        $this->assertFalse($groups->firstOrFail()->isCandidate());
    }

    #[Test]
    public function detect_givenNpcWithOnlyTheEffect_returnsACandidateAndHidesNothing(): void
    {
        // Act
        $groups = $this->detect(
            [$this->makeCast(), $this->makeEffect()],
            [self::CAST_ID => [self::NPC_ID], self::EFFECT_ID => [self::NPC_ID, self::OTHER_NPC_ID]],
        );

        // Assert
        $this->assertCandidate($groups);
        $this->assertSame([self::EFFECT_ID => [self::OTHER_NPC_ID]], $groups->firstOrFail()->lastOfNpcIds);
    }

    #[Test]
    public function detect_givenSameNameOnDifferentNpcs_returnsNoGroup(): void
    {
        // Act
        $groups = $this->detect(
            [$this->makeCast(), $this->makeEffect()],
            [self::CAST_ID => [self::NPC_ID], self::EFFECT_ID => [self::OTHER_NPC_ID]],
        );

        // Assert
        $this->assertCount(0, $groups);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[Test]
    #[DataProvider('detect_givenEffectThatSaysSomethingElse_returnsACandidate_dataProvider')]
    public function detect_givenEffectThatSaysSomethingElse_returnsACandidate(array $attributes): void
    {
        // Act
        $groups = $this->detect([$this->makeCast(), $this->makeEffect($attributes)]);

        // Assert
        $this->assertCandidate($groups);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function detect_givenEffectThatSaysSomethingElse_returnsACandidate_dataProvider(): array
    {
        return [
            'another ability'      => [['description_template' => 'Another ability.']],
            'other damage'         => [['description_values' => [['kind' => 'damage', 'text' => '99,250'], ['kind' => 'duration', 'text' => '12 sec']]]],
            'other description'    => [['description_format' => 'Creates a brand.']],
            'dispel type'          => [['dispel_type' => 'spelldispeltype.magic']],
            'mechanic'             => [['mechanic' => 'spellmechanic.stunned']],
            'school'               => [['schools_mask' => 16]],
            'miss type'            => [['miss_types_mask' => 1]],
            'counter'              => [['counters_mask' => 1]],
            'bypassed immunity'    => [['bypasses_immunities_mask' => 1]],
            'characteristic'       => [['characteristic_id' => 19]],
            'debuff'               => [['debuff' => true]],
            'aura'                 => [['aura' => true]],
            'cooldown'             => [['cooldown_ms' => 5000]],
            'undescribed duration' => [['duration' => 9000]],
            'cast time of its own' => [['cast_time' => 2500]],
            'assignable to a pull' => [['selectable' => true]],
        ];
    }

    #[Test]
    public function detect_givenSameDamageAndAnotherAbsorb_returnsACandidateThatDiffersInDescription(): void
    {
        // Arrange - Spiny Shield, whose absorb is scaled by another multiplier than its damage
        $getValues = static fn(string $absorb): array => [['kind' => 'healing', 'text' => $absorb], ['kind' => 'damage', 'text' => '4,849']];

        // Act
        $groups = $this->detect([
            $this->makeCast(['description_values' => $getValues('500,090'), 'damage_multiplier' => 96980, 'healing_multiplier' => 50009]),
            $this->makeEffect(['description_values' => $getValues('4,849'), 'damage_multiplier' => 96980]),
        ]);

        // Assert
        $this->assertCandidate($groups);
        $this->assertSame([self::EFFECT_ID => [DuplicateSpellDifference::Description]], $groups->firstOrFail()->suggestion?->differencesBySpellId);
    }

    #[Test]
    public function detect_givenDurationTheCastDescribes_returnsTheEffectToHide(): void
    {
        // Act
        $groups = $this->detect([$this->makeCast(), $this->makeEffect(['duration' => 12000])]);

        // Assert
        $this->assertSame([self::EFFECT_ID => self::CAST_ID], $groups->firstOrFail()->keptIdByHiddenId);
    }

    #[Test]
    public function detect_givenNoCastTimeOnEither_returnsTheOneThatAddsNothingToHide(): void
    {
        // Act
        $groups = $this->detect([$this->makeCast(['cast_time' => 0]), $this->makeEffect(['miss_types_mask' => 1])]);

        // Assert
        $this->assertSame([self::CAST_ID => self::EFFECT_ID], $groups->firstOrFail()->keptIdByHiddenId);
    }

    #[Test]
    public function detect_givenSpellsThatSayTheSame_keepsTheOneMdtLists(): void
    {
        // Act
        $groups = $this->detect(
            [$this->makeCast(['cast_time' => 0]), $this->makeEffect()],
            mdtSpellIds: [self::EFFECT_ID => self::EFFECT_ID],
        );

        // Assert
        $this->assertSame([self::CAST_ID => self::EFFECT_ID], $groups->firstOrFail()->keptIdByHiddenId);
    }

    #[Test]
    public function detect_givenMdtListsOnlyTheSpellThatSaysLess_returnsACandidate(): void
    {
        // Act
        $groups = $this->detect([$this->makeCast(), $this->makeEffect()], mdtSpellIds: [self::EFFECT_ID => self::EFFECT_ID]);

        // Assert
        $this->assertCandidate($groups);
        $this->assertTrue($groups->firstOrFail()->suggestion?->isMissingFromMdt());
    }

    #[Test]
    public function detect_givenEffectWithAnotherMissType_suggestsTheCastAndNamesWhatIsLost(): void
    {
        // Act
        $groups = $this->detect([$this->makeCast(), $this->makeEffect(['miss_types_mask' => 1])], mdtSpellIds: [self::CAST_ID => self::CAST_ID]);

        // Assert
        $suggestion = $groups->firstOrFail()->suggestion;
        $this->assertNotNull($suggestion);
        $this->assertSame(self::CAST_ID, $suggestion->keptSpellId);
        $this->assertSame([self::EFFECT_ID => [DuplicateSpellDifference::MissTypes]], $suggestion->differencesBySpellId);
        $this->assertTrue($suggestion->isOnlyOneListedByMdt());
        $this->assertTrue($suggestion->differsInCombatLogFlagsOnly());
    }

    #[Test]
    public function detect_givenEffectWithAnotherSchool_suggestsNoFlagsOnlyDifference(): void
    {
        // Act
        $groups = $this->detect([$this->makeCast(), $this->makeEffect(['schools_mask' => 16])]);

        // Assert
        $this->assertFalse($groups->firstOrFail()->suggestion?->differsInCombatLogFlagsOnly());
    }

    #[Test]
    public function detect_givenSpellThatIsTheLastOnAnNpc_suggestsThatOne(): void
    {
        // Act
        $groups = $this->detect(
            [$this->makeCast(), $this->makeEffect()],
            [self::CAST_ID => [self::NPC_ID], self::EFFECT_ID => [self::NPC_ID, self::OTHER_NPC_ID]],
        );

        // Assert
        $this->assertSame(self::EFFECT_ID, $groups->firstOrFail()->suggestion?->keptSpellId);
    }

    #[Test]
    public function detect_givenEffectAnAdminShowedAgain_returnsACandidateAndHidesNothing(): void
    {
        // Act
        $groups = $this->detect([$this->makeCast(), $this->makeEffect(['visibility_set_by_admin_at' => '2026-12-25 12:00:00'])]);

        // Assert
        $this->assertCandidate($groups);
    }

    #[Test]
    public function detect_givenAdminChoseToShowBoth_returnsNoCandidateAndHidesNothing(): void
    {
        // Arrange
        $chosen = ['visibility_set_by_admin_at' => '2026-12-25 12:00:00'];

        // Act
        $groups = $this->detect([$this->makeCast($chosen), $this->makeEffect($chosen)]);

        // Assert
        $this->assertCount(1, $groups);
        $this->assertSame([], $groups->firstOrFail()->keptIdByHiddenId);
        $this->assertFalse($groups->firstOrFail()->isCandidate());
    }

    /**
     * @param array<int, array<int, int>> $npcIdsBySpellId
     * @param array<int, array<int, int>> $expected
     */
    #[Test]
    #[DataProvider('detectMissing_givenNpcSpells_returnsTheNpcsWithoutTheName_dataProvider')]
    public function detectMissing_givenNpcSpells_returnsTheNpcsWithoutTheName(array $npcIdsBySpellId, array $expected): void
    {
        // Act
        $missing = new DuplicateSpellDetector()->detectMissing(
            new Collection([self::EFFECT_ID => $this->makeEffect()]),
            new Collection([self::CAST_ID => $this->makeCast()]),
            self::NAMES_BY_SPELL_ID,
            $npcIdsBySpellId,
        );

        // Assert
        $this->assertSame($expected, $missing);
    }

    /**
     * @return array<string, array{array<int, array<int, int>>, array<int, array<int, int>>}>
     */
    public static function detectMissing_givenNpcSpells_returnsTheNpcsWithoutTheName_dataProvider(): array
    {
        return [
            'every NPC still shows the kept spell' => [
                [self::CAST_ID => [self::NPC_ID], self::EFFECT_ID => [self::NPC_ID]],
                [],
            ],
            'another NPC got the hidden spell' => [
                [self::CAST_ID => [self::NPC_ID], self::EFFECT_ID => [self::NPC_ID, self::OTHER_NPC_ID]],
                [self::EFFECT_ID => [self::OTHER_NPC_ID]],
            ],
            'the NPC lost the kept spell' => [
                [self::EFFECT_ID => [self::NPC_ID]],
                [self::EFFECT_ID => [self::NPC_ID]],
            ],
        ];
    }

    /**
     * @param Collection<int, DuplicateSpellGroup> $groups
     */
    private function assertCandidate(Collection $groups): void
    {
        $this->assertCount(1, $groups);
        $this->assertSame([], $groups->firstOrFail()->keptIdByHiddenId);
        $this->assertSame([self::CAST_ID, self::EFFECT_ID], $groups->firstOrFail()->undecidedSpells->keys()->all());
    }

    /**
     * @param  array<int, Spell>                    $spells
     * @param  array<int, array<int, int>>|null     $npcIdsBySpellId
     * @param  array<int, int>                      $mdtSpellIds
     * @return Collection<int, DuplicateSpellGroup>
     */
    private function detect(array $spells, ?array $npcIdsBySpellId = null, array $mdtSpellIds = []): Collection
    {
        return new DuplicateSpellDetector()->detect(
            new Collection($spells)->keyBy('id'),
            self::NAMES_BY_SPELL_ID,
            $npcIdsBySpellId ?? [self::CAST_ID => [self::NPC_ID], self::EFFECT_ID => [self::NPC_ID]],
            $mdtSpellIds,
        );
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function makeCast(array $attributes = []): Spell
    {
        return $this->makeSpell(array_merge([
            'id'                   => self::CAST_ID,
            'cast_time'            => 2000,
            'description_template' => 'Creates a brand on each player for $101d.',
        ], $attributes));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function makeEffect(array $attributes = []): Spell
    {
        return $this->makeSpell(array_merge([
            'id'                   => self::EFFECT_ID,
            'description_template' => sprintf('$@spelldesc%d', self::CAST_ID),
        ], $attributes));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function makeSpell(array $attributes): Spell
    {
        return new Spell()->forceFill(array_merge([
            'dispel_type'        => 'spelldispeltype.n_a',
            'schools_mask'       => 2,
            'cast_time'          => 0,
            'selectable'         => false,
            'description_format' => 'Creates a brand that inflicts %1$s Holy damage for %2$s.',
            'description_values' => [['kind' => 'damage', 'text' => '387,930'], ['kind' => 'duration', 'text' => '12 sec']],
        ], $attributes));
    }
}
