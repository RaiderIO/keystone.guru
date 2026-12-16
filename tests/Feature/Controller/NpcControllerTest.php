<?php

namespace Tests\Feature\Controller;

use App\Events\Models\Npc\NpcChangedEvent;
use App\Models\Dungeon;
use App\Models\Enemy;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingChangeLog;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcDungeon;
use App\Models\Npc\NpcEnemyForces;
use App\Models\Npc\NpcSpell;
use App\Models\User;
use App\Repositories\Interfaces\Npc\NpcSpellRepositoryInterface;
use Exception;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\Fixtures\Traits\CreatesSameNameNpcSpells;
use Tests\Fixtures\Traits\CreatesSpell;
use Tests\TestCases\PublicTestCase;

#[Group('Controller')]
#[Group('Npc')]
final class NpcControllerTest extends PublicTestCase
{
    use CreatesSameNameNpcSpells;
    use CreatesSpell;
    use ProvidesDungeon;

    private const int ADMIN_USER_ID = 1;

    #[Test]
    public function store_givenFailureDuringNpcIdRemap_leavesEnemiesAndNpcEnemyForcesConsistent(): void
    {
        // Arrange - a synthetic NPC with an Enemy and NpcEnemyForces row pointing at it, mirroring
        // the state NpcController::store() remaps from $oldId to the NPC's (possibly changed) id.
        $dungeon = $this->getDungeonWithCurrentMappingVersionWithEnemies();

        /** @var Enemy $templateEnemy */
        $templateEnemy  = self::currentMappingVersion($dungeon)->enemies()->firstOrFail();
        $templateNpc    = Npc::query()->firstOrFail();
        $mappingVersion = $templateEnemy->mapping_version_id;

        $oldNpcId = 999999101;
        $newNpcId = 999999102;

        $npc = Npc::query()->create([
            'id'                => $oldNpcId,
            'game_version_id'   => $templateNpc->game_version_id,
            'classification_id' => $templateNpc->classification_id,
            'npc_type_id'       => $templateNpc->npc_type_id,
            'npc_class_id'      => $templateNpc->npc_class_id,
            'name'              => 'Test Npc - store() atomicity',
            'aggressiveness'    => $templateNpc->aggressiveness,
            'dangerous'         => false,
            'truesight'         => false,
            'runs_away_in_fear' => false,
        ]);

        NpcDungeon::insert([
            'npc_id'     => $oldNpcId,
            'dungeon_id' => $dungeon->id,
        ]);

        $enemyId = Enemy::query()->create([
            'mapping_version_id' => $mappingVersion,
            'floor_id'           => $templateEnemy->floor_id,
            'npc_id'             => $oldNpcId,
            'faction'            => $templateEnemy->faction,
            'required'           => false,
            'skippable'          => false,
            'hyper_respawn'      => false,
            'lat'                => $templateEnemy->lat,
            'lng'                => $templateEnemy->lng,
        ])->id;

        NpcEnemyForces::query()->create([
            'mapping_version_id' => $mappingVersion,
            'npc_id'             => $oldNpcId,
            'enemy_forces'       => 10,
        ]);

        // Simulate a failure between the Enemy remap (:132) and the NpcEnemyForces remap (:133) -
        // exactly the window the issue calls out as the worst case.
        DB::listen(static function (QueryExecuted $query): void {
            if (str_contains($query->sql, 'update `enemies`')) {
                throw new Exception('Simulated failure mid-remap');
            }
        });

        try {
            try {
                $this->be(User::findOrFail(self::ADMIN_USER_ID));
                $this->withoutExceptionHandling();
                $this->expectExceptionMessage('Simulated failure mid-remap');

                // Act
                $this->patch(route('admin.npc.update', ['npc' => $oldNpcId]), [
                    'id'                        => $newNpcId,
                    'name'                      => 'Test Npc - store() atomicity (renamed)',
                    'game_version_id'           => $templateNpc->game_version_id,
                    'classification_id'         => $templateNpc->classification_id,
                    'npc_type_id'               => $templateNpc->npc_type_id,
                    'npc_class_id'              => $templateNpc->npc_class_id,
                    'aggressiveness'            => $templateNpc->aggressiveness->value,
                    'level'                     => $templateNpc->level,
                    'dungeon_ids'               => [$dungeon->id],
                    'bolstering_whitelist_npcs' => [],
                    'spells'                    => [],
                    'submit'                    => 'Submit',
                ]);
            } finally {
                // Assert - the whole remap must have rolled back: enemies and npc_enemy_forces still
                // agree with each other (and with the NPC row), instead of pointing at different ids.
                $this->assertTrue(Npc::query()->whereKey($oldNpcId)->exists(), 'NPC must still exist under its old id after rollback.');
                $this->assertFalse(Npc::query()->whereKey($newNpcId)->exists(), 'NPC must not have been remapped to the new id after rollback.');

                $this->assertSame($oldNpcId, Enemy::query()->whereKey($enemyId)->value('npc_id'), 'Enemy must still point at the old NPC id after rollback.');
                $this->assertSame(
                    $oldNpcId,
                    NpcEnemyForces::query()->where('mapping_version_id', $mappingVersion)->whereIn('npc_id', [$oldNpcId, $newNpcId])->value('npc_id'),
                    'NpcEnemyForces must still point at the old NPC id after rollback, matching the Enemy row.',
                );
            }
        } finally {
            NpcEnemyForces::query()->where('npc_id', $oldNpcId)->orWhere('npc_id', $newNpcId)->delete();
            Enemy::query()->whereKey($enemyId)->delete();
            NpcDungeon::query()->where('npc_id', $oldNpcId)->orWhere('npc_id', $newNpcId)->delete();
            Npc::query()->where('id', $oldNpcId)->orWhere('id', $newNpcId)->delete();
        }
    }

