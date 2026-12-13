<?php

namespace App\Service\DungeonTransport;

use App\Models\Dungeon;
use App\Models\DungeonTransport;
use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Interfaces\DungeonTransportRepositoryInterface;
use App\Service\Dungeon\DungeonNavigationGameVersionServiceInterface;
use App\Service\DungeonTransport\Dtos\DungeonTransportNavigation;
use Illuminate\Support\Collection;

class DungeonTransportNavigationService implements DungeonTransportNavigationServiceInterface
{
    public function __construct(
        private readonly DungeonTransportRepositoryInterface          $dungeonTransportRepository,
        private readonly DungeonNavigationGameVersionServiceInterface $dungeonNavigationGameVersionService,
    ) {
    }

    public function resolveNavigation(DungeonTransport $dungeonTransport, GameVersion $gameVersion): ?DungeonTransportNavigation
    {
        $target = $this->resolveTarget($dungeonTransport->targetDungeon, $gameVersion);
        if ($target === null) {
            return null;
        }

        [$resolvedGameVersion, $targetMappingVersion, $targetDungeon, $facadeFloor] = $target;

        $partner = $dungeonTransport->link_key === null || $targetMappingVersion === null ?
            null :
            $this->dungeonTransportRepository->findByLinkKeyInMappingVersion(
                $dungeonTransport->link_key,
                $targetMappingVersion->id,
                $dungeonTransport->id,
            );

        return new DungeonTransportNavigation($resolvedGameVersion, $targetDungeon, $partner, $facadeFloor);
    }

    public function getNavigationsForMappingVersion(MappingVersion $mappingVersion, GameVersion $gameVersion): Collection
    {
        $dungeonTransports = $mappingVersion->dungeonTransports()
            ->whereNotNull('target_dungeon_id')
            ->with(['targetDungeon.mappingVersions', 'targetDungeon.floors'])
            ->get();

        /** @var array<int, array{0: GameVersion, 1: MappingVersion|null, 2: Dungeon, 3: Floor|null}|null> $targetByDungeonId */
        $targetByDungeonId = [];
        /** @var array<int, array<int, string>> $linkKeysByMappingVersionId */
        $linkKeysByMappingVersionId = [];

        foreach ($dungeonTransports as $dungeonTransport) {
            $targetDungeonId = (int)$dungeonTransport->target_dungeon_id;
            if (!array_key_exists($targetDungeonId, $targetByDungeonId)) {
                $targetByDungeonId[$targetDungeonId] = $this->resolveTarget($dungeonTransport->targetDungeon, $gameVersion);
            }

            $targetMappingVersion = $targetByDungeonId[$targetDungeonId][1] ?? null;
            if ($targetMappingVersion !== null && $dungeonTransport->link_key !== null) {
                $linkKeysByMappingVersionId[$targetMappingVersion->id][] = $dungeonTransport->link_key;
            }
        }

        /** @var array<int, Collection<int, DungeonTransport>> $candidatesByMappingVersionId */
        $candidatesByMappingVersionId = [];
        foreach ($linkKeysByMappingVersionId as $targetMappingVersionId => $linkKeys) {
            $candidatesByMappingVersionId[$targetMappingVersionId] = $this->dungeonTransportRepository
                ->getByLinkKeysInMappingVersion(array_values(array_unique($linkKeys)), $targetMappingVersionId);
        }

        $result = collect();
        foreach ($dungeonTransports as $dungeonTransport) {
            $target = $targetByDungeonId[(int)$dungeonTransport->target_dungeon_id];
            if ($target === null) {
                continue;
            }

            [$resolvedGameVersion, $targetMappingVersion, $targetDungeon, $facadeFloor] = $target;

            $partner = $dungeonTransport->link_key === null || $targetMappingVersion === null ?
                null :
                ($candidatesByMappingVersionId[$targetMappingVersion->id] ?? collect())->first(
                    static fn(DungeonTransport $candidate): bool => $candidate->link_key === $dungeonTransport->link_key
                        && $candidate->id !== $dungeonTransport->id,
                );

            $result->put($dungeonTransport->id, new DungeonTransportNavigation(
                $resolvedGameVersion,
                $targetDungeon,
                $partner,
                $facadeFloor,
            ));
        }

        return $result;
    }

    /**
     * The game version to open the target dungeon in, its current mapping version there, the dungeon itself and the
     * facade floor that mapping version shows.
     *
     * @return array{0: GameVersion, 1: MappingVersion|null, 2: Dungeon, 3: Floor|null}|null
     */
    private function resolveTarget(?Dungeon $targetDungeon, GameVersion $gameVersion): ?array
    {
        if ($targetDungeon === null) {
            return null;
        }

        $resolvedGameVersion = $this->dungeonNavigationGameVersionService->resolveGameVersion($targetDungeon, $gameVersion);
        if ($resolvedGameVersion === null) {
            return null;
        }

        $targetMappingVersion = $targetDungeon->getCurrentMappingVersionForGameVersion($resolvedGameVersion);
        $facadeFloor          = $targetMappingVersion?->facade_enabled ?
            $targetDungeon->loadMissing('floors')->getFacadeFloor() :
            null;

        return [$resolvedGameVersion, $targetMappingVersion, $targetDungeon, $facadeFloor];
    }
}
