<?php

namespace Tests\Feature\Controller\AdminTools;

use App\Models\Dungeon;
use App\Models\Mapping\MappingChangeLog;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcAggressiveness;
use App\Models\Npc\NpcClassification;
use App\Models\Npc\NpcDungeon;
use App\Models\Npc\NpcSpell;
use App\Models\Npc\NpcType;
use App\Models\Spell\SpellDungeon;
use App\Models\User;
use App\Service\Spell\DuplicateSpellServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\Fixtures\Traits\CreatesSpell;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('AdminTools')]
#[Group(Tier::FULL)]
final class AdminToolsNpcControllerTest extends PublicTestCase
{
    use CreatesDungeon;
    use CreatesNpc;
    use CreatesSpell;

    private const int ADMIN_USER_ID     = 1;
    private const int NON_ADMIN_USER_ID = 3;

    // Comfortably above any real Wowhead NPC id, to avoid colliding with seeded NPCs.
    private const int TEST_NPC_ID = 999999999;

    #[Test]
    public function npcimportsubmit_givenSameNpcImportedTwice_doesNotDuplicateNpcDungeonRow(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        $dungeon    = Dungeon::firstOrFail();
        $importData = json_encode([
            'data' => [
                [
                    'id'             => self::TEST_NPC_ID,
                    'location'       => [$dungeon->zone_id],
                    'type'           => 1,
                    'name'           => 'Test Npc Import Dedup',
                    'classification' => 0,
                    'boss'           => 0,
                    'react'          => [-1],
                ],
            ],
        ]);

        try {
            // Act: import the same NPC/dungeon combination twice, as would happen when
            // re-submitting a Wowhead import string for an NPC already in the database.
            $this->post(route('admin.tools.npc.import.submit'), ['import_string' => $importData]);
            $this->post(route('admin.tools.npc.import.submit'), ['import_string' => $importData]);

            // Assert
            $this->assertSame(1, NpcDungeon::query()
                ->where('npc_id', self::TEST_NPC_ID)
                ->where('dungeon_id', $dungeon->id)
                ->count());
        } finally {
            Npc::find(self::TEST_NPC_ID)?->delete();
            MappingChangeLog::query()->where('model_id', self::TEST_NPC_ID)->where('model_class', Npc::class)->delete();
        }
    }

