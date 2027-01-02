<?php

namespace Tests\Feature\App\Repository;

use App\Models\CharacterClassSpecialization;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellSpecialization;
use App\Repositories\Database\SpellRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesSpell;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('SpellRepository')]
#[Group(Tier::FULL)]
final class SpellRepositoryMappingExportTest extends PublicTestCase
{
    use CreatesSpell;

    #[Test]
    public function getAllForMappingExport_givenSpellWithSpecializations_returnsEverySpellWithItsSpecializationsInOrder(): void
    {
        // Arrange
        $spell                                      = $this->createSpell();
        [$firstSpecialization, $lastSpecialization] = CharacterClassSpecialization::query()->orderBy('id')->limit(2)->pluck('id')->all();

        try {
            foreach ([$lastSpecialization, $firstSpecialization] as $characterClassSpecializationId) {
                SpellSpecialization::create(['spell_id' => $spell->id, 'character_class_specialization_id' => $characterClassSpecializationId]);
            }

            // Act
            $result = new SpellRepository()->getAllForMappingExport();

            // Assert
            $this->assertSame(Spell::query()->count(), $result->count());
            $created = $result->firstOrFail('id', $spell->id);
            $this->assertSame(['spellEffects', 'spellSpecializations'], array_keys($created->getRelations()));
            $this->assertSame(
                [$firstSpecialization, $lastSpecialization],
                $created->spellSpecializations->pluck('character_class_specialization_id')->all(),
            );
        } finally {
            SpellSpecialization::query()->where('spell_id', $spell->id)->delete();
        }
    }
}
