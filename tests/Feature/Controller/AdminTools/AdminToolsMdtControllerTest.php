<?php

namespace Tests\Feature\Controller\AdminTools;

use App\Logic\MDT\Exception\ImportWarning;
use App\Logic\MDT\Exception\MDTStringTruncatedException;
use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\GameVersion\GameVersion;
use App\Models\MDTImport;
use App\Models\Npc\NpcEnemyForces;
use App\Models\Npc\NpcId;
use App\Models\Npc\NpcType;
use App\Models\User;
use App\Service\MDT\MDTExportStringServiceInterface;
use App\Service\MDT\MDTImportStringServiceInterface;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\MDTPasteFixtures;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\TestCases\PublicTestCase;

#[Group('Controller')]
#[Group('AdminTools')]
final class AdminToolsMdtControllerTest extends PublicTestCase
{
    use CreatesDungeon;
    use CreatesNpc;

    private const int ADMIN_USER_ID = 1;

    #[Test]
    public function mdtImportList_givenFailedAndSuccessfulImports_listsOnlyTheFailedOnes(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $failed     = null;
        $successful = null;

        try {
            $failed     = MDTImport::create(['error' => 'Test failure', 'import_string' => 'failed-import-test']);
            $successful = MDTImport::create(['error' => null, 'import_string' => 'successful-import-test']);

            // Act
            $response = $this->get(route('admin.tools.mdt.string.list'));

            // Assert
            $response->assertOk();
            $response->assertViewHas('mdtImports', static fn($mdtImports): bool => $mdtImports->contains('id', $failed->id)
                && !$mdtImports->contains('id', $successful->id));
        } finally {
            $failed?->delete();
            $successful?->delete();
        }
    }

    #[Test]
    public function dungeonmappingversiontomdtmapping_givenAdmin_listsMappingVersionsGroupedByDungeonName(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        // Act
        $response = $this->get(route('admin.tools.mdt.dungeonmappingversiontomdtmapping'));

        // Assert
        $response->assertOk();
        $response->assertViewHas('mappingVersionsSelect', static fn($select): bool => $select->isNotEmpty()
            && $select->first()->isNotEmpty());
    }