    #[Test]
    public function store_givenNpcMovedToDifferentDungeon_broadcastsExactlyOneChangedEventPerCurrentDungeonAndOneRemovalEventPerFormerDungeon(): void
    {
        // Arrange - an npc assigned only to $dungeonA, then edited to move it to $dungeonB.
        // Regression coverage for #4376: the live-broadcast path used to fire NpcChangedEvent
        // twice for $dungeonA (once for the fresh npc, once for a stale $npcBefore whose
        // ->dungeons relation had already been reloaded post-commit to the *new* set), and never
        // told $dungeonA's editors the npc was actually removed.
        $dungeonA = $this->getDungeonWithCurrentMappingVersionWithEnemies();
        /** @var Dungeon $dungeonB */
        $dungeonB = Dungeon::query()->where('id', '!=', $dungeonA->id)->firstOrFail();

        $templateNpc = Npc::query()->firstOrFail();
        $npcId       = 999999201;

        $npc = Npc::query()->create([
            'id'                => $npcId,
            'game_version_id'   => $templateNpc->game_version_id,
            'classification_id' => $templateNpc->classification_id,
            'npc_type_id'       => $templateNpc->npc_type_id,
            'npc_class_id'      => $templateNpc->npc_class_id,
            'name'              => 'Test Npc - dungeon move broadcast',
            'aggressiveness'    => $templateNpc->aggressiveness,
            'dangerous'         => false,
            'truesight'         => false,
            'runs_away_in_fear' => false,
        ]);

        NpcDungeon::insert([
            'npc_id'     => $npcId,
            'dungeon_id' => $dungeonA->id,
        ]);

        Event::fake([NpcChangedEvent::class]);

        try {
            $this->be(User::findOrFail(self::ADMIN_USER_ID));

            // Act - move the npc from $dungeonA to $dungeonB
            $this->patch(route('admin.npc.update', ['npc' => $npcId]), [
                'id'                        => $npcId,
                'name'                      => $npc->name,
                'game_version_id'           => $npc->game_version_id,
                'classification_id'         => $npc->classification_id,
                'npc_type_id'               => $npc->npc_type_id,
                'npc_class_id'              => $npc->npc_class_id,
                'aggressiveness'            => $npc->aggressiveness->value,
                'level'                     => $npc->level,
                'dungeon_ids'               => [$dungeonB->id],
                'bolstering_whitelist_npcs' => [],
                'spells'                    => [],
                'submit'                    => 'Submit',
            ])->assertOk();

            // Assert - exactly one event for the dungeon the npc now belongs to (not removed),
            // and exactly one for the dungeon it was removed from (removed), no duplicates.
            Event::assertDispatchedTimes(NpcChangedEvent::class, 2);

            Event::assertDispatched(NpcChangedEvent::class, function (NpcChangedEvent $event) use ($dungeonB) {
                $payload = $event->broadcastWith();

                return $payload['context_route_key'] === $dungeonB->getRouteKey()
                    && $payload['removed_from_dungeon'] === false;
            });

            Event::assertDispatched(NpcChangedEvent::class, function (NpcChangedEvent $event) use ($dungeonA) {
                $payload = $event->broadcastWith();

                return $payload['context_route_key'] === $dungeonA->getRouteKey()
                    && $payload['removed_from_dungeon'] === true;
            });
        } finally {
            NpcEnemyForces::query()->where('npc_id', $npcId)->delete();
            NpcDungeon::query()->where('npc_id', $npcId)->delete();
            Npc::query()->whereKey($npcId)->delete();
        }
    }

