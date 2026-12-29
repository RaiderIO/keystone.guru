<?php

namespace Tests\Feature\App\Service\Compendium;

use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\Npc\Npc;
use App\Models\Spell\Spell;
use App\Service\Compendium\SpellCompendiumServiceInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\Fixtures\Traits\CreatesSpell;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Compendium')]
#[Group(Tier::FULL)]
final class SpellCompendiumServiceTest extends PublicTestCase
{
    use CreatesNpc;
    use CreatesSpell;

    #[Test]
    public function buildEventFeed_givenSomeOfTheNpcsLoaded_queriesOnlyTheOthers(): void
    {
        // Arrange
        $spell    = $this->createSpell();
        $loaded   = $this->createNpcInDatabase(['name' => 'Loaded Npc']);
        $missing  = $this->createNpcInDatabase(['name' => 'Missing Npc']);
        $eventIds = [];

        /** @var array<int, array<int, mixed>> $loadedNpcIds */
        $loadedNpcIds = [];
        DB::listen(static function (QueryExecuted $query) use (&$loadedNpcIds): void {
            if (str_starts_with($query->sql, 'select * from `npcs`')) {
                $loadedNpcIds[] = $query->bindings;
            }
        });

        try {
            foreach ([$loaded, $missing] as $npc) {
                $eventIds[] = CombatLogNpcEvent::query()->create([
                    'npc_id'      => $npc->id,
                    'event_type'  => CombatLogNpcEventType::SpellAssigned->value,
                    'model_class' => Spell::class,
                    'model_id'    => $spell->id,
                ])->id;
            }

            // Act
            $events = app(SpellCompendiumServiceInterface::class)->buildEventFeed($spell, null, collect([$loaded]));

            // Assert
            $this->assertSame([[$missing->id]], $loadedNpcIds);
            /** @var array<int, Npc|null> $npcsById */
            $npcsById = $events->map(static fn($event) => $event->getRelation('npc'))->keyBy('id')->all();
            $this->assertSame($loaded, $npcsById[$loaded->id] ?? null);
            $this->assertSame('Missing Npc', ($npcsById[$missing->id] ?? null)?->name);
        } finally {
            CombatLogNpcEvent::query()->whereIn('id', $eventIds)->delete();
        }
    }
}
