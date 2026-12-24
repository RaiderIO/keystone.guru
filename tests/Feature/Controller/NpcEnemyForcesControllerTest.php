<?php

namespace Tests\Feature\Controller;

use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcEnemyForces;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('Npc')]
#[Group(Tier::FULL)]
final class NpcEnemyForcesControllerTest extends PublicTestCase
{
    use CreatesDungeon;
    use CreatesNpc;

    private Npc $npc;

    private MappingVersion $mappingVersion;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        // The endpoints under test are admin-only
        $this->be(User::findOrFail(1));

        $dungeon = $this->createDungeon();
        /** @var MappingVersion $mappingVersion */
        $mappingVersion       = $dungeon->mappingVersions()->firstOrFail();
        $this->mappingVersion = $mappingVersion;

        $this->npc = $this->createNpcInDatabase(['name' => 'Test Npc - enemy forces']);
        $this->npc->dungeons()->attach($dungeon->id);
    }

    #[Test]
    public function create_givenNpcOfADungeon_returnsOkWithTheNewForm(): void
    {
        // Act
        $response = $this->get(route('admin.npc.npcenemyforces.new', ['npc' => $this->npc]));

        // Assert
        $response->assertOk();
        $response->assertSee(sprintf('action="%s"', route('admin.npc.npcenemyforces.savenew', $this->npc)), false);
    }

    #[Test]
    public function savenew_givenEnemyForces_returnsRedirectToEditAndStoresThemOnTheNpcAndMappingVersion(): void
    {
        // Act
        $response = $this->post(route('admin.npc.npcenemyforces.savenew', ['npc' => $this->npc]), [
            'mapping_version_id'   => $this->mappingVersion->id,
            'enemy_forces'         => 7,
            'enemy_forces_teeming' => 11,
        ]);

        // Assert
        /** @var NpcEnemyForces|null $npcEnemyForces */
        $npcEnemyForces = NpcEnemyForces::query()->where('npc_id', $this->npc->id)->first();
        $this->assertNotNull($npcEnemyForces);
        $this->assertSame($this->mappingVersion->id, $npcEnemyForces->mapping_version_id);
        $this->assertSame(7, $npcEnemyForces->enemy_forces);
        $this->assertSame(11, $npcEnemyForces->enemy_forces_teeming);
        $response->assertRedirect(route('admin.npc.npcenemyforces.edit', [
            'npc'            => $this->npc,
            'npcEnemyForces' => $npcEnemyForces,
        ]));
    }

    #[Test]
    public function savenew_givenNoEnemyForces_returnsValidationErrorAndStoresNothing(): void
    {
        // Act
        $response = $this->post(route('admin.npc.npcenemyforces.savenew', ['npc' => $this->npc]), [
            'mapping_version_id' => $this->mappingVersion->id,
        ]);

        // Assert
        $response->assertSessionHasErrors(['enemy_forces']);
        $this->assertFalse(NpcEnemyForces::query()->where('npc_id', $this->npc->id)->exists());
    }

    #[Test]
    public function savenew_givenNoMappingVersion_returnsValidationErrorAndStoresNothing(): void
    {
        // Act
        $response = $this->post(route('admin.npc.npcenemyforces.savenew', ['npc' => $this->npc]), [
            'enemy_forces' => 7,
        ]);

        // Assert
        $response->assertSessionHasErrors(['mapping_version_id']);
        $this->assertFalse(NpcEnemyForces::query()->where('npc_id', $this->npc->id)->exists());
    }

    #[Test]
    public function edit_givenNpcEnemyForces_returnsOkWithTheUpdateForm(): void
    {
        // Arrange
        $npcEnemyForces = $this->createNpcEnemyForces();

        // Act
        $response = $this->get(route('admin.npc.npcenemyforces.edit', ['npc' => $this->npc, 'npcEnemyForces' => $npcEnemyForces]));

        // Assert
        $response->assertOk();
        $response->assertSee(sprintf('action="%s"', route('admin.npc.npcenemyforces.update', [$this->npc, $npcEnemyForces])), false);
    }

    #[Test]
    public function update_givenNewEnemyForces_returnsOkAndUpdatesThem(): void
    {
        // Arrange
        $npcEnemyForces = $this->createNpcEnemyForces();

        // Act
        $response = $this->patch(route('admin.npc.npcenemyforces.update', ['npc' => $this->npc, 'npcEnemyForces' => $npcEnemyForces]), [
            'mapping_version_id'   => $this->mappingVersion->id,
            'enemy_forces'         => 9,
            'enemy_forces_teeming' => 13,
        ]);

        // Assert
        $response->assertOk();
        $npcEnemyForces->refresh();
        $this->assertSame($this->mappingVersion->id, $npcEnemyForces->mapping_version_id);
        $this->assertSame(9, $npcEnemyForces->enemy_forces);
        $this->assertSame(13, $npcEnemyForces->enemy_forces_teeming);
    }

    #[Test]
    public function delete_givenNpcEnemyForces_returnsRedirectToTheNpcAndDeletesThem(): void
    {
        // Arrange
        $npcEnemyForces = $this->createNpcEnemyForces();

        // Act
        $response = $this->delete(route('admin.npc.npcenemyforces.delete', ['npc' => $this->npc, 'npcEnemyForces' => $npcEnemyForces]));

        // Assert
        $response->assertRedirect(route('admin.npc.edit', ['npc' => $this->npc]));
        $this->assertFalse(NpcEnemyForces::query()->whereKey($npcEnemyForces->id)->exists());
    }

    private function createNpcEnemyForces(): NpcEnemyForces
    {
        return NpcEnemyForces::query()->create([
            'mapping_version_id'   => $this->mappingVersion->id,
            'npc_id'               => $this->npc->id,
            'enemy_forces'         => 3,
            'enemy_forces_teeming' => null,
        ]);
    }
}
