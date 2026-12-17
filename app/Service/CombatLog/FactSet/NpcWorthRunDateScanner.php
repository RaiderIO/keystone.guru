<?php

namespace App\Service\CombatLog\FactSet;

use App\Logic\CombatLog\CombatLogRunDate;
use App\Service\CombatLog\CombatLogGameVersionResolver;
use App\Service\CombatLog\CombatLogServiceInterface;
use App\Service\CombatLog\Dtos\CombatLogRunContextInterface;
use Illuminate\Support\Carbon;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatLogEntry;
use Wotuu\WowCombatLog\SpecialEvents\ChallengeModeStart;
use Wotuu\WowCombatLog\SpecialEvents\CombatLogVersion as CombatLogVersionEvent;
use Wotuu\WowCombatLog\SpecialEvents\Interfaces\HasCombatLogDungeonContextInterface;
use Wotuu\WowCombatLog\SpecialEvents\RioLogVersion;
use Wotuu\WowCombatLog\SpecialEvents\ZoneChange;

/**
 * When the log says each run of a file was played, for the facts subprocess, whose facts carry no timestamps. It
 * numbers the runs the way the NpcWorth collector does - a new run at every CHALLENGE_MODE_START and whenever the
 * dungeon changes - with the dungeon tracking of CombatLogDataExtractionService, and dates each run by the line that
 * opened it. Only the lines that can open a run are parsed.
 */
final class NpcWorthRunDateScanner
{
    private const array RUN_OPENING_EVENT_NAMES = [
        'COMBAT_LOG_VERSION',
        'RIO_LOG_VERSION',
        'CHALLENGE_MODE_START',
        'ZONE_CHANGE',
    ];

    private ?int $projectId = null;

    private ?int $dungeonId = null;

    private ?int $keyLevel = null;

    private bool $runOpen = false;

    /** @var array<int, Carbon|null> */
    private array $runAtByRunIndex = [];

    public function __construct(
        private readonly CombatLogServiceInterface    $combatLogService,
        private readonly CombatLogGameVersionResolver $gameVersionResolver,
    ) {
    }

    /**
     * @param  string                  $filePath the unzipped combat log
     * @return array<int, Carbon|null> run index => run date
     */
    public function scan(string $filePath, ?CombatLogRunContextInterface $runContext): array
    {
        $this->projectId       = null;
        $this->dungeonId       = null;
        $this->keyLevel        = null;
        $this->runOpen         = false;
        $this->runAtByRunIndex = [];
        if (!is_readable($filePath)) {
            return [];
        }

        $this->combatLogService->parseCombatLog($filePath, function (
            int    $combatLogVersion,
            bool   $advancedLoggingEnabled,
            string $rawEvent,
        ) use ($runContext): ?BaseEvent {
            if (!$advancedLoggingEnabled || !$this->mayOpenARun($rawEvent)) {
                return null;
            }

            $parsedEvent = new CombatLogEntry($rawEvent)->parseEvent([], $combatLogVersion);
            if ($parsedEvent !== null) {
                $this->handle($parsedEvent, $rawEvent, $runContext);
            }

            return $parsedEvent;
        });

        return $this->runAtByRunIndex;
    }

    private function mayOpenARun(string $rawEvent): bool
    {
        foreach (self::RUN_OPENING_EVENT_NAMES as $eventName) {
            if (str_contains($rawEvent, $eventName)) {
                return true;
            }
        }

        return false;
    }

    private function handle(BaseEvent $parsedEvent, string $rawEvent, ?CombatLogRunContextInterface $runContext): void
    {
        if ($parsedEvent instanceof CombatLogVersionEvent || $parsedEvent instanceof RioLogVersion) {
            $this->projectId = $parsedEvent->getProjectID();
        }

        if ($parsedEvent instanceof HasCombatLogDungeonContextInterface) {
            $dungeon  = $this->gameVersionResolver->findDungeon('challenge_mode_id', $parsedEvent->getChallengeModeID(), $this->projectId);
            $keyLevel = $parsedEvent->getKeyLevel() ?? $runContext?->getKeyLevel();
            if ($dungeon !== null && ($keyLevel !== null || $this->dungeonId !== $dungeon->id)) {
                $this->setDungeon($dungeon->id, $keyLevel);
            }
        } elseif ($parsedEvent instanceof ZoneChange && $this->keyLevel === null) {
            $dungeon = $this->gameVersionResolver->findDungeon('map_id', $parsedEvent->getZoneId(), $this->projectId);
            if ($dungeon !== null) {
                $this->setDungeon($dungeon->id, null);
            }
        }

        if ($parsedEvent instanceof ChallengeModeStart) {
            $this->runOpen = false;
        }

        if ($this->dungeonId !== null && !$this->runOpen) {
            $this->runAtByRunIndex[] = CombatLogRunDate::fromLine($rawEvent);
            $this->runOpen           = true;
        }
    }

    private function setDungeon(int $dungeonId, ?int $keyLevel): void
    {
        if ($this->dungeonId !== $dungeonId) {
            $this->runOpen = false;
        }

        $this->dungeonId = $dungeonId;
        $this->keyLevel  = $keyLevel;
    }
}