    #[Test]
    public function store_givenNpcRenamedToNewId_broadcastsTheOldIdSoConnectedClientsCanReconcile(): void
    {
        // Arrange - regression coverage for #4376 (cold review follow-up): renaming an npc's id
        // remaps `enemies.npc_id`/`npc_enemy_forces.npc_id` in the DB, but a connected client's
        // in-memory enemies/npc list still hold the old id until told otherwise.
        $dungeon = $this->getDungeonWithCurrentMappingVersionWithEnemies();

        $templateNpc = Npc::query()->firstOrFail();
        $oldNpcId    = 999999301;
        $newNpcId    = 999999302;

        $npc = Npc::query()->create([
            'id'                => $oldNpcId,
            'game_version_id'   => $templateNpc->game_version_id,
            'classification_id' => $templateNpc->classification_id,
            'npc_type_id'       => $templateNpc->npc_type_id,
            'npc_class_id'      => $templateNpc->npc_class_id,
            'name'              => 'Test Npc - id rename broadcast',
            'aggressiveness'    => $templateNpc->aggressiveness,
            'dangerous'         => false,
            'truesight'         => false,
            'runs_away_in_fear' => false,
        ]);

        NpcDungeon::insert([
            'npc_id'     => $oldNpcId,
            'dungeon_id' => $dungeon->id,
        ]);

        Event::fake([NpcChangedEvent::class]);

        try {
            $this->be(User::findOrFail(self::ADMIN_USER_ID));

            // Act - rename the npc to $newNpcId, keeping the same dungeon assignment
            $this->patch(route('admin.npc.update', ['npc' => $oldNpcId]), [
                'id'                        => $newNpcId,
                'name'                      => $npc->name,
                'game_version_id'           => $npc->game_version_id,
                'classification_id'         => $npc->classification_id,
                'npc_type_id'               => $npc->npc_type_id,
                'npc_class_id'              => $npc->npc_class_id,
                'aggressiveness'            => $npc->aggressiveness->value,
                'level'                     => $npc->level,
                'dungeon_ids'               => [$dungeon->id],
                'bolstering_whitelist_npcs' => [],
                'spells'                    => [],
                'submit'                    => 'Submit',
            ])->assertOk();

            // Assert
            Event::assertDispatched(NpcChangedEvent::class, function (NpcChangedEvent $event) use ($dungeon, $newNpcId, $oldNpcId) {
                $payload = $event->broadcastWith();

                return $payload['context_route_key'] === $dungeon->getRouteKey()
                    && $payload['model']['id'] === $newNpcId
                    && $payload['old_npc_id'] === $oldNpcId;
            });
        } finally {
            NpcEnemyForces::query()->where('npc_id', $oldNpcId)->orWhere('npc_id', $newNpcId)->delete();
            NpcDungeon::query()->where('npc_id', $oldNpcId)->orWhere('npc_id', $newNpcId)->delete();
            Npc::query()->where('id', $oldNpcId)->orWhere('id', $newNpcId)->delete();
        }
    }

