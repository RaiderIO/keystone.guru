<?php
/**
 * Created by PhpStorm.
 * User: wouterk
 * Date: 18-2-2019
 * Time: 15:46
 */

namespace App\Http\Controllers\Traits;

use App\Logic\MDT\Conversion;
use App\Logic\MDT\Data\MDTDungeon;
use App\Logic\MDT\Exception\FacadeNotConfiguredException;
use App\Logic\MDT\Exception\InvalidMDTDungeonException;
use App\Models\Enemy;
use App\Models\Mapping\MappingVersion;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Error;
use Illuminate\Support\Collection;
use Psr\SimpleCache\InvalidArgumentException;

trait ListsEnemies
{
    /**
     * Lists all enemies of a mapping version, optionally with the enemies MDT has for the same dungeon.
     *
     * @param bool $useFacade True to place MDT's enemies on the facade floor, if the mapping version uses one.
     *
     * @return array<string, mixed>|null
     *
     * @throws InvalidArgumentException
     * @throws InvalidMDTDungeonException
     */
    public function listEnemies(
        CacheServiceInterface       $cacheService,
        CoordinatesServiceInterface $coordinatesService,
        MappingVersion              $mappingVersion,
        bool                        $showMdtEnemies = false,
        bool                        $useFacade = false,
    ): ?array {
        /** @var Collection<int, Enemy> $enemies */
        $enemies = Enemy::with('npc', 'npc.type', 'npc.class')
            ->selectRaw('enemies.*')
            ->join('floors', 'enemies.floor_id', '=', 'floors.id')
            ->where('floors.dungeon_id', $mappingVersion->dungeon_id)
            ->where('enemies.mapping_version_id', $mappingVersion->id)
            ->get();

        // Only if we should show MDT enemies
        $mdtEnemies = collect();
        if ($showMdtEnemies && Conversion::hasMDTDungeonName($mappingVersion->dungeon->key)) {
            try {
                $mdtEnemies = new MDTDungeon($cacheService, $coordinatesService, $mappingVersion->dungeon)
                    ->getClonesAsEnemies($mappingVersion, $mappingVersion->dungeon->floors()->with(['dungeon'])
                        ->get());

                $mdtEnemies = $mdtEnemies->filter(static fn(Enemy $mdtEnemy) => !in_array($mdtEnemy->npc_id, [
                    155432,
                    155433,
                    155434,
                ]));
            } // Thrown when Lua hasn't been configured
            catch (Error) {
                return null;
            } catch (FacadeNotConfiguredException) {
                // The mapping editor is where an incomplete facade setup gets repaired, so it must still load
            }
        }

        // Post process enemies
        foreach ($enemies as $enemy) {
            // Match an enemy with an MDT enemy so that the MDT enemy knows which enemy it's coupled with (vice versa is already known)
            foreach ($mdtEnemies as $mdtEnemy) {
                // Match them
                if ($mdtEnemy->floor_id === $enemy->floor_id &&
                    $mdtEnemy->mdt_id === $enemy->mdt_id &&
                    $mdtEnemy->npc_id === $enemy->getMdtNpcId()) {
                    // Match found, assign and quit
                    $mdtEnemy->mapping_version_id = $enemy->mapping_version_id;
                    $mdtEnemy->enemy_id           = $enemy->id;

                    break;
                }
            }

            // Can be found in the npc object
            unset($enemy->npc_id);
        }

        if ($useFacade && $mappingVersion->facade_enabled) {
            $floors = $mappingVersion->dungeon->floors()->get()->keyBy('id');

            foreach ($mdtEnemies as $mdtEnemy) {
                $mdtEnemy->setRelation('floor', $floors->get($mdtEnemy->floor_id));
                $mdtEnemy->setAttribute('source_floor_id', $mdtEnemy->floor_id);
                $mdtEnemy->setLatLng($coordinatesService->convertMapLocationToFacadeMapLocation($mappingVersion, $mdtEnemy->getLatLng()));
            }
        }

        return [
            'enemies'    => $enemies->toArray(),
            'enemiesMdt' => $mdtEnemies->values()->toArray(),
        ];
    }
}