    #[Test]
    public function dungeonmappingversiontomdtmappingsubmit_givenUnknownMappingVersion_returnsNotFound(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        // Act
        $response = $this->post(route('admin.tools.mdt.dungeonmappingversiontomdtmapping.submit'), ['mapping_version_id' => 0]);

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function mdtdungeonmappinghashsubmit_givenUnknownDungeon_returnsNotFound(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        // Act
        $response = $this->post(route('admin.tools.mdt.dungeonmappinghash.submit'), ['dungeon_id' => 0]);

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function mdtviewsubmit_givenTruncatedMdt2String_returnsTheSameResponseAsAnUndecodableString(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $undecodableResponse = $this->post(route('admin.tools.mdt.string.submit'), [
            'import_string' => MDTPasteFixtures::mdt2StringWithGarbagePayload(),
        ]);

        // Act
        $response = $this->post(route('admin.tools.mdt.string.submit'), [
            'import_string' => MDTPasteFixtures::truncatedMdt2String(1000),
        ]);

        // Assert
        $undecodableResponse->assertOk();
        $response->assertOk();
        $this->assertSame($undecodableResponse->getContent(), $response->getContent());
    }

    #[Test]
    public function mdtviewasstringsubmit_givenDecodeFindsAPasteDefect_returnsBadRequestWithTheGenericMessage(): void
    {
        // Arrange
        config(['app.debug' => false]);
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $dungeonRoute = DungeonRoute::factory()->create();

        $mdtExportStringService = $this->createStub(MDTExportStringServiceInterface::class);
        $mdtExportStringService->method('setDungeonRoute')->willReturnSelf();
        $mdtExportStringService->method('getEncodedString')->willReturn(MDTPasteFixtures::truncatedMdt2String(1000));
        $this->app->instance(MDTExportStringServiceInterface::class, $mdtExportStringService);

        $mdtImportStringService = $this->createStub(MDTImportStringServiceInterface::class);
        $mdtImportStringService->method('setEncodedString')->willReturnSelf();
        $mdtImportStringService->method('getDecoded')->willThrowException(new MDTStringTruncatedException());
        $this->app->instance(MDTImportStringServiceInterface::class, $mdtImportStringService);

        try {
            // Act
            $response = $this->postJson(route('admin.tools.mdt.dungeonroute.viewasstring.submit'), ['public_key' => $dungeonRoute->public_key]);

            // Assert
            $response->assertBadRequest();
            $response->assertJson(['message' => __('controller.admintools.error.invalid_mdt_string')]);
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function mdtviewasstringsubmit_givenUnknownPublicKey_returnsNotFound(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        // Act
        $response = $this->post(route('admin.tools.mdt.dungeonroute.viewasstring.submit'), ['public_key' => 'zzzzzzzz']);

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function mdtdiff_givenDungeonsMdtDoesNotHave_returnsThePageWithoutThem(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $this->assertTrue(Dungeon::all()->contains(static fn(Dungeon $dungeon): bool => !$dungeon->mdt_supported));

        // Act
        $response = $this->get(route('admin.tools.mdt.diff'));

        // Assert
        $response->assertOk();
        /** @var Collection<int, ImportWarning> $warnings */
        $warnings = $response->viewData('warnings');
        $this->assertNotEmpty($warnings);
        $this->assertEmpty($warnings->reject(static fn(ImportWarning $warning): bool => $warning->getData()['dungeon']->mdt_supported));
        // MDT reports -1 for an NPC without teeming forces
        $this->assertEmpty($warnings->filter(static fn(ImportWarning $warning): bool => $warning->getCategory() === 'mismatched_enemy_forces_teeming'
            && $warning->getData()['new'] === -1));
        // Neither side gives forces
        $this->assertEmpty($warnings->filter(static fn(ImportWarning $warning): bool => $warning->getCategory() === 'mismatched_enemy_forces'
            && (int)$warning->getData()['old'] === (int)$warning->getData()['new']));
    }

    #[Test]
    public function mdtdiff_givenAnExtraEnemy_warnsOnlyWhenItIsInTheCurrentMappingVersion(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $dungeon = Dungeon::where('key', DungeonKey::TEMPLE_OF_SETHRALISS->value)->firstOrFail();
        $retail  = GameVersion::where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
        $current = $dungeon->getCurrentMappingVersionForGameVersion($retail);
        $this->assertNotNull($current);
        $npcId = NpcId::GALVAZZT_RESTORED->value;
        $enemy = $current->enemies()->where('npc_id', $npcId)->firstOrFail()->replicate();

        try {
            // Act - an enemy of another mapping version, then the same enemy in the current one
            $enemy->mapping_version_id = -1;
            $enemy->save();
            $otherVersionWarnings = $this->getEnemyCountWarningNpcIds($dungeon);

            Enemy::query()->whereKey($enemy->id)->update(['mapping_version_id' => $current->id]);
            $currentVersionWarnings = $this->getEnemyCountWarningNpcIds($dungeon);

            // Assert
            $this->assertNotContains($npcId, $otherVersionWarnings);
            $this->assertContains($npcId, $currentVersionWarnings);
        } finally {
            Enemy::query()->whereKey($enemy->id)->delete();
        }
    }

    #[Test]
    public function applyChange_givenMismatchedEnemyForces_updatesTheCurrentRetailMappingVersion(): void
    {
        // Arrange
        $classic = GameVersion::where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $retail  = GameVersion::where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
        $user    = User::findOrFail(self::ADMIN_USER_ID);
        $user->setAttribute('game_version_id', $classic->id)->unsetRelation('gameVersion');
        $this->be($user);
        $dungeon        = $this->createDungeon();
        $retailVersion  = $dungeon->getCurrentMappingVersionForGameVersion($retail) ?? $this->createMappingVersionForGameVersion($dungeon, $retail);
        $classicVersion = $this->createMappingVersionForGameVersion($dungeon, $classic);
        $npc            = $this->createNpcInDatabase();

        try {
            // Act
            $response = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->postJson('/ajax/tools/mdt/diff/apply', [
                'category'   => 'mismatched_enemy_forces',
                'npc_id'     => $npc->id,
                'dungeon_id' => $dungeon->id,
                'value'      => 7,
            ]);

            // Assert
            $response->assertOk();
            $enemyForces = NpcEnemyForces::query()->where('npc_id', $npc->id)->pluck('enemy_forces', 'mapping_version_id');
            $this->assertSame(7, $enemyForces->get($retailVersion->id));
            $this->assertFalse($enemyForces->has($classicVersion->id));
        } finally {
            NpcEnemyForces::query()->where('npc_id', $npc->id)->delete();
        }
    }

    #[Test]
    public function applyChange_givenMismatchedEnemyType_updatesTheNpcType(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $npc  = $this->createNpcInDatabase(['npc_type_id' => NpcType::BEAST]);
        $type = NpcType::findOrFail(NpcType::UNDEAD);

        // Act
        $response = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->postJson('/ajax/tools/mdt/diff/apply', [
            'category'   => 'mismatched_enemy_type',
            'npc_id'     => $npc->id,
            'dungeon_id' => Dungeon::firstOrFail()->id,
            'value'      => $type->type,
        ]);

        // Assert
        $response->assertOk();
        $this->assertSame(NpcType::UNDEAD, self::freshModel($npc)->npc_type_id);
    }

    #[Test]
    public function applyChange_givenUnknownCategory_returnsValidationError(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $npc = $this->createNpcInDatabase();

        // Act
        $response = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->postJson('/ajax/tools/mdt/diff/apply', [
            'category'   => 'unknown_category',
            'npc_id'     => $npc->id,
            'dungeon_id' => Dungeon::firstOrFail()->id,
            'value'      => 1,
        ]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['category']);
    }

    #[Test]
    public function applyChange_givenUnknownEnemyType_returnsValidationErrorAndKeepsTheNpcType(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $npc = $this->createNpcInDatabase(['npc_type_id' => NpcType::BEAST]);

        // Act
        $response = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->postJson('/ajax/tools/mdt/diff/apply', [
            'category'   => 'mismatched_enemy_type',
            'npc_id'     => $npc->id,
            'dungeon_id' => Dungeon::firstOrFail()->id,
            'value'      => 'NotAnNpcType',
        ]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['value']);
        $this->assertSame(NpcType::BEAST, self::freshModel($npc)->npc_type_id);
    }

    /**
     * @return array<int, int>
     */
    private function getEnemyCountWarningNpcIds(Dungeon $dungeon): array
    {
        /** @var Collection<int, ImportWarning> $warnings */
        $warnings = $this->get(route('admin.tools.mdt.diff'))->assertOk()->viewData('warnings');

        return $warnings
            ->filter(static fn(ImportWarning $warning): bool => $warning->getCategory() === 'mismatched_enemy_count'
                && $warning->getData()['dungeon']->id === $dungeon->id)
            ->map(static fn(ImportWarning $warning): int => $warning->getData()['npc']->id)
            ->values()
            ->all();
    }
}