    #[Test]
    public function store_givenGameVersionId_persistsItSoTheNpcLinksToThatWowheadDatabase(): void
    {
        // Arrange
        $dungeon = $this->getDungeonWithCurrentMappingVersionWithEnemies();

        $templateNpc = Npc::query()->firstOrFail();
        $npcId       = 999999401;

        $npc = Npc::query()->create([
            'id'                => $npcId,
            'game_version_id'   => GameVersion::ALL[GameVersion::GAME_VERSION_RETAIL],
            'classification_id' => $templateNpc->classification_id,
            'npc_type_id'       => $templateNpc->npc_type_id,
            'npc_class_id'      => $templateNpc->npc_class_id,
            'name'              => 'Test Npc - game version',
            'aggressiveness'    => $templateNpc->aggressiveness,
            'dangerous'         => false,
            'truesight'         => false,
            'runs_away_in_fear' => false,
        ]);

        try {
            $this->be(User::findOrFail(self::ADMIN_USER_ID));

            // Act
            $this->patch(route('admin.npc.update', ['npc' => $npcId]), [
                'id'                        => $npcId,
                'name'                      => $npc->name,
                'game_version_id'           => GameVersion::ALL[GameVersion::GAME_VERSION_MOP],
                'classification_id'         => $npc->classification_id,
                'npc_type_id'               => $npc->npc_type_id,
                'npc_class_id'              => $npc->npc_class_id,
                'aggressiveness'            => $npc->aggressiveness->value,
                'level'                     => $npc->level,
                'dungeon_ids'               => [$dungeon->id],
                'bolstering_whitelist_npcs' => [],
                'spells'                    => [],
                'submit'                    => 'Submit',
            ])->assertOk();

            // Assert
            $updatedNpc = Npc::query()->findOrFail($npcId);

            $this->assertSame(GameVersion::ALL[GameVersion::GAME_VERSION_MOP], $updatedNpc->game_version_id);
            $this->assertStringStartsWith('https://www.wowhead.com/mop-classic/npc=', $updatedNpc->wowhead_url);
        } finally {
            NpcEnemyForces::query()->where('npc_id', $npcId)->delete();
            NpcDungeon::query()->where('npc_id', $npcId)->delete();
            Npc::query()->where('id', $npcId)->delete();
        }
    }

    #[Test]
    public function store_givenNoDungeonIds_failsValidationAndDoesNotCreateTheNpc(): void
    {
        // Arrange - regression coverage for #4601: an NPC saved through the admin form with no
        // dungeon selected has nothing to derive its game version from (Npc::getGameVersionId()).
        $templateNpc = Npc::query()->firstOrFail();
        $npcId       = 999999501;

        try {
            $this->be(User::findOrFail(self::ADMIN_USER_ID));

            // Act
            $this->post(route('admin.npc.savenew'), [
                'id'                        => $npcId,
                'name'                      => 'Test Npc - requires a dungeon',
                'game_version_id'           => $templateNpc->game_version_id,
                'classification_id'         => $templateNpc->classification_id,
                'npc_type_id'               => $templateNpc->npc_type_id,
                'npc_class_id'              => $templateNpc->npc_class_id,
                'aggressiveness'            => $templateNpc->aggressiveness->value,
                'dungeon_ids'               => [],
                'bolstering_whitelist_npcs' => [],
                'spells'                    => [],
                'submit'                    => 'Submit',
            ])->assertSessionHasErrors('dungeon_ids');

            // Assert
            $this->assertFalse(Npc::query()->whereKey($npcId)->exists(), 'NPC must not have been created without a dungeon.');
        } finally {
            NpcDungeon::query()->where('npc_id', $npcId)->delete();
            Npc::query()->whereKey($npcId)->delete();
        }
    }