    #[Test]
    public function npcimportsubmit_givenNewNpc_createsItWithTheMappedAttributes(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        $dungeon    = Dungeon::firstOrFail();
        $importData = json_encode([
            'data' => [
                [
                    'id'             => self::TEST_NPC_ID,
                    'location'       => [$dungeon->zone_id],
                    'type'           => 7,
                    'name'           => 'Test Npc Import Boss',
                    'classification' => 1,
                    'boss'           => 1,
                    'react'          => [0],
                ],
            ],
        ]);

        try {
            // Act
            $this->post(route('admin.tools.npc.import.submit'), ['import_string' => $importData]);

            // Assert
            /** @var Npc $npc */
            $npc = Npc::query()->findOrFail(self::TEST_NPC_ID);
            $this->assertSame(NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_BOSS], $npc->classification_id);
            $this->assertSame(NpcType::HUMANOID, $npc->npc_type_id);
            $this->assertSame(NpcAggressiveness::Neutral, $npc->aggressiveness);
            $this->assertTrue((bool)$npc->dangerous);
            $this->assertTrue(NpcDungeon::query()->where('npc_id', self::TEST_NPC_ID)->where('dungeon_id', $dungeon->id)->exists());
        } finally {
            Npc::find(self::TEST_NPC_ID)?->delete();
            MappingChangeLog::query()->where('model_id', self::TEST_NPC_ID)->where('model_class', Npc::class)->delete();
        }
    }

    #[Test]
    public function npcimportsubmit_givenMultipleNewNpcs_createsAllOfThemAndLogsInsertWithoutBeforeModel(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        $dungeon     = Dungeon::firstOrFail();
        $secondNpcId = self::TEST_NPC_ID - 1;
        $importData  = json_encode([
            'data' => [
                [
                    'id'             => self::TEST_NPC_ID,
                    'location'       => [$dungeon->zone_id],
                    'type'           => 1,
                    'name'           => 'Test Npc Import First',
                    'classification' => 1,
                    'boss'           => 0,
                    'react'          => [null, null],
                ],
                [
                    'id'             => $secondNpcId,
                    'location'       => [$dungeon->zone_id],
                    'type'           => 4,
                    'name'           => 'Test Npc Import Second',
                    'classification' => 1,
                    'boss'           => 0,
                    'react'          => [null, null],
                ],
            ],
        ]);

        try {
            // Act
            $response = $this->post(route('admin.tools.npc.import.submit'), ['import_string' => $importData]);

            // Assert
            $response->assertOk();
            $this->assertNotNull(Npc::find(self::TEST_NPC_ID));
            $this->assertNotNull(Npc::find($secondNpcId));
            /** @var MappingChangeLog $changeLog */
            $changeLog = MappingChangeLog::query()
                ->where('model_id', self::TEST_NPC_ID)
                ->where('model_class', Npc::class)
                ->firstOrFail();
            $this->assertNull($changeLog->before_model);
            $this->assertNotNull($changeLog->after_model);
        } finally {
            Npc::find(self::TEST_NPC_ID)?->delete();
            Npc::find($secondNpcId)?->delete();
            MappingChangeLog::query()->whereIn('model_id', [self::TEST_NPC_ID, $secondNpcId])->where('model_class', Npc::class)->delete();
        }
    }

    #[Test]
    public function npcimportsubmit_givenZoneWithoutDungeon_doesNotCreateTheNpc(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        $importData = json_encode([
            'data' => [
                [
                    'id'       => self::TEST_NPC_ID,
                    'location' => [(int)Dungeon::query()->max('zone_id') + 1],
                    'type'     => 7,
                    'name'     => 'Test Npc Import Unknown Zone',
                ],
            ],
        ]);

        try {
            // Act
            $this->post(route('admin.tools.npc.import.submit'), ['import_string' => $importData]);

            // Assert
            $this->assertNull(Npc::find(self::TEST_NPC_ID));
        } finally {
            Npc::find(self::TEST_NPC_ID)?->delete();
            MappingChangeLog::query()->where('model_id', self::TEST_NPC_ID)->where('model_class', Npc::class)->delete();
        }
    }

    #[Test]
    public function manageSpellVisibility_givenNpcSpellNotLinkedToTheDungeon_showsItAsANormalSpell(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        $dungeon       = $this->createDungeon();
        $npc           = $this->createNpcInDatabase();
        $linkedSpell   = $this->createSpell(['name' => 'Test Spell B Linked']);
        $unlinkedSpell = $this->createSpell(['name' => 'Test Spell A Unlinked']);

        try {
            NpcDungeon::create(['npc_id' => $npc->id, 'dungeon_id' => $dungeon->id]);
            NpcSpell::create(['npc_id' => $npc->id, 'spell_id' => $linkedSpell->id]);
            NpcSpell::create(['npc_id' => $npc->id, 'spell_id' => $unlinkedSpell->id]);
            SpellDungeon::create(['spell_id' => $linkedSpell->id, 'dungeon_id' => $dungeon->id]);

            // Act
            $response = $this->get(route('admin.tools.npc.managespellvisibility', ['dungeon' => $dungeon]));

            // Assert
            $response->assertOk();
            $response->assertDontSeeText(__('view_admin.tools.npc.managespellvisibility.spell_not_found'));
            $response->assertSeeInOrder([
                sprintf('name="spell-%d"', $unlinkedSpell->id),
                'Test Spell A Unlinked',
                sprintf('name="spell-%d"', $linkedSpell->id),
                'Test Spell B Linked',
            ], false);
        } finally {
            SpellDungeon::query()->where('spell_id', $linkedSpell->id)->delete();
            NpcSpell::query()->where('npc_id', $npc->id)->delete();
            NpcDungeon::query()->where('npc_id', $npc->id)->delete();
        }
    }

    #[Test]
    public function manageSpellVisibility_givenNpcSpellThatDoesNotExist_showsTheNotFoundRow(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        $dungeon        = $this->createDungeon();
        $npc            = $this->createNpcInDatabase();
        $existingSpell  = $this->createSpell(['name' => 'Test Spell Existing']);
        $missingSpellId = $existingSpell->id + 1;

        try {
            NpcDungeon::create(['npc_id' => $npc->id, 'dungeon_id' => $dungeon->id]);
            NpcSpell::create(['npc_id' => $npc->id, 'spell_id' => $existingSpell->id]);
            NpcSpell::create(['npc_id' => $npc->id, 'spell_id' => $missingSpellId]);

            // Act
            $response = $this->get(route('admin.tools.npc.managespellvisibility', ['dungeon' => $dungeon]));

            // Assert
            $response->assertOk();
            $response->assertSeeTextInOrder([
                __('view_admin.tools.npc.managespellvisibility.spell_not_found'),
                sprintf('(%d)', $missingSpellId),
            ]);
            $response->assertSee(sprintf('name="spell-%d"', $existingSpell->id), false);
            $response->assertDontSee(sprintf('name="spell-%d"', $missingSpellId), false);
        } finally {
            NpcSpell::query()->where('npc_id', $npc->id)->delete();
            NpcDungeon::query()->where('npc_id', $npc->id)->delete();
        }
    }

    #[Test]
    public function duplicateSpells_givenSameNameSpellsNothingDecides_showsBothAndRemindsTheAdmin(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        app(DuplicateSpellServiceInterface::class)->forgetCandidateCount();

        $npc    = $this->createNpcInDatabase();
        $spells = [
            $this->createSpell(['name' => 'Test Same Name', 'cast_time' => 2000, 'description_format' => 'Test damage 387,930.']),
            $this->createSpell(['name' => 'Test Same Name', 'description_format' => 'Test damage 99,250.']),
        ];

        try {
            foreach ($spells as $spell) {
                NpcSpell::create(['npc_id' => $npc->id, 'spell_id' => $spell->id]);
            }

            // Act
            $response = $this->get(route('admin.tools.npc.duplicatespells'));

            // Assert
            $response->assertOk();
            foreach ($spells as $spell) {
                $response->assertSee(sprintf('data-id="%d"', $spell->id), false);
                $response->assertSeeText((string)$spell->description);
            }
            $response->assertSeeText(__('view_admin.tools.npc.duplicatespells.suggestion', ['id' => $spells[0]->id]));
            $candidateCount = app(DuplicateSpellServiceInterface::class)->getCandidateCount();
            $this->assertGreaterThan(0, $candidateCount);
            $response->assertSeeInOrder([
                'id="navbarDropdown"',
                sprintf('<span class="badge text-bg-warning rounded-pill">%d</span>', $candidateCount),
                'dropdown-menu',
            ], false);
        } finally {
            NpcSpell::query()->where('npc_id', $npc->id)->delete();
            app(DuplicateSpellServiceInterface::class)->forgetCandidateCount();
        }
    }

    #[Test]
    public function duplicateSpells_givenSpellThatIsTheLastOfItsNameOnAnNpc_locksItsBoxWithTheReason(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        $npc       = $this->createNpcInDatabase();
        $otherNpc  = $this->createNpcInDatabase();
        $spell     = $this->createSpell(['name' => 'Test Same Name', 'cast_time' => 2000]);
        $lastSpell = $this->createSpell(['name' => 'Test Same Name']);

        try {
            foreach ([[$npc, $spell], [$npc, $lastSpell], [$otherNpc, $lastSpell]] as [$linkedNpc, $linkedSpell]) {
                NpcSpell::create(['npc_id' => $linkedNpc->id, 'spell_id' => $linkedSpell->id]);
            }

            // Act
            $response = $this->get(route('admin.tools.npc.duplicatespells'));

            // Assert
            $response->assertOk();
            $html = (string)$response->getContent();
            $this->assertMatchesRegularExpression(sprintf('/data-id="%d"\s+disabled>/', $lastSpell->id), $html);
            $this->assertMatchesRegularExpression(sprintf('/data-id="%d"\s*>/', $spell->id), $html);
            $response->assertSeeText(trans_choice('view_admin.tools.npc.duplicatespells.last_of_npc', 1, ['npcs' => __($otherNpc->name)]));
        } finally {
            NpcSpell::query()->whereIn('npc_id', [$npc->id, $otherNpc->id])->delete();
            app(DuplicateSpellServiceInterface::class)->forgetCandidateCount();
        }
    }

    #[Test]
    public function duplicateSpells_givenHiddenDuplicateWithoutAVisibleSpell_showsItAsMissing(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        $npc   = $this->createNpcInDatabase();
        $spell = $this->createSpell(['name' => 'Test Missing Spell', 'hidden_on_map' => true, 'duplicate_of_spell_id' => 116]);

        try {
            NpcSpell::create(['npc_id' => $npc->id, 'spell_id' => $spell->id]);

            // Act
            $response = $this->get(route('admin.tools.npc.duplicatespells'));

            // Assert
            $response->assertOk();
            $response->assertSeeInOrder(['missing_spell_show', sprintf('data-id="%d"', $spell->id), sprintf('(%d)', $npc->id)], false);
        } finally {
            NpcSpell::query()->where('npc_id', $npc->id)->delete();
            app(DuplicateSpellServiceInterface::class)->forgetCandidateCount();
        }
    }

    #[Test]
    public function manageSpellVisibilitySubmit_givenDungeon_redirectsToThatDungeonsPage(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $dungeon = Dungeon::firstOrFail();

        // Act
        $response = $this->post(route('admin.tools.npc.managespellvisibility.submit'), ['dungeon_id' => $dungeon->id]);

        // Assert
        $response->assertRedirect(route('admin.tools.npc.managespellvisibility', ['dungeon' => $dungeon]));
    }

    #[Test]
    public function manageSpellVisibilitySubmit_givenAllDungeons_redirectsToTheUnfilteredPage(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        // Act
        $response = $this->post(route('admin.tools.npc.managespellvisibility.submit'), ['dungeon_id' => -1]);

        // Assert
        $response->assertRedirect(route('admin.tools.npc.managespellvisibility'));
    }

    #[Test]
    public function manageSpellVisibilitySubmit_givenUnknownDungeon_returnsNotFound(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        // Act
        $response = $this->post(route('admin.tools.npc.managespellvisibility.submit'), [
            'dungeon_id' => (int)Dungeon::query()->max('id') + 1000,
        ]);

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function npcsShowMissingDisplayId_givenNpcWithoutDisplayId_listsIt(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $npc = $this->createNpcInDatabase(['display_id' => null]);

        // Act
        $response = $this->get(route('admin.tools.npcs.showmissingdisplayid'));

        // Assert
        $response->assertOk();
        $response->assertViewHas('npcs', static fn($npcs): bool => $npcs->contains('id', $npc->id));
    }

    #[Test]
    public function npcsSaveToSeeder_givenAuthenticatedAdmin_returnsJsonAttachment(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        // Act
        $response = $this->get(route('admin.tools.npcs.savetoseeder'));

        // Assert
        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/json');
        $this->assertStringContainsString('attachment', (string)$response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('filename="npcs.json"', (string)$response->headers->get('Content-Disposition'));

        $decoded = json_decode($response->content(), true);
        $this->assertIsArray($decoded);
        $this->assertNotEmpty($decoded);

        $firstNpc = $decoded[0];
        // Sanity: entity data is present (relations serialize snake_case via $snakeAttributes).
        $this->assertArrayHasKey('id', $firstNpc);
        $this->assertArrayHasKey('npc_dungeons', $firstNpc);

        // Combat-log-derived behavior must not leak into the download - only hand-curated entity data.
        foreach ($decoded as $npc) {
            $this->assertArrayNotHasKey('npc_spells', $npc);
            $this->assertArrayNotHasKey('npc_characteristics', $npc);
        }
    }

    #[Test]
    public function npcsSaveToSeeder_givenNonAdmin_isForbidden(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::NON_ADMIN_USER_ID));

        // Act
        $response = $this->get(route('admin.tools.npcs.savetoseeder'));

        // Assert
        $response->assertForbidden();
    }
}
