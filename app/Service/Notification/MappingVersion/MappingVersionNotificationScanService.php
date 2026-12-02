<?php

namespace App\Service\Notification\MappingVersion;

use App\Models\Dungeon;
use App\Models\Mapping\MappingVersion;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Models\Notification\NotificationScanState;
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\Mapping\MappingVersionRepositoryInterface;
use App\Repositories\Interfaces\Notification\NotificationMessageRepositoryInterface;
use App\Repositories\Interfaces\Notification\NotificationScanStateRepositoryInterface;
use App\Service\Notification\MappingVersion\Dtos\MappingVersionScanResult;
use App\Service\Notification\MappingVersion\Enums\MappingVersionScanStatus;
use App\Service\Notification\NotificationServiceInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class MappingVersionNotificationScanService implements MappingVersionNotificationScanServiceInterface
{
    public const string SCAN_STATE_KEY = 'mapping_versions';

    /**
     * How long the newest mapping version id has to stay the same before the rows up to it are
     * announced. The seeder's rows carry the created_at of wherever they were first made, so the
     * age of a row says nothing about when it arrived here; only the scan's own observation does.
     */
    public const int SETTLE_MINUTES = 10;

    /** For how long after it was sent a new-dungeon announcement takes on further new dungeons. */
    public const int NEW_DUNGEON_MERGE_WINDOW_HOURS = 6;

    public function __construct(
        private readonly NotificationScanStateRepositoryInterface $notificationScanStateRepository,
        private readonly MappingVersionRepositoryInterface        $mappingVersionRepository,
        private readonly DungeonRepositoryInterface               $dungeonRepository,
        private readonly DungeonRouteRepositoryInterface          $dungeonRouteRepository,
        private readonly NotificationMessageRepositoryInterface   $notificationMessageRepository,
        private readonly NotificationServiceInterface             $notificationService,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function scan(Carbon $now): MappingVersionScanResult
    {
        $state = $this->notificationScanStateRepository->findOrCreateByKey(self::SCAN_STATE_KEY);
        $maxId = $this->mappingVersionRepository->getMaxId();

        if ($state->last_seen_id === null) {
            $this->saveState($state, $maxId, null, null, $now);

            return new MappingVersionScanResult(MappingVersionScanStatus::Initialised);
        }

        $lastSeenId = $state->last_seen_id;

        if ($maxId === null || $maxId <= $lastSeenId) {
            $this->saveState($state, $lastSeenId, null, null, $now);

            return new MappingVersionScanResult(MappingVersionScanStatus::NothingNew);
        }

        if ($state->observed_max_id !== $maxId || $state->observed_at === null) {
            $this->saveState($state, $lastSeenId, $maxId, $now, $now);

            return new MappingVersionScanResult(MappingVersionScanStatus::Settling);
        }

        if ($state->observed_at->greaterThan($now->copy()->subMinutes(self::SETTLE_MINUTES))) {
            $this->saveState($state, $lastSeenId, $maxId, $state->observed_at, $now);

            return new MappingVersionScanResult(MappingVersionScanStatus::Settling);
        }

        $result = $this->announce($this->mappingVersionRepository->getInIdRange($lastSeenId, $maxId), $lastSeenId, $now);

        // Only once everything above went out: a failure halfway leaves the watermark where it was,
        // and the re-run is kept from repeating itself by the dedupe keys and the announced-ids check
        $this->saveState($state, $maxId, null, null, $now);

        return $result;
    }

    /**
     * @param Collection<int, MappingVersion> $mappingVersions
     */
    private function announce(Collection $mappingVersions, int $lastSeenId, Carbon $now): MappingVersionScanResult
    {
        $dungeonIds = $mappingVersions->pluck('dungeon_id')->unique()->values()->all();

        $knownGameVersionIdsByDungeonId = $this->mappingVersionRepository->getGameVersionIdsByDungeonIdUpToId($dungeonIds, $lastSeenId);

        $upgradableDungeonIds         = [];
        $newDungeonIdsByGameVersionId = [];

        /** @var Collection<int, MappingVersion> $pairMappingVersions */
        foreach ($mappingVersions->groupBy(static fn(MappingVersion $mappingVersion): string => sprintf(
            '%d:%d',
            $mappingVersion->dungeon_id,
            $mappingVersion->game_version_id,
        )) as $pairMappingVersions) {
            /** @var MappingVersion $newestMappingVersion */
            $newestMappingVersion = $pairMappingVersions->sortByDesc('version')->first();

            if (in_array($newestMappingVersion->game_version_id, $knownGameVersionIdsByDungeonId[$newestMappingVersion->dungeon_id] ?? [], true)) {
                if ($this->notifyUpgradable($newestMappingVersion)) {
                    $upgradableDungeonIds[] = $newestMappingVersion->dungeon_id;
                }
            } else {
                $newDungeonIdsByGameVersionId[$newestMappingVersion->game_version_id][] = $newestMappingVersion->dungeon_id;
            }
        }

        $newDungeonIds = [];
        foreach ($newDungeonIdsByGameVersionId as $gameVersionId => $gameVersionDungeonIds) {
            $newDungeonIds = [...$newDungeonIds, ...$this->announceNewDungeons($gameVersionId, $gameVersionDungeonIds, $now)];
        }

        return new MappingVersionScanResult(MappingVersionScanStatus::Processed, $upgradableDungeonIds, $newDungeonIds);
    }

    /**
     * Tells the owners of routes on an older mapping version of this dungeon that they can upgrade.
     * Returns false when nobody has such a route.
     */
    private function notifyUpgradable(MappingVersion $mappingVersion): bool
    {
        $authorIds = $this->dungeonRouteRepository->getAuthorIdsOnOlderMappingVersion(
            $mappingVersion->dungeon_id,
            $mappingVersion->game_version_id,
            $mappingVersion->version,
        );

        if ($authorIds === []) {
            return false;
        }

        $this->notificationService->notifyUsers(
            $authorIds,
            NotificationType::MappingVersionUpgradable,
            [
                'dungeon_id'      => $mappingVersion->dungeon_id,
                'game_version_id' => $mappingVersion->game_version_id,
                'version'         => $mappingVersion->version,
            ],
            route('profile.routes'),
            sprintf(
                'mapping_version_upgradable:%d:%d:%d',
                $mappingVersion->dungeon_id,
                $mappingVersion->game_version_id,
                $mappingVersion->version,
            ),
        );

        return true;
    }

    /**
     * Announces the dungeons to everyone on this game version: appended to the announcement still
     * inside its merge window, or as a new one. A dungeon any earlier announcement already named is
     * left out, which keeps a re-run from announcing it twice.
     *
     * @param  array<int, int> $dungeonIds
     * @return array<int, int> The dungeons that were announced.
     */
    private function announceNewDungeons(int $gameVersionId, array $dungeonIds, Carbon $now): array
    {
        $existingAnnouncements = $this->notificationMessageRepository->getGlobalsOfTypeForGameVersion(NotificationType::NewDungeon, $gameVersionId);

        $announcedDungeonIds = $existingAnnouncements
            ->flatMap(static fn(NotificationMessage $message): array => array_map('intval', $message->params['dungeon_ids'] ?? []))
            ->all();

        $dungeonIds = $this->dungeonRepository->getByIds($dungeonIds)
            ->filter(static fn(Dungeon $dungeon): bool => $dungeon->active && !in_array($dungeon->id, $announcedDungeonIds, true))
            ->map(static fn(Dungeon $dungeon): int => $dungeon->id)
            ->sort()
            ->values()
            ->all();

        if ($dungeonIds === []) {
            return [];
        }

        $mergeWindowStart = $now->copy()->subHours(self::NEW_DUNGEON_MERGE_WINDOW_HOURS);

        /** @var NotificationMessage|null $openAnnouncement */
        $openAnnouncement = $existingAnnouncements->first(
            static fn(NotificationMessage $message): bool => !$message->isExpired() && $message->created_at->greaterThanOrEqualTo($mergeWindowStart),
        );

        if ($openAnnouncement !== null) {
            $this->notificationMessageRepository->update($openAnnouncement, [
                'params' => ['dungeon_ids' => [...array_map('intval', $openAnnouncement->params['dungeon_ids'] ?? []), ...$dungeonIds]],
            ]);
        } else {
            $this->notificationService->notifyEveryone(
                NotificationType::NewDungeon,
                ['dungeon_ids' => $dungeonIds],
                $gameVersionId,
                route('dungeon.explore'),
            );
        }

        return $dungeonIds;
    }

    private function saveState(NotificationScanState $state, ?int $lastSeenId, ?int $observedMaxId, ?Carbon $observedAt, Carbon $now): void
    {
        $this->notificationScanStateRepository->update($state, [
            'last_seen_id'    => $lastSeenId,
            'observed_max_id' => $observedMaxId,
            'observed_at'     => $observedAt,
            'last_run_at'     => $now,
        ]);
    }
}