    #[Test]
    public function store_givenNpcWithDungeonGivenAnAdditionalDungeon_assignsBothDungeons(): void
    {
        // Arrange - with two or more dungeons, serializing them for the mapping change log must not
        // lazy load each dungeon's floors for its appended floor_count.
        $dungeonA = $this->getDungeonWithCurrentMappingVersionWithEnemies();
        /** @var Dungeon $dungeonB */
        $dungeonB = Dungeon::query()->where('id', '!=', $dungeonA->id)->firstOrFail();

        $templateNpc = Npc::query()->firstOrFail();
        $npcId       = 999999601;

        $npc = Npc::query()->create([
            'id'                => $npcId,
            'game_version_id'   => $templateNpc->game_version_id,
            'classification_id' => $templateNpc->classification_id,
            'npc_type_id'       => $templateNpc->npc_type_id,
            'npc_class_id'      => $templateNpc->npc_class_id,
            'name'              => 'Test Npc - add a second dungeon',
            'aggressiveness'    => $templateNpc->aggressiveness,
            'dangerous'         => false,
            'truesight'         => false,
            'runs_away_in_fear' => false,
        ]);

        NpcDungeon::insert([
            'npc_id'     => $npcId,
            'dungeon_id' => $dungeonA->id,
        ]);

        Event::fake([NpcChangedEvent::class]);

        try {
            $this->be(User::findOrFail(self::ADMIN_USER_ID));

            // Act
            $response = $this->patch(route('admin.npc.update', ['npc' => $npcId]), [
                'id'                        => $npcId,
                'name'                      => $npc->name,
                'game_version_id'           => $npc->game_version_id,
                'classification_id'         => $npc->classification_id,
                'npc_type_id'               => $npc->npc_type_id,
                'npc_class_id'              => $npc->npc_class_id,
                'aggressiveness'            => $npc->aggressiveness->value,
                'level'                     => $npc->level,
                'dungeon_ids'               => [$dungeonA->id, $dungeonB->id],
                'bolstering_whitelist_npcs' => [],
                'spells'                    => [],
                'submit'                    => 'Submit',
            ]);

            // Assert
            $response->assertOk();
            $this->assertEqualsCanonicalizing(
                [$dungeonA->id, $dungeonB->id],
                NpcDungeon::query()->where('npc_id', $npcId)->pluck('dungeon_id')->all(),
            );

            /** @var MappingChangeLog $changeLog */
            $changeLog = MappingChangeLog::query()->where('model_class', Npc::class)->where('model_id', $npcId)->latest('id')->firstOrFail();
            /** @var array{dungeons: list<array{id: int, floor_count: int}>} $afterModel */
            $afterModel    = json_decode((string)$changeLog->after_model, true);
            $afterDungeons = collect($afterModel['dungeons'])->keyBy('id')->all();
            $this->assertSame($dungeonA->floors()->count(), $afterDungeons[$dungeonA->id]['floor_count']);
            $this->assertSame($dungeonB->floors()->count(), $afterDungeons[$dungeonB->id]['floor_count']);
        } finally {
            MappingChangeLog::query()->where('model_class', Npc::class)->where('model_id', $npcId)->delete();
            NpcEnemyForces::query()->where('npc_id', $npcId)->delete();
            NpcDungeon::query()->where('npc_id', $npcId)->delete();
            Npc::query()->whereKey($npcId)->delete();
        }
    }

    #[Test]
    public function create_givenSpellWithMarkupInName_returnsNameEscapedInsideTheOptionMarkup(): void
    {
        // Arrange
        $spellName = sprintf('<b>%s</b>', substr(uniqid(), -8));
        $spell     = $this->createSpell(['name' => $spellName, 'icon_name' => 'a&b']);
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        // Act
        $response = $this->get(route('admin.npc.new'));

        // Assert
        $response->assertOk();
        $html = $response->content();
        $this->assertStringContainsString(sprintf("width='24px'/> %s (%d)", e(e($spellName)), $spell->id), $html);
        $this->assertStringNotContainsString(sprintf("width='24px'/> %s (%d)", e($spellName), $spell->id), $html);
        $this->assertStringContainsString(sprintf("<img src='%s'", e(e($spell->icon_url))), $html);
        $this->assertStringContainsString(sprintf('>%s (%d)</option>', e($spellName), $spell->id), $html);
    }

    #[Test]
    public function update_givenSpellsKeptAndRemoved_keepsThePerNpcVisibilityOfTheKeptSpells(): void
    {
        // Arrange
        $this->createSameNameSpells();

        try {
            $npc = $this->createNpcWithSpells([self::SPARSE_SPELL_ID, self::RICH_SPELL_ID]);
            NpcSpell::query()
                ->where('npc_id', $npc->id)
                ->where('spell_id', self::RICH_SPELL_ID)
                ->update(['hidden_for_npc' => true, 'hidden_manually_set_at' => now()]);
            $this->be(User::findOrFail(self::ADMIN_USER_ID));

            // Act
            $this->patch(route('admin.npc.update', ['npc' => $npc->id]), [
                'id'                        => $npc->id,
                'name'                      => $npc->name,
                'game_version_id'           => $npc->game_version_id,
                'classification_id'         => $npc->classification_id,
                'npc_type_id'               => $npc->npc_type_id,
                'npc_class_id'              => $npc->npc_class_id,
                'aggressiveness'            => $npc->aggressiveness->value,
                'level'                     => $npc->level,
                'dungeon_ids'               => [Dungeon::query()->firstOrFail()->id],
                'bolstering_whitelist_npcs' => [],
                'spells'                    => [self::RICH_SPELL_ID, self::MIDDLE_SPELL_ID],
                'submit'                    => 'Submit',
            ])->assertOk();

            // Assert
            $richNpcSpell = $this->findNpcSpell($npc, self::RICH_SPELL_ID);
            $this->assertTrue($richNpcSpell->hidden_for_npc);
            $this->assertNotNull($richNpcSpell->hidden_manually_set_at);
            $this->assertFalse($this->findNpcSpell($npc, self::MIDDLE_SPELL_ID)->hidden_for_npc);
            $this->assertFalse(NpcSpell::query()->where('npc_id', $npc->id)->where('spell_id', self::SPARSE_SPELL_ID)->exists());
        } finally {
            NpcEnemyForces::query()->where('npc_id', $npc->id ?? 0)->delete();
            NpcDungeon::query()->where('npc_id', $npc->id ?? 0)->delete();
            MappingChangeLog::query()->where('model_id', $npc->id ?? 0)->where('model_class', Npc::class)->delete();
            $this->deleteSameNameSpells();
        }
    }

