<?php

namespace Tests\Unit\App\Service\MDT;

use App\Service\MDT\MDTNpcSpellService;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('MDT')]
#[Group('DuplicateSpells')]
final class MDTNpcSpellServiceTest extends PublicTestCase
{
    /** Acid Expulsion, in Mists of Tirna Scithe: a dungeon MDT has and App\Logic\MDT\Conversion does not map */
    private const int UNMAPPED_DUNGEON_SPELL_ID = 322654;

    /** An NPC id in the same file, which must not be taken for a spell */
    private const int UNMAPPED_DUNGEON_NPC_ID = 164517;

    #[Test]
    public function getListedSpellIds_givenMdtsDungeonFiles_returnsTheSpellsAndNothingElse(): void
    {
        // Act
        $spellIds = new MDTNpcSpellService()->getListedSpellIds();

        // Assert
        $this->assertArrayHasKey(self::UNMAPPED_DUNGEON_SPELL_ID, $spellIds);
        $this->assertArrayNotHasKey(self::UNMAPPED_DUNGEON_NPC_ID, $spellIds);
        $this->assertArrayNotHasKey(1, $spellIds);
    }
}
