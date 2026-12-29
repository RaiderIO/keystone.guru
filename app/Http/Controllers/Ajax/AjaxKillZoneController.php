<?php

namespace App\Http\Controllers\Ajax;

use App\Events\Models\KillZone\KillZoneDeletedEvent;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ChangesDungeonRoute;
use App\Http\Requests\KillZone\AjaxKillZoneFormRequest;
use App\Http\Requests\KillZone\AjaxKillZoneMassFormRequest;
use App\Http\Requests\KillZone\APIDeleteAllFormRequest;
use App\Http\Requests\KillZone\KillZoneDeleteFormRequest;
use App\Http\Requests\KillZone\KillZonePathsFormRequest;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\KillZone\KillZone;
use App\Models\KillZone\KillZoneEnemy;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\User;
use App\Service\KillZone\KillZoneServiceInterface;
use App\Service\KillZonePath\KillZonePathServiceInterface;
use App\Service\View\RequestViewContextInterface;
use Exception;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AjaxKillZoneController extends Controller
{
    use ChangesDungeonRoute;

    /**
     * @return list<array{points: list<array{lat: float, lng: float, floor_id: int|null}>, transport: bool, from_kill_zone_id: int|null, to_kill_zone_id: int}>
     */
    private function getKillZonePaths(
        KillZonePathServiceInterface $killZonePathService,
        RequestViewContextInterface  $requestViewContext,
        DungeonRoute                 $dungeonRoute,
    ): array {
        $useFacade = $dungeonRoute->getMappingVersionOrFail()->facade_enabled &&
            app(RequestViewContextInterface::class)->getMapFacadeStyle() === MapFacadeStyle::Facade;

        return $killZonePathService->calculateForRoute(
            $dungeonRoute,
            $useFacade,
            $requestViewContext->shouldFollowKillZonePathWalkGraph(),
            $requestViewContext->shouldKillZonePathAvoidAggro(),
        );
    }

    /**
     * The paths for the response of a write that has already committed and broadcast. Computing them is cosmetic, so a
     * failure must not make the client believe the write failed and retry it - an id-less retry creates a duplicate.
     *
     * @return list<array{points: list<array{lat: float, lng: float, floor_id: int|null}>, transport: bool, from_kill_zone_id: int|null, to_kill_zone_id: int}>
     */
    private function getKillZonePathsAfterTheWrite(
        KillZonePathServiceInterface $killZonePathService,
        RequestViewContextInterface  $requestViewContext,
        DungeonRoute                 $dungeonRoute,
    ): array {
        try {
            // Outside the transaction: this only reads, and holding row locks on kill_zones/kill_zone_enemies/
            // dungeon_routes while it walks the route's floors and floor unions would widen the lock window the
            // transaction retries exist to absorb
            return $this->getKillZonePaths($killZonePathService, $requestViewContext, $dungeonRoute);
        } catch (Exception $exception) {
            report($exception);

            return [];
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function paths(
        KillZonePathsFormRequest     $request,
        KillZonePathServiceInterface $killZonePathService,
        RequestViewContextInterface  $requestViewContext,
        DungeonRoute                 $dungeonRoute,
    ): array {
        return [
            'killzone_paths' => $this->getKillZonePaths($killZonePathService, $requestViewContext, $dungeonRoute),
        ];
    }

    /**
     * @throws \Exception
     */
    public function store(
        KillZoneServiceInterface     $killZoneService,
        KillZonePathServiceInterface $killZonePathService,
        RequestViewContextInterface  $requestViewContext,
        AjaxKillZoneFormRequest      $request,
        DungeonRoute                 $dungeonRoute,
        ?KillZone                    $killZone = null,
    ): KillZone {
        $data = $request->validated();
        // Make sure that if we're unsetting all enemies from the killzone, it's handled differently
        // than mass-updating and not wanting to update the enemies at all
        if (!isset($data['enemies'])) {
            $data['enemies'] = [];
        }

        if (!isset($data['spells'])) {
            $data['spells'] = [];
        }

        $data['id'] = $killZone?->id ?? null; // @phpstan-ignore nullsafe.neverNull

        // The pull's enemies and spells are written as a delete followed by an insert, so a failure in between
        // must roll the delete back. Retried because `kill_zone_enemies` is one of the most contended tables.
        $user   = $request->user();
        $result = DB::transaction(fn(): KillZone => $killZoneService->saveKillZone(
            $dungeonRoute,
            $data,
            $user,
        ), 3);

        $result->setAttribute('killzone_paths', $this->getKillZonePathsAfterTheWrite($killZonePathService, $requestViewContext, $dungeonRoute));

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function storeAll(
        KillZoneServiceInterface     $killZoneService,
        KillZonePathServiceInterface $killZonePathService,
        RequestViewContextInterface  $requestViewContext,
        AjaxKillZoneMassFormRequest  $request,
        DungeonRoute                 $dungeonRoute,
    ): array {
        $validated = $request->validated();
        $user      = $request->user();

        // The id each submitted entry was saved to, in submission order - the only way a caller can
        // learn the id of an entry it submitted without one. Null for an entry that was deleted in the meantime
        $killZoneIds = [];
        // KillZone::$order_revision of each entry, in the same order
        $orderRevisions = [];

        // Before the transaction: a plain read inside it would fix what the transaction sees before it has the locks
        $submittedKillZoneIds = array_filter(array_column($validated['killzones'] ?? [], 'id'));
        $existingKillZoneIds  = $submittedKillZoneIds === [] ? [] : KillZone::query()
            ->where('dungeon_route_id', $dungeonRoute->id)
            ->whereIn('id', $submittedKillZoneIds)
            ->pluck('id')
            ->all();

        // One transaction for the whole batch, not one per pull: the bulk enemy delete at the bottom spans every
        // pull in the request, and a failure before the matching insert must not empty them. Retried because
        // `kill_zone_enemies` is one of the most contended tables.
        $enemyForces = DB::transaction(function () use (
            $killZoneService,
            $dungeonRoute,
            $validated,
            $user,
            $existingKillZoneIds,
            &$killZoneIds,
            &$orderRevisions,
        ): int {
            // Before anything else is read: a pull is then either gone for this whole transaction, or cannot be deleted
            // until it commits. The enemy forces at the bottom would still count a pull that is deleted in between
            $lockedKillZoneIds = $existingKillZoneIds === [] ? [] : KillZone::query()
                ->whereIn('id', $existingKillZoneIds)
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            // Update killzones, keyed by the submitted entry's position so the enemy phase
            // below can pair each entry with the row it was actually saved to - an entry that
            // names no id at all is created under a database-assigned one
            /** @var Collection<int|string, KillZone> $killZones */
            $killZones = new Collection();
            // The enemy phase replaces the enemies of every pull in the batch as soon as one entry has any
            $savesEnemies = array_filter(array_column($validated['killzones'] ?? [], 'enemies')) !== [];
            foreach ($validated['killzones'] ?? [] as $index => $killZoneData) {
                // Deleted in the meantime: the other pulls of the batch are still saved
                if (isset($killZoneData['id']) && !in_array((int)$killZoneData['id'], $lockedKillZoneIds, true)) {
                    continue;
                }

                // Unset the enemies since we're quicker to update that in bulk here
                $kzDataWithoutEnemies = $killZoneData;
                unset($kzDataWithoutEnemies['enemies']);

                // Do not save the enemy forces - we save it one time down below
                $killZones->put(
                    $index,
                    $killZoneService->saveKillZone(
                        $dungeonRoute,
                        $kzDataWithoutEnemies,
                        $user,
                        false,
                        $savesEnemies,
                    ),
                );
            }

            // Save enemy data at once and not one by one - it's slow
            $killZoneEnemies = [];
            $enemies         = $dungeonRoute->getMappingVersionOrFail()->enemies->keyBy('id');
            $validEnemyIds   = $enemies->pluck('id')->toArray();

            $killZoneIds = array_map(
                static fn(int|string $index): ?int => $killZones->get($index)?->id,
                array_keys($validated['killzones'] ?? []),
            );
            $orderRevisions = array_map(
                static fn(int|string $index): ?int => $killZones->get($index)?->order_revision,
                array_keys($validated['killzones'] ?? []),
            );

            // Insert new enemies based on what was sent
            foreach ($validated['killzones'] ?? [] as $index => $killZoneData) {
                /** @var KillZone|null $savedKillZone */
                $savedKillZone = $killZones->get($index);
                if ($savedKillZone !== null && isset($killZoneData['enemies'])) {
                    $killZoneId = $savedKillZone->id;

                    // Filter enemies - only allow those who are actually on the allowed floors (don't couple to enemies in other dungeons)
                    $killZoneDataEnemies = array_filter($killZoneData['enemies'], static fn(
                        $item,
                    ) => in_array($item, $validEnemyIds));

                    // Assign kill zone to each passed enemy
                    foreach ($killZoneDataEnemies as $killZoneDataEnemyId) {
                        $enemy = $enemies->get($killZoneDataEnemyId);
                        if ($enemy === null) {
                            continue;
                        }

                        $killZoneEnemies[] = [
                            'kill_zone_id' => $killZoneId,
                            'npc_id'       => $enemy->mdt_npc_id ?? $enemy->npc_id,
                            'mdt_id'       => $enemy->mdt_id,
                            'enemy_id'     => $enemy->id,
                        ];
                    }
                }
            }

            // May be empty if the user did not send any enemies
            if ($killZoneEnemies !== []) {
                // Delete existing enemies
                KillZoneEnemy::whereIn('kill_zone_id', $killZones->pluck('id')->toArray())->delete();
                // Save all new enemies at once
                KillZoneEnemy::insert($killZoneEnemies);
            }

            $enemyForces = $dungeonRoute->getEnemyForces();

            // Written through the query builder, and the timestamp with it rather than via touch(): $dungeonRoute
            // outlives this closure, so on a retry Eloquent would find the instance clean after the rolled-back
            // first attempt and issue no SQL at all
            $now = Carbon::now();
            DungeonRoute::query()->whereKey($dungeonRoute->id)->update([
                'updated_at'         => $now,
                'content_updated_at' => $now,
                // Counted from what this transaction saw when it started, so without a pull that was added since. Only
                // a save that changes enemies may replace the total
                ...($killZoneEnemies !== [] ? ['enemy_forces' => $enemyForces] : []),
            ]);
            DungeonRoute::dropCaches($dungeonRoute->id);

            return $enemyForces;
        }, 3);

        // Reflect the committed state on the in-memory instance for the response
        $dungeonRoute->setAttribute('enemy_forces', $enemyForces);

        return [
            'enemy_forces'             => $enemyForces,
            'killzone_ids'             => $killZoneIds,
            'killzone_order_revisions' => $orderRevisions,
            'killzone_paths'           => $this->getKillZonePathsAfterTheWrite($killZonePathService, $requestViewContext, $dungeonRoute),
        ];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws \Exception
     */
    public function delete(
        KillZoneServiceInterface     $killZoneService,
        KillZonePathServiceInterface $killZonePathService,
        RequestViewContextInterface  $requestViewContext,
        KillZoneDeleteFormRequest    $request,
        DungeonRoute                 $dungeonRoute,
        KillZone                     $killZone,
    ): array {
        $enemyForces = $killZoneService->deleteKillZone($dungeonRoute, $killZone, $request->user());

        return [
            'enemy_forces'   => $enemyForces,
            'killzone_count' => $dungeonRoute->killZones()->count(),
            'killzone_paths' => $this->getKillZonePathsAfterTheWrite($killZonePathService, $requestViewContext, $dungeonRoute),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteAll(
        KillZonePathServiceInterface $killZonePathService,
        RequestViewContextInterface  $requestViewContext,
        APIDeleteAllFormRequest      $request,
        DungeonRoute                 $dungeonRoute,
    ): array {
        // Clearing a route is six writes per pull plus the route itself; a failure part-way through must not leave
        // it half-cleared, as the client cannot tell how far it got
        DB::transaction(function () use ($dungeonRoute, $request): void {
            // Queried rather than read off $dungeonRoute's relation: Model::delete() flips `exists` to false and that
            // survives a rollback, so a retried attempt would iterate the same already-"deleted" instances, delete
            // nothing, and still report the route as cleared.
            // Locked: a plain read also returns a pull that another request is deleting, whose delete would then be
            // logged and broadcast twice
            $killZones = KillZone::query()
                ->where('dungeon_route_id', $dungeonRoute->id)
                ->lockForUpdate()
                ->get();

            // Deleted one at a time - a mass delete on the relation skips KillZone::deleting, which
            // is what cleans up the kill zone's enemies and spells
            foreach ($killZones as $killZone) {
                $killZone->delete();
            }

            $user = $request->user();
            if ($user instanceof User) {
                foreach ($killZones as $killZone) {
                    $this->dungeonRouteChanged($dungeonRoute, $killZone, null);
                }

                // afterCommit: collaborators must not be told the route was cleared while a
                // rollback or a retried attempt can still put every pull back
                DB::afterCommit(static function () use ($dungeonRoute, $user, $killZones): void {
                    foreach ($killZones as $killZone) {
                        try {
                            broadcast(new KillZoneDeletedEvent($dungeonRoute, $user, $killZone));
                        } catch (BroadcastException) {
                            // Ignore broadcast failures
                        }
                    }
                });
            }

            $dungeonRoute->load('killZones');

            // Query builder, timestamp included rather than touch(): $dungeonRoute outlives this closure, so on a
            // retry Eloquent would find it clean and write nothing
            $now = Carbon::now();
            DungeonRoute::query()->whereKey($dungeonRoute->id)->update([
                'enemy_forces'       => 0,
                'updated_at'         => $now,
                'content_updated_at' => $now,
            ]);
            $dungeonRoute->setAttribute('enemy_forces', 0);
            DungeonRoute::dropCaches($dungeonRoute->id);
        }, 3);

        return [
            'enemy_forces'   => 0,
            'killzone_paths' => $this->getKillZonePathsAfterTheWrite($killZonePathService, $requestViewContext, $dungeonRoute),
        ];
    }
}
