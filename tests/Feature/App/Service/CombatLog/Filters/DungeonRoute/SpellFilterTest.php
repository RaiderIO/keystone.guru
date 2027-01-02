<?php

namespace Tests\Feature\App\Service\CombatLog\Filters\DungeonRoute;

use App\Repositories\Database\SpellRepository;
use App\Service\CombatLog\Filters\DungeonRoute\SpellFilter;
use App\Service\CombatLog\ResultEvents\BaseResultEvent;
use App\Service\CombatLog\ResultEvents\SpellCast;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesSpell;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatLogEntry;
use Wotuu\WowCombatLog\CombatLogVersion;

#[Group('CombatLog')]
#[Group('SpellFilter')]
#[Group(Tier::FULL)]
final class SpellFilterTest extends PublicTestCase
{
    use CreatesSpell;

    private const string SPELL_CAST_SUCCESS = '6/27 22:56:43.951  SPELL_CAST_SUCCESS,Player-4184-00B00D6B,"Aesyrick-TheseGoToEleven",0x512,0x0,0000000000000000,nil,0x80000000,0x80000000,%d,"Avenging Wrath",0x2,Player-4184-00B00D6B,0000000000000000,4979499,4979499,61673,18352,55301,0,0,2500000,2500000,0,-3308.25,-3765.12,1666,2.5952,597';

    private const string SPELL_DAMAGE = '6/27 22:56:36.030  SPELL_DAMAGE,Player-4184-00867C26,"Vitaminp-TheseGoToEleven",0x512,0x2,Creature-0-2085-2286-22776-165138-00067DD1FA,"Blight Bag",0xa48,0x0,%d,"Avenger\'s Shield",0x2,Creature-0-2085-2286-22776-165138-00067DD1FA,0000000000000000,11782417,11899943,0,0,42857,0,1,0,0,0,-3354.04,-3783.52,1666,2.9430,80,117526,58763,-1,2,0,0,0,1,nil,nil';

    #[Test]
    public function parse_givenCastSuccessOfASelectableSpell_returnsTrueAndRecordsASpellCast(): void
    {
        // Arrange
        $spell        = $this->createSpell(['selectable' => true]);
        $resultEvents = collect();
        $spellFilter  = new SpellFilter($resultEvents, new SpellRepository());

        // Act
        $result = $spellFilter->parse($this->parseLine(sprintf(self::SPELL_CAST_SUCCESS, $spell->id)), 1);

        // Assert
        $this->assertTrue($result);
        $this->assertCount(1, $resultEvents);
        $this->assertInstanceOf(SpellCast::class, $resultEvents->first());
        $this->assertSame($spell->id, $resultEvents->first()->getSpellId());
    }

    #[Test]
    public function parse_givenCastSuccessOfANonSelectableSpell_returnsFalseAndRecordsNothing(): void
    {
        // Arrange
        $spell = $this->createSpell(['selectable' => false]);
        /** @var Collection<int, BaseResultEvent> $resultEvents */
        $resultEvents = collect();
        $spellFilter  = new SpellFilter($resultEvents, new SpellRepository());

        // Act
        $result = $spellFilter->parse($this->parseLine(sprintf(self::SPELL_CAST_SUCCESS, $spell->id)), 1);

        // Assert
        $this->assertFalse($result);
        $this->assertCount(0, $resultEvents);
    }

    #[Test]
    public function parse_givenDamageOfASelectableSpell_returnsFalseAndRecordsNothing(): void
    {
        // Arrange
        $spell = $this->createSpell(['selectable' => true]);
        /** @var Collection<int, BaseResultEvent> $resultEvents */
        $resultEvents = collect();
        $spellFilter  = new SpellFilter($resultEvents, new SpellRepository());

        // Act
        $result = $spellFilter->parse($this->parseLine(sprintf(self::SPELL_DAMAGE, $spell->id)), 1);

        // Assert
        $this->assertFalse($result);
        $this->assertCount(0, $resultEvents);
    }

    private function parseLine(string $line): BaseEvent
    {
        $event = new CombatLogEntry($line)->parseEvent([], CombatLogVersion::RETAIL_10_1_0);
        $this->assertNotNull($event);

        return $event;
    }
}
