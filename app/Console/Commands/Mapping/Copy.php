<?php

namespace App\Console\Commands\Mapping;

use App\Models\Dungeon;
use App\Models\DungeonFloorSwitchMarker;
use App\Models\Floor\Floor;
use App\Models\Floor\FloorUnion;
use App\Models\GameVersion\GameVersion;
use App\Service\Mapping\MappingService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Copy extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mapping:copy {gameVersion} {sourceDungeon} {targetDungeon}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Copies a mapping version to another dungeon';

    /**
     * Execute the console command.
     */
    public function handle(MappingService $mappingService): int
    {
        $gameVersionKey   = $this->argument('gameVersion');
        $sourceDungeonKey = $this->argument('sourceDungeon');
        $targetDungeonKey = $this->argument('targetDungeon');

        $gameVersion   = GameVersion::where('key', $gameVersionKey)->firstOrFail();
        $sourceDungeon = Dungeon::where('key', $sourceDungeonKey)->firstOrFail();
        $targetDungeon = Dungeon::where('key', $targetDungeonKey)->firstOrFail();

        if ($sourceDungeonKey !== $targetDungeonKey) {
            if ($sourceDungeon->floors()->count() !== $targetDungeon->floors()->count()) {
                $this->error('Unable to migrate mapping version to different dungeon - floor count does not match');

                return -1;
            }
        }

        // Create a new mapping version for our dungeon
        $newMappingVersion = $mappingService->createNewMappingVersionFromPreviousMapping($sourceDungeon, $gameVersion);

        // Scoped by $gameVersion, not the target dungeon's ambient "current" mapping version - `version`
        // is only unique per game_version_id, so an unscoped lookup could pick an unrelated game
        // version's number here (see #3720).
        $newMappingVersion->update([
            'dungeon_id' => $targetDungeon->id,
            'version'    => ($targetDungeon->reloadMappingVersions()->mappingVersions->firstWhere('game_version_id', $gameVersion->id)?->version ?? 0) + 1, // @phpstan-ignore nullsafe.neverNull
        ]);

        if ($sourceDungeonKey !== $targetDungeonKey) {
            // Construct a floor mapping
            $sourceDungeonFloors = $sourceDungeon->floors()->orderBy('index')->get()->keyBy('index');
            $targetDungeonFloors = $targetDungeon->floors()->orderBy('index')->get()->keyBy('index');

            /** @var Collection<int, int> $floorIdMapping */
            $floorIdMapping = $sourceDungeonFloors->mapWithKeys(function (Floor $floor) use ($targetDungeonFloors) {
                /** @var Floor $targetFloor */
                $targetFloor = $targetDungeonFloors->get($floor->index);

                return [$floor->id => $targetFloor->id];
            });

            // Try to migrate all floors as good as we can
            $relations = [
                'dungeonFloorSwitchMarkers',
                'dungeonStarts',
                'dungeonTransports',
                'enemies',
                'enemyPacks',
                'enemyPatrols',
                'mapIcons',
                'mountableAreas',
                'enemyForcesCheckpoints',
                'floorUnions',
                //floor_id, target_floor
                'floorUnionAreas',
                'npcEnemyForces',
            ];

            $newMappingVersion->load($relations);

            foreach ($relations as $relation) {
                $this->info(sprintf('Copying %s...', $relation));
                /** @var Collection<int, Model> $entities */
                $entities = $newMappingVersion->getRelation($relation);

                foreach ($entities as $entity) {
                    $attributes = [
                        'floor_id' => $floorIdMapping->get($entity->getAttribute('floor_id')),
                    ];

                    if ($entity instanceof DungeonFloorSwitchMarker) {
                        $attributes['source_floor_id'] = $floorIdMapping->get($entity->source_floor_id);
                        $attributes['target_floor_id'] = $floorIdMapping->get($entity->target_floor_id);
                    } elseif ($entity instanceof FloorUnion) {
                        $attributes['target_floor_id'] = $floorIdMapping->get($entity->target_floor_id);
                    }

                    $entity->update($attributes);
                }
            }
        }

        return 0;
    }
}
