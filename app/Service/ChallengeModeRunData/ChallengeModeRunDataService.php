<?php

namespace App\Service\ChallengeModeRunData;

use App\Dto\Request\CombatLog\Route\CombatLogRouteRequestDto;
use App\Models\CombatLog\ChallengeModeRunData;
use App\Models\CombatLog\CombatLogEvent;
use App\Models\Dungeon;
use App\Repositories\Interfaces\CombatLog\ChallengeModeRunDataRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\CombatLogEventRepositoryInterface;
use App\Service\ChallengeModeRunData\Logging\ChallengeModeRunDataServiceLoggingInterface;
use App\Service\CombatLog\CombatLogRouteDungeonRouteServiceInterface;
use Illuminate\Support\Collection;

class ChallengeModeRunDataService implements ChallengeModeRunDataServiceInterface
{
    /** @var Collection<int, Dungeon> */
    private Collection $dungeonCache;

    public function __construct(
        private readonly CombatLogRouteDungeonRouteServiceInterface  $createRouteDungeonRouteService,
        private readonly CombatLogEventRepositoryInterface           $combatLogEventRepository,
        private readonly ChallengeModeRunDataRepositoryInterface     $challengeModeRunDataRepository,
        private readonly ChallengeModeRunDataServiceLoggingInterface $log,
    ) {
        $this->dungeonCache = collect();
    }

    public function convert(bool $force = false, ?callable $onProcess = null): bool
    {
        $result = true;

        try {
            $this->log->convertStart();

            $this->challengeModeRunDataRepository->chunkForConversion($force, 100, function (Collection $rows) use (&$result, $onProcess) {
                /** @var Collection<int, ChallengeModeRunData> $rows */
                // Stop if there was an error
                if (!$result) {
                    return false;
                }

                foreach ($rows as $row) {
                    $result = $result && $this->convertChallengeModeRunData($row);

                    if ($onProcess !== null) {
                        $onProcess($row);
                    }
                }

                return true;
            });
        } finally {
            $this->log->convertEnd();
        }

        return $result;
    }

    public function convertChallengeModeRunData(ChallengeModeRunData $challengeModeRunData): bool
    {
        $combatLogEventsAttributes = collect();

        try {
            $this->log->convertChallengeModeRunDataStart(challengeModeRunDataId: $challengeModeRunData->id);

            $decoded = json_decode((string)$challengeModeRunData->post_body, true);

            if (!isset($decoded['challengeMode']['challengeModeId'])) {
                $decoded['challengeMode']['challengeModeId'] = $this->getDungeonFromMapId($decoded['challengeMode']['mapId'])?->challenge_mode_id;
            }

            if ($decoded['challengeMode']['challengeModeId'] === null) {
                $this->log->convertChallengeModeRunDataNoChallengeModeIdSet();

                return true;
            }

            $combatLogEvents = $this->createRouteDungeonRouteService->convertCombatLogRouteToCombatLogEvents(
                CombatLogRouteRequestDto::createFromArray($decoded),
            );

            $attributes = [];
            foreach ($combatLogEvents as $combatLogEvent) {
                $attributes[] = $combatLogEvent->getAttributes();
            }

            $result = $this->combatLogEventRepository->insert($attributes)
                && $challengeModeRunData->update(['processed' => true]);
        } finally {
            $this->log->convertChallengeModeRunDataEnd(count: $combatLogEventsAttributes->count());
        }

        return $result;
    }

    public function insertAllToOpensearch(int $count = 1000, ?callable $onProcess = null): bool
    {
        $result = true;

        $this->combatLogEventRepository->chunkAll($count, function (Collection $combatLogEvents) use (&$result, $onProcess, $count) {
            /** @var Collection<int, CombatLogEvent> $combatLogEvents */
            $result = $this->insertToOpensearch($combatLogEvents, $count, $onProcess);
        });

        return $result;
    }

    /**
     * @param Collection<int, CombatLogEvent> $combatLogEvents
     */
    public function insertToOpensearch(
        Collection $combatLogEvents,
        int        $count = 1000,
        ?callable  $onProcess = null,
    ): bool {
        $ids = $combatLogEvents->pluck('id')->toArray();

        if ($onProcess !== null) {
            $onProcess($ids);
        }

        return CombatLogEvent::opensearch()
            ->documents()
            ->create($ids, null, $count);
    }

    public function getDungeonFromMapId(int $mapId): ?Dungeon
    {
        if ($this->dungeonCache->isEmpty()) {
            $this->dungeonCache = Dungeon::all()->keyBy('map_id');
        }

        return $this->dungeonCache->get($mapId);
    }
}
