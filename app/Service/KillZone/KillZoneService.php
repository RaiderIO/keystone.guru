<?php

namespace App\Service\KillZone;

use App\Events\Models\KillZone\KillZoneChangedEvent;
use App\Events\Models\KillZone\KillZoneDeletedEvent;
use App\Exceptions\DungeonRoute\DungeonRouteLimitReachedException;
use App\Http\Controllers\Traits\ChangesDungeonRoute;
use App\Jobs\RefreshEnemyForces;
use App\Logic\Structs\LatLng;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteLimitType;
use App\Models\Enemy;
use App\Models\Floor\Floor;
use App\Models\KillZone\KillZone;
use App\Models\KillZone\KillZoneEnemy;
use App\Models\KillZone\KillZoneSpell;
use App\Models\User;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\KillZone\Exceptions\KillZoneDeleteRefusedException;
use App\Service\KillZone\Exceptions\KillZoneNotFoundException;
use Exception;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class KillZoneService implements KillZoneServiceInterface
{
    use ChangesDungeonRoute;

    private const int CREATION_KEY_TTL_SECONDS = 24 * 60 * 60;

    public function __construct(
        private readonly CoordinatesServiceInterface $coordinatesService,
        private readonly CacheServiceInterface       $cacheService,
    ) {
    }

    /**
     * Rewrites a submitted kill zone location that is expressed on a facade (combined multi-floor)
     * map onto the real floor it belongs to, mutating $data so the conversion happens *before* the
     * row is written rather than as a second update afterwards.
     *
     * Whether the submitted location is a facade location is derived from the submitted floor's own
     * `facade` flag, deliberately not from the acting user's map facade style: that style is
     * request-scoped state which the save request does not necessarily share with the request that
     * rendered the map the location was placed on, and a mismatch would persist the facade floor
     * verbatim.
     *
     * @throws HttpException when a facade location on a facade-rendering route belongs to no real floor
     *
     * @param  array<string, mixed> $data
     * @return LatLng|null          the location exactly as submitted, so the response can echo it back in the
     *                              plane the client is rendering, or null if no facade location was
     *                              submitted or the submitted one is dropped
     */
    private function convertSubmittedFacadeLocation(
        DungeonRoute $dungeonRoute,
        KillZone     $killZone,
        array                      &        $data,
    ): ?LatLng {
        if (!isset($data['floor_id'], $data['lat'], $data['lng'])) {
            return null;
        }

        /** @var Floor|null $submittedFloor */
        $submittedFloor = Floor::find($data['floor_id']);

        if ($submittedFloor === null || !$submittedFloor->facade) {
            return null;
        }

        // The route's map never renders a facade, so this cannot be a location the user just placed
        // on one - it is a bad location echoed back by a client that loaded an already-corrupted row
        // (convertFacadeMapLocationToMapLocation() would hand it straight back unconverted anyway).
        // Drop it so the save still succeeds: failing here would make every such pull uneditable.
        if (!$dungeonRoute->getMappingVersionOrFail()->facade_enabled) {
            $data['floor_id'] = null;
            $data['lat']      = null;
            $data['lng']      = null;

            return null;
        }

        $submittedLatLng = new LatLng((float)$data['lat'], (float)$data['lng'], $submittedFloor);

        $convertedLatLng = $this->coordinatesService->convertFacadeMapLocationToMapLocation(
            $dungeonRoute->getMappingVersionOrFail(),
            $submittedLatLng,
        );

        $convertedFloor = $convertedLatLng->getFloor();

        // The location falls outside every floor union area, so it belongs to no real floor at all -
        // the dead space of the combined image (0.003% of it, measured across every facade dungeon).
        // It may never be persisted: every consumer downstream (ingame coordinate conversion, kill
        // zone paths, MDT export) assumes a real floor.
        if ($convertedFloor === null || $convertedFloor->facade) {
            // A location the client is merely echoing back unchanged comes from a row corrupted
            // by an earlier bug, and refusing it would make that pull uneditable forever. Drop it and
            // let the save land - the KillZonePathService guard covers the row until it is re-placed.
            if (!$this->isNewLocationForKillZone($killZone, $data)) {
                $data['floor_id'] = null;
                $data['lat']      = null;
                $data['lng']      = null;

                return null;
            }

            // A location the user just placed is worth failing on, so they get feedback instead of
            // watching their marker silently disappear. 422 as a literal, like
            // DungeonRouteLimitReachedException - Teapot's Http does not expose UNPROCESSABLE_ENTITY
            //
            // Expected to be rare (see the dead-space note above), not impossible - reported with the
            // submitted lat/lng so an occurrence can actually be plotted against the mapping version's
            // floor unions instead of only naming which one was hit.
            report(new Exception(sprintf(
                'Facade location (%s, %s) could not be converted to a real floor for mapping version %d, submitted floor %d',
                $data['lat'],
                $data['lng'],
                $dungeonRoute->getMappingVersionOrFail()->id,
                $submittedFloor->id,
            )));

            abort(422, __('controller.killzone.error.facade_location_not_convertible'));
        }

        $data['floor_id'] = $convertedFloor->id;
        $data['lat']      = $convertedLatLng->getLat();
        $data['lng']      = $convertedLatLng->getLng();

        return $submittedLatLng;
    }

    /**
     * Whether the submitted location differs from the one the kill zone already holds, i.e. whether
     * the user actually placed or moved the kill area rather than the client echoing back what it
     * loaded.
     *
     * @param array<string, mixed> $data
     */
    private function isNewLocationForKillZone(KillZone $killZone, array $data): bool
    {
        if (!$killZone->exists || $killZone->floor_id === null) {
            return true;
        }

        return !$killZone->isAtLocation((int)$data['floor_id'], (float)$data['lat'], (float)$data['lng']);
    }

    /**
     * Numbers a write of a pull, so that a client can tell which of two messages about that pull is the newest. Call it
     * while the pull is locked: writes of one pull then never overlap, and the later one gets the higher number. The clock
     * is that of the database, the only one all web servers share; UTC, because local time runs back once a year.
     */
    private function readOrderRevision(): int
    {
        return (int)DB::scalar("SELECT TIMESTAMPDIFF(MICROSECOND, '1970-01-01', UTC_TIMESTAMP(6))");
    }

    /**
     * Deliberately opens no transaction of its own - every caller wraps it in one, so that
     * AjaxKillZoneController::storeAll()'s batch is atomic as a whole rather than per pull, and so that a retry after a
     * deadlock re-runs the entire unit instead of a savepoint MySQL has already discarded. Every
     * model it touches is (re)hydrated inside this method, so a retried attempt starts clean.
     *
     * @throws \Exception
     *
     * @param array<string, mixed> $data
     */
    public function saveKillZone(
        DungeonRoute $dungeonroute,
        array        $data,
        ?User        $user,
        bool         $recalculateEnemyForces = true,
        bool         $enemiesSavedByCaller = false,
    ): KillZone {
        $enemyIds = $data['enemies'] ?? null;
        unset($data['enemies']);
        $data['dungeon_route_id'] = $dungeonroute->id;

        // The mass request passes the submitted "0" or "1" on as a string, which the route's change log compares strictly
        if (isset($data['chained'])) {
            $data['chained'] = (bool)$data['chained'];
        }

        $spellIds = $data['spells'] ?? null;

        if (isset($data['id'])) {
            // Locked: a plain read inside the caller's transaction still returns a pull whose delete was committed after
            // that transaction's first read
            /** @var KillZone|null $killZone */
            $killZone = KillZone::with('dungeonRoute')
                ->where('dungeon_route_id', $dungeonroute->id)
                ->lockForUpdate()
                ->find($data['id']);

            if ($killZone === null) {
                throw new KillZoneNotFoundException();
            }
        } else {
            $killZone = new KillZone();
        }

        // Only a new pull counts against the cap; editing or reordering the pulls of a route at its cap must still work
        if (!$killZone->exists && DungeonRouteLimitType::KillZones->isReachedFor($dungeonroute)) {
            throw new DungeonRouteLimitReachedException(DungeonRouteLimitType::KillZones);
        }

        // Must happen before the row is written - the database may never hold a facade floor
        $submittedFacadeLatLng = $this->convertSubmittedFacadeLocation($dungeonroute, $killZone, $data);

        $beforeModel = clone $killZone;

        // Capture the before-state enemy IDs before any delete/insert
        $beforeEnemyIds = $beforeModel->killZoneEnemies->pluck('enemy_id');

        if (!$killZone->exists) {
            // The primary key is always assigned by the database, never taken from the request
            unset($data['id']);
            // Named explicitly: the created model, which is returned and broadcast, does not know the column's default
            $data['chained'] ??= false;
            $killZone = KillZone::create($data);
            $success  = true;
        } else {
            $success = $killZone->update($data);
        }

        if ($success) {
            // Only when the enemies are actually set
            if ($enemyIds !== null) {
                $killZone->killZoneEnemies()->delete();

                // Store them, but only if the enemies are part of the same dungeon as the dungeonroute
                $validEnemyIds   = [];
                $killZoneEnemies = [];
                $enemyModels     = $dungeonroute->getMappingVersionOrFail()->enemies()->whereIn('id', $enemyIds)->get();
                foreach ($enemyIds as $enemyId) {
                    /** @var Enemy|null $enemy */
                    $enemy = $enemyModels->where('id', $enemyId)->first();
                    // Could be if someone decides to send an enemy ID that is not part of the current mapping version
                    if ($enemy === null) {
                        continue;
                    }

                    // Assign kill zone to each passed enemy
                    $killZoneEnemies[] = [
                        'kill_zone_id' => $killZone->id,
                        'npc_id'       => $enemy->mdt_npc_id ?? $enemy->npc_id,
                        'mdt_id'       => $enemy->mdt_id,
                        'enemy_id'     => $enemy->id,
                    ];
                    $validEnemyIds[] = (int)$enemyId;
                }

                // Bulk insert
                KillZoneEnemy::insert($killZoneEnemies);

                // Reload the relation so getEnemiesAttribute() returns accurate data
                $killZone->load('enemies');
            }

            // May be null for mass request
            if ($spellIds !== null) {
                $killZone->killZoneSpells()->delete();

                $spellsAttributes = [];
                foreach ($spellIds as $spellId) {
                    $spellsAttributes[] = [
                        'kill_zone_id' => $killZone->id,
                        'spell_id'     => $spellId,
                    ];
                }

                KillZoneSpell::insert($spellsAttributes);
                $killZone->load(['spells:id,icon_name']);
            }

            if ($recalculateEnemyForces) {
                // Query builder rather than touch(): $dungeonroute outlives the caller's retried transaction,
                // and Eloquent would find it clean on a retry and write nothing
                $now = Carbon::now();
                DungeonRoute::query()->whereKey($dungeonroute->id)->update([
                    'updated_at'         => $now,
                    'content_updated_at' => $now,
                ]);

                // afterCommit: the caller wraps this in a transaction, and a queue worker that picks
                // the job up before it commits would recalculate the enemy forces from pre-commit
                // state - or from state that a retried attempt rolled back entirely
                RefreshEnemyForces::dispatch($dungeonroute->id)->afterCommit();
            }

            $this->dungeonRouteChanged($dungeonroute, $beforeModel, $killZone, function (
                array & $beforeAttributes,
                array & $afterAttributes,
            ) use ($beforeEnemyIds, $killZone) {
                $beforeAttributes['enemies'] = $beforeEnemyIds;
                $afterAttributes['enemies']  = $killZone->enemies->pluck('id');
            });

            // The row now holds the real-floor location; echo the location back in the plane the
            // client submitted it in, so the marker it just placed does not jump on its map
            if ($submittedFacadeLatLng !== null) {
                $killZone->setAttribute('lat', $submittedFacadeLatLng->getLat());
                $killZone->setAttribute('lng', $submittedFacadeLatLng->getLng());
                $killZone->setAttribute('floor_id', $submittedFacadeLatLng->getFloor()?->id);
                $killZone->setRelation('floor', $submittedFacadeLatLng->getFloor());
            }

            $orderRevision = $this->readOrderRevision();
            $killZone->setAttribute('order_revision', $orderRevision);
            // Not a column, so it may never be part of a later update of this model
            $killZone->syncOriginalAttribute('order_revision');

            // Submitted enemies and spells always count as a change: they are written again without a comparison
            $isChanged = !$beforeModel->exists
                || $killZone->wasChanged()
                || $enemyIds !== null
                || $spellIds !== null
                || $enemiesSavedByCaller;

            if ($user !== null && $isChanged) {
                // Something's updated; broadcast it
                // afterCommit: collaborators must not be told about a pull that a rollback (or a
                // retried attempt) then took away again - they would render enemies that are not
                // part of it. Runs immediately when no transaction is open.
                $coordinatesService = $this->coordinatesService;
                DB::afterCommit(static function () use ($coordinatesService, $dungeonroute, $user, $killZone, $orderRevision): void {
                    try {
                        broadcast(new KillZoneChangedEvent($coordinatesService, $dungeonroute, $user, $killZone, $orderRevision));
                    } catch (BroadcastException) {
                        // Ignore broadcast failures
                    }
                });
            }
        } else {
            throw new Exception('Unable to save kill zone!');
        }

        return $killZone;
    }

    public function createKillZoneOnce(DungeonRoute $dungeonRoute, array $data, ?User $user, string $creationKey): KillZone
    {
        $cacheKey = sprintf('killzone-creation:%d:%s', $dungeonRoute->id, $creationKey);

        // Locked: the first request may still be running when the client repeats it
        return $this->cacheService->lock(
            sprintf('%s:lock', $cacheKey),
            fn(): KillZone => DB::transaction(function () use ($dungeonRoute, $data, $user, $cacheKey): KillZone {
                $killZoneId = $this->cacheService->get($cacheKey);

                $killZone = $this->saveKillZone($dungeonRoute, [
                    ...$data,
                    // Null when it was deleted since, or when the transaction that created it was rolled back
                    'id' => $killZoneId === null ? null : $dungeonRoute->killZones()->whereKey($killZoneId)->value('id'),
                ], $user);

                // Before the commit: when this fails the kill zone is not stored either, so a repeat cannot double it
                $this->cacheService->set($cacheKey, $killZone->id, self::CREATION_KEY_TTL_SECONDS);

                return $killZone;
            }, 3),
        );
    }

    public function deleteKillZone(DungeonRoute $dungeonRoute, KillZone $killZone, ?User $user): int
    {
        // KillZone::deleting cascades into kill_zone_enemies and kill_zone_spells, and the route's enemy_forces and
        // change log follow - six writes that must land together or not at all
        return DB::transaction(function () use ($killZone, $dungeonRoute, $user): int {
            // Re-read per attempt: Model::delete() flips `exists` to false and that survives a
            // rollback, so a retried attempt would find the instance already "deleted", return
            // null and delete nothing while every other write in here re-ran
            /** @var KillZone|null $freshKillZone */
            $freshKillZone = KillZone::find($killZone->id);

            if ($freshKillZone === null) {
                throw new Exception('Kill zone no longer exists');
            }

            if (!$freshKillZone->delete()) {
                throw new KillZoneDeleteRefusedException('Unable to delete pull');
            }

            if ($user !== null) {
                // afterCommit: collaborators must not be told the pull is gone while it can
                // still come back through a rollback or a retried attempt
                DB::afterCommit(static function () use ($dungeonRoute, $user, $freshKillZone): void {
                    try {
                        broadcast(new KillZoneDeletedEvent($dungeonRoute, $user, $freshKillZone));
                    } catch (BroadcastException) {
                        // Ignore broadcast failures
                    }
                });
            }

            $dungeonRoute->load('killZones');
            $enemyForces = $dungeonRoute->getEnemyForces();

            // Query builder, timestamp included rather than touch(): $dungeonRoute outlives
            // this closure, so on a retry Eloquent would find it clean and write nothing
            $now = Carbon::now();
            DungeonRoute::query()->whereKey($dungeonRoute->id)->update([
                'enemy_forces'       => $enemyForces,
                'updated_at'         => $now,
                'content_updated_at' => $now,
            ]);
            $dungeonRoute->setAttribute('enemy_forces', $enemyForces);

            $this->dungeonRouteChanged($dungeonRoute, $freshKillZone, null);

            return $enemyForces;
        }, 3);
    }
}
