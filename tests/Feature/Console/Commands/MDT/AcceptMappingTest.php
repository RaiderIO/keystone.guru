<?php

namespace Tests\Feature\Console\Commands\MDT;

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\Season;
use App\Service\MDT\MDTMappingImportServiceInterface;
use Exception;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('MDT')]
#[Group(Tier::FULL)]
final class AcceptMappingTest extends PublicTestCase
{
    #[Test]
    public function handle_givenDungeonKey_returnsSuccessAfterAcceptingWithoutForce(): void
    {
        // Arrange
        /** @var Dungeon $dungeon */
        $dungeon     = Dungeon::query()->whereHas('mappingVersions')->firstOrFail();
        $gameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();

        $mappingImportService = $this->createMockPublic(MDTMappingImportServiceInterface::class);
        $mappingImportService->expects($this->once())
            ->method('acceptMDTMappingForPendingMappingVersion')
            ->with(
                $this->callback(static fn(Dungeon $passed): bool => $passed->id === $dungeon->id),
                $this->callback(static fn(GameVersion $passed): bool => $passed->id === $gameVersion->id),
                false,
            )
            ->willReturn($this->makeMappingVersion(31, 4567));
        $this->app->instance(MDTMappingImportServiceInterface::class, $mappingImportService);

        // Act & Assert
        $this->artisan('mdt:acceptmapping', ['dungeon' => $dungeon->key, 'gameVersion' => GameVersion::GAME_VERSION_RETAIL])
            ->expectsOutput(sprintf(
                'Accepted MDT\'s mapping for %s onto mapping version v31 (4567) - routes stay where they are',
                $dungeon->key,
            ))
            ->assertExitCode(0);
    }

    #[Test]
    public function handle_givenForceOption_returnsSuccessAfterAcceptingWithForce(): void
    {
        // Arrange
        /** @var Dungeon $dungeon */
        $dungeon = Dungeon::query()->whereHas('mappingVersions')->firstOrFail();

        $mappingImportService = $this->createMockPublic(MDTMappingImportServiceInterface::class);
        $mappingImportService->expects($this->once())
            ->method('acceptMDTMappingForPendingMappingVersion')
            ->with($this->anything(), $this->anything(), true)
            ->willReturn($this->makeMappingVersion(2, 3));
        $this->app->instance(MDTMappingImportServiceInterface::class, $mappingImportService);

        // Act & Assert
        $this->artisan('mdt:acceptmapping', [
            'dungeon'     => $dungeon->key,
            'gameVersion' => GameVersion::GAME_VERSION_RETAIL,
            '--force'     => true,
        ])->assertExitCode(0);
    }

    #[Test]
    public function handle_givenUnknownGameVersion_returnsExceptionWithoutAccepting(): void
    {
        // Arrange
        $mappingImportService = $this->createMockPublic(MDTMappingImportServiceInterface::class);
        $mappingImportService->expects($this->never())->method('acceptMDTMappingForPendingMappingVersion');
        $this->app->instance(MDTMappingImportServiceInterface::class, $mappingImportService);

        // Assert
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Game version not-a-game-version not found');

        // Act
        $this->artisan('mdt:acceptmapping', ['dungeon' => 'anything', 'gameVersion' => 'not-a-game-version'])->run();
    }

    #[Test]
    public function handle_givenSeasonWithOneDungeonNotPending_returnsSuccessCountingOnlyAcceptedDungeons(): void
    {
        // Arrange
        $season        = $this->getSeasonWithMultipleDungeons();
        $dungeonCount  = $season->dungeons->count();
        $skipDungeonId = $season->dungeons->firstOrFail()->id;

        $mappingImportService = $this->createMockPublic(MDTMappingImportServiceInterface::class);
        $mappingImportService->expects($this->exactly($dungeonCount))
            ->method('acceptMDTMappingForPendingMappingVersion')
            ->willReturnCallback(function (Dungeon $dungeon) use ($skipDungeonId): MappingVersion {
                if ($dungeon->id === $skipDungeonId) {
                    throw new Exception('Mapping version is not pending MDT acceptance');
                }

                return $this->makeMappingVersion(1, 1);
            });
        $this->app->instance(MDTMappingImportServiceInterface::class, $mappingImportService);

        // Act & Assert
        $this->artisan('mdt:acceptmapping', ['dungeon' => (string)$season->id, 'gameVersion' => GameVersion::GAME_VERSION_RETAIL])
            ->expectsOutput('Mapping version is not pending MDT acceptance')
            ->expectsOutput(sprintf('Accepted MDT\'s mapping for %d dungeon(s)', $dungeonCount - 1))
            ->assertExitCode(0);
    }

    #[Test]
    public function handle_givenSeasonWithNothingPending_returnsFailure(): void
    {
        // Arrange
        $season = $this->getSeasonWithMultipleDungeons();

        $mappingImportService = $this->createStubPublic(MDTMappingImportServiceInterface::class);
        $mappingImportService->method('acceptMDTMappingForPendingMappingVersion')
            ->willThrowException(new Exception('Mapping version is not pending MDT acceptance'));
        $this->app->instance(MDTMappingImportServiceInterface::class, $mappingImportService);

        // Act & Assert
        $this->artisan('mdt:acceptmapping', ['dungeon' => (string)$season->id, 'gameVersion' => GameVersion::GAME_VERSION_RETAIL])
            ->expectsOutput('Accepted MDT\'s mapping for 0 dungeon(s)')
            ->assertExitCode(1);
    }

    private function getSeasonWithMultipleDungeons(): Season
    {
        /** @var Season $season */
        $season = Season::query()->has('dungeons', '>=', 2)->with('dungeons')->firstOrFail();

        return $season;
    }

    private function makeMappingVersion(int $version, int $id): MappingVersion
    {
        $mappingVersion          = new MappingVersion();
        $mappingVersion->id      = $id;
        $mappingVersion->version = $version;

        return $mappingVersion;
    }
}
