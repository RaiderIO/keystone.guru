<?php

namespace Tests\Feature\Controller;

use App\Events\Models\Npc\NpcChangedEvent;
use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingChangeLog;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcAggressiveness;
use App\Models\Npc\NpcClass;
use App\Models\Npc\NpcClassification;
use App\Models\Npc\NpcType;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('Npc')]
#[Group(Tier::FULL)]
final class NpcControllerSaveNewTest extends PublicTestCase
{
    use CreatesDungeon;

    #[Test]
    public function savenew_givenNpcInADungeon_returnsRedirectToEditAndStoresItWithItsDungeonChangeLogAndBroadcast(): void
    {
        // Arrange
        Event::fake([NpcChangedEvent::class]);
        $dungeon                = $this->createDungeon();
        $npcId                  = max(900_000_000, (int)Npc::query()->max('id') + 1);
        $lastMappingChangeLogId = (int)MappingChangeLog::query()->max('id');

        try {
            // Act
            $response = $this->actingAs(User::findOrFail(1))->post(route('admin.npc.savenew'), [
                'id'                        => $npcId,
                'name'                      => 'Test Npc - savenew',
                'game_version_id'           => GameVersion::getDefaultGameVersion()->id,
                'classification_id'         => NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_NORMAL],
                'npc_type_id'               => NpcType::HUMANOID,
                'npc_class_id'              => NpcClass::ALL[NpcClass::NPC_CLASS_MELEE],
                'level'                     => 61,
                'aggressiveness'            => NpcAggressiveness::Aggressive->value,
                'dungeon_ids'               => [$dungeon->id],
                'bolstering_whitelist_npcs' => [],
                'spells'                    => [],
                'submit'                    => 'Submit',
            ]);

            // Assert
            /** @var Npc|null $npc */
            $npc = Npc::query()->find($npcId);
            $this->assertNotNull($npc);
            $this->assertSame('Test Npc - savenew', $npc->name);
            $this->assertSame(61, $npc->level);
            $this->assertSame(NpcAggressiveness::Aggressive, $npc->aggressiveness);
            $this->assertSame([$dungeon->id], $npc->dungeons()->pluck('dungeons.id')->all());
            $response->assertRedirect(route('admin.npc.edit', ['npc' => $npcId]));

            $this->assertTrue(MappingChangeLog::query()
                ->where('id', '>', $lastMappingChangeLogId)
                ->where('model_class', Npc::class)
                ->where('model_id', $npcId)
                ->exists());

            Event::assertDispatched(NpcChangedEvent::class, static function (NpcChangedEvent $event) use ($dungeon): bool {
                $payload = $event->broadcastWith();

                return $payload['context_class'] === Dungeon::class && $payload['context_route_key'] === $dungeon->getRouteKey();
            });
        } finally {
            Npc::query()->find($npcId)?->delete();
            MappingChangeLog::query()->where('id', '>', $lastMappingChangeLogId)->delete();
        }
    }
}
