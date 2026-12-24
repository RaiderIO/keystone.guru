<?php

namespace Tests\Unit\App\Events\Models\Npc;

use App\Events\Models\Npc\NpcChangedEvent;
use App\Models\Dungeon;
use App\Models\Npc\Npc;
use App\Models\Spell\Spell;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Events')]
#[Group('Echo')]
#[Group(Tier::FULL)]
final class NpcChangedEventTest extends PublicTestCase
{
    #[Test]
    public function broadcastWith_givenAnNpcWithSpells_returnsTheirIdsInsteadOfTheSpells(): void
    {
        // Arrange
        $spells = Spell::query()->limit(2)->get();
        $npc    = Npc::query()->firstOrFail();
        $npc->setRelation('spells', new Collection($spells->all()));
        $event = new NpcChangedEvent(Dungeon::query()->firstOrFail(), User::factory()->make(), $npc);

        // Act
        $result = $event->broadcastWith();

        // Assert
        $this->assertCount(2, $spells);
        $this->assertSame($spells->pluck('id')->all(), $result['model']['spell_ids']);
        $this->assertArrayNotHasKey('spells', $result['model']);
        $this->assertSame($npc->name, $result['model']['name']);
    }
}
