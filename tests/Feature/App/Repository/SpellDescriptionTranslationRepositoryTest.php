<?php

namespace Tests\Feature\App\Repository;

use App\Models\Spell\SpellDescriptionTranslation;
use App\Repositories\Database\Spell\SpellDescriptionTranslationRepository;
use App\Service\WagoTools\GameLocale;
use Database\Factories\Spell\SpellDescriptionTranslationFactory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesSpell;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('SpellDescriptionTranslationRepository')]
#[Group(Tier::FULL)]
final class SpellDescriptionTranslationRepositoryTest extends PublicTestCase
{
    use CreatesSpell;

    #[Test]
    public function getForLocale_givenDescriptionsInTwoLocales_returnsOnlyThatLocalesOrderedBySpell(): void
    {
        // Arrange
        $firstSpell = $this->createSpell();
        $lastSpell  = $this->createSpell();
        $spellIds   = [$firstSpell->id, $lastSpell->id];

        try {
            $last  = SpellDescriptionTranslationFactory::new()->createOne(['spell_id' => $lastSpell->id, 'locale' => GameLocale::German->value]);
            $first = SpellDescriptionTranslationFactory::new()->createOne(['spell_id' => $firstSpell->id, 'locale' => GameLocale::German->value]);
            SpellDescriptionTranslationFactory::new()->createOne(['spell_id' => $firstSpell->id, 'locale' => GameLocale::French->value]);

            // Act
            $result = new SpellDescriptionTranslationRepository()->getForLocale(GameLocale::German);

            // Assert
            $this->assertSame([$first->id, $last->id], $result->whereIn('spell_id', $spellIds)->pluck('id')->all());
        } finally {
            SpellDescriptionTranslation::query()->whereIn('spell_id', $spellIds)->delete();
        }
    }
}