    #[Test]
    public function update_givenNpcIdChanged_keepsThePerNpcVisibilityOfItsSpells(): void
    {
        // Arrange
        $this->createSameNameSpells();
        $npc      = $this->createNpcWithSpells([self::SPARSE_SPELL_ID, self::RICH_SPELL_ID]);
        $oldNpcId = $npc->id;
        $newNpcId = $oldNpcId + 1;
        NpcSpell::query()
            ->where('npc_id', $oldNpcId)
            ->where('spell_id', self::SPARSE_SPELL_ID)
            ->update(['hidden_for_npc' => true, 'hidden_manually_set_at' => now()]);
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        try {
            // Act
            $this->patch(route('admin.npc.update', ['npc' => $oldNpcId]), [
                'id'                        => $newNpcId,
                'name'                      => $npc->name,
                'game_version_id'           => $npc->game_version_id,
                'classification_id'         => $npc->classification_id,
                'npc_type_id'               => $npc->npc_type_id,
                'npc_class_id'              => $npc->npc_class_id,
                'aggressiveness'            => $npc->aggressiveness->value,
                'level'                     => $npc->level,
                'dungeon_ids'               => [Dungeon::query()->firstOrFail()->id],
                'bolstering_whitelist_npcs' => [],
                'spells'                    => [self::SPARSE_SPELL_ID, self::RICH_SPELL_ID],
                'submit'                    => 'Submit',
            ])->assertOk();

            // Assert
            $sparseNpcSpell = NpcSpell::query()->where('npc_id', $newNpcId)->where('spell_id', self::SPARSE_SPELL_ID)->firstOrFail();
            $this->assertTrue($sparseNpcSpell->hidden_for_npc);
            $this->assertNotNull($sparseNpcSpell->hidden_manually_set_at);
            $this->assertFalse(NpcSpell::query()->where('npc_id', $oldNpcId)->exists());
        } finally {
            NpcEnemyForces::query()->whereIn('npc_id', [$oldNpcId, $newNpcId])->delete();
            NpcDungeon::query()->whereIn('npc_id', [$oldNpcId, $newNpcId])->delete();
            MappingChangeLog::query()->whereIn('model_id', [$oldNpcId, $newNpcId])->where('model_class', Npc::class)->delete();
            Npc::query()->whereKey([$oldNpcId, $newNpcId])->delete();
            $this->deleteSameNameSpells();
        }
    }

    #[Test]
    public function updateNpcId_givenNewIdAlreadyHasTheSpell_keepsTheNewIdsRowAndMovesTheRest(): void
    {
        // Arrange
        $this->createSameNameSpells();

        try {
            $oldNpc = $this->createNpcWithSpells([self::SPARSE_SPELL_ID, self::RICH_SPELL_ID]);
            $newNpc = $this->createNpcWithSpells([self::SPARSE_SPELL_ID]);
            NpcSpell::query()->where('npc_id', $newNpc->id)->update(['hidden_for_npc' => true]);

            // Act
            $moved = $this->app->make(NpcSpellRepositoryInterface::class)->updateNpcId($oldNpc->id, $newNpc->id);

            // Assert
            $this->assertSame(1, $moved);
            $this->assertSame(2, NpcSpell::query()->where('npc_id', $newNpc->id)->count());
            $this->assertTrue($this->findNpcSpell($newNpc, self::SPARSE_SPELL_ID)->hidden_for_npc);
            $this->assertFalse(NpcSpell::query()->where('npc_id', $oldNpc->id)->exists());
        } finally {
            $this->deleteSameNameSpells();
        }
    }
}
