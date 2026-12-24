<?php

namespace Tests\Feature\App\Service\DungeonRoute;

use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\PublishedState;
use App\Models\User;
use App\Service\DungeonRoute\Exceptions\TestDungeonRouteGeneratorException;
use App\Service\DungeonRoute\TestDungeonRouteGeneratorServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('TestDungeonRouteGenerator')]
#[Group('GetCurrentMappingVersion')]
#[Group(Tier::FULL)]
final class TestDungeonRouteGeneratorServiceTest extends PublicTestCase
{
    use CreatesDungeon;

    #[Test]
    public function generate_givenNoGameVersionWhileAUserOnAnotherGameVersionIsLoggedIn_usesTheDefaultMappingVersion(): void
    {
        // Arrange
        config(['app.type' => 'local']);
        $classicEra            = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $author                = User::factory()->create(['game_version_id' => $classicEra->id]);
        $dungeon               = $this->createDungeon();
        $defaultMappingVersion = $dungeon->mappingVersions()->sole();
        MappingVersion::create([
            'game_version_id'       => $classicEra->id,
            'dungeon_id'            => $dungeon->id,
            'version'               => 2,
            'enemy_forces_required' => 100,
            'timer_max_seconds'     => 1800,
            'facade_enabled'        => false,
            'mdt_changes_pending'   => false,
        ]);
        $dungeon->unsetRelation('mappingVersions');
        $exceptionMessage = null;

        try {
            $this->actingAs($author);

            // Act
            try {
                app(TestDungeonRouteGeneratorServiceInterface::class)->generate($dungeon, $author, 1, PublishedState::ALL[PublishedState::WORLD]);
            } catch (TestDungeonRouteGeneratorException $exception) {
                $exceptionMessage = $exception->getMessage();
            }

            // Assert
            $this->assertSame(
                sprintf('Dungeon %s has no enemies on mapping version %d', $dungeon->key, $defaultMappingVersion->id),
                $exceptionMessage,
            );
        } finally {
            $author->delete();
        }
    }
}
