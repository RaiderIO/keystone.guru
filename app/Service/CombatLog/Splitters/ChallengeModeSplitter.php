<?php

namespace App\Service\CombatLog\Splitters;

use App\Models\Dungeon;
use App\Service\CombatLog\CombatLogServiceInterface;
use App\Service\CombatLog\Dtos\ChallengeMode;
use App\Service\CombatLog\Splitters\Logging\ChallengeModeSplitterLoggingInterface;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatLogEntry;
use Wotuu\WowCombatLog\SpecialEvents\ChallengeModeEnd as ChallengeModeEndEvent;
use Wotuu\WowCombatLog\SpecialEvents\ChallengeModeStart as ChallengeModeStartEvent;
use Wotuu\WowCombatLog\SpecialEvents\CombatLogVersion as CombatLogVersionEvent;
use Wotuu\WowCombatLog\SpecialEvents\MapChange as MapChangeEvent;
use Wotuu\WowCombatLog\SpecialEvents\SpecialEvent;
use Wotuu\WowCombatLog\SpecialEvents\ZoneChange as ZoneChangeEvent;

class ChallengeModeSplitter extends CombatLogSplitter
{
    private const MAX_TIMESTAMP_GAP_SECONDS = 10 * 60;

    private const array EVENTS_TO_KEEP = [
        SpecialEvent::SPECIAL_EVENT_COMBAT_LOG_VERSION,
        SpecialEvent::SPECIAL_EVENT_ZONE_CHANGE,
        SpecialEvent::SPECIAL_EVENT_MAP_CHANGE,
        SpecialEvent::SPECIAL_EVENT_CHALLENGE_MODE_START,
        SpecialEvent::SPECIAL_EVENT_CHALLENGE_MODE_END,
    ];

    private readonly ChallengeModeSplitterLoggingInterface $log;
    /** @var Collection<int, string> */
    private Collection $rawEvents;
    private ?CombatLogVersionEvent $lastCombatLogVersionEvent     = null;
    private ?ChallengeModeStartEvent $lastChallengeModeStartEvent = null;
    private ?Dungeon $currentDungeon                              = null;
    private ?ZoneChangeEvent $lastZoneChangeEvent                 = null;
    private ?MapChangeEvent $lastMapChangeEvent                   = null;
    private ?Carbon $lastTimestamp                                = null;
    /** @var Collection<int, ChallengeMode> */
    private Collection $challengeModes;
    /** @var Collection<int, string> */
    private Collection $result;
    private string $filePath    = '';
    private bool $isInWrongZone = false;

    public function __construct(
        private readonly CombatLogServiceInterface $combatLogService,
    ) {
        $log = App::make(ChallengeModeSplitterLoggingInterface::class);
        /** @var ChallengeModeSplitterLoggingInterface $log */
        $this->log = $log;

        $this->result = collect();

        parent::__construct($this->log);
    }

    /**
     * @return Collection<int, string>
     */
    public function splitCombatLog(string $filePath): Collection
    {
        $this->reset();

        $this->filePath = $filePath;

        try {
            // Pass $this->>parseCombatLogEvent as callable
            $this->combatLogService->parseCombatLog(
                $filePath,
                fn(
                    $combatLogVersion,
                    $advancedLoggingEnabled,
                    $rawEvent,
                    $lineNr,
                ) => $this->parseCombatLogEvent($combatLogVersion, $advancedLoggingEnabled, $rawEvent, $lineNr),
            );
        } catch (Throwable $throwable) {
            // A failed split produces no files, not the runs that happened to complete before the failing line
            foreach ($this->result as $resultFilePath) {
                if (file_exists($resultFilePath)) {
                    unlink($resultFilePath);
                }
            }

            throw $throwable;
        }

        // Remove the lineNr context since we stopped parsing lines, don't let the last line linger in the context
        $this->log->removeContext('lineNr');

        $foundChallengeModes = $this->challengeModes->count();
        if ($foundChallengeModes <= 0) {
            $this->log->splitCombatLogNoChallengeModesFound();

            return $this->result;
        }

        if ($this->lastChallengeModeStartEvent !== null) {
            $this->log->splitCombatLogLastRunNotCompleted();
        }

        if ($foundChallengeModes !== $this->result->count()) {
            // The number of challenge modes found does not match the number of challenge modes split from combat log,
            // did they not finish a run? Something else going on perhaps?
            $this->log->splitCombatLogChallengeModeAndResultMismatched();
        }

        return $this->result;
    }

    private function parseCombatLogEvent(
        int    $combatLogVersion,
        bool   $advancedLoggingEnabled,
        string $rawEvent,
        int    $lineNr,
    ): ?BaseEvent {
        $this->log->addContext('lineNr', [
            'combatLogVersion'       => $combatLogVersion,
            'advancedLoggingEnabled' => $advancedLoggingEnabled,
            'rawEvent'               => trim($rawEvent),
            'lineNr'                 => $lineNr,
        ]);

        $combatLogEntry = (new CombatLogEntry($rawEvent));
        $parsedEvent    = $combatLogEntry->parseEvent(self::EVENTS_TO_KEEP, $combatLogVersion);

        if ($parsedEvent instanceof ChallengeModeStartEvent) {
            $this->challengeModes->push($this->combatLogService->createChallengeMode($parsedEvent));
        }

        if ($combatLogEntry->getParsedTimestamp() === null) {
            $this->log->parseCombatLogEventTimestampNotSet();

            return $parsedEvent;
        }

        // If we have started a challenge mode
        if ($this->lastChallengeModeStartEvent instanceof ChallengeModeStartEvent) {
            // If there's too much of a gap between the last entry and the next one, just ditch the run
            if ($this->lastTimestamp instanceof Carbon &&
                ($seconds = (int)$this->lastTimestamp->diffInSeconds($combatLogEntry->getParsedTimestamp(), true)) > self::MAX_TIMESTAMP_GAP_SECONDS) {
                $this->log->parseCombatLogEventTooBigTimestampGap(
                    seconds: $seconds,
                    previousTimestamp: $this->lastTimestamp->toDateTimeString(),
                    timestamp: $combatLogEntry->getParsedTimestamp()->toDateTimeString(),
                );

                // Reset variables
                $this->resetCurrentChallengeMode();

                return $parsedEvent;
            }

            // If the zone changes again, and it matches up, log that we're capturing again and reset the flag
            if ($parsedEvent instanceof ZoneChangeEvent &&
                $parsedEvent->getZoneId() === $this->currentDungeon?->map_id &&
                $this->isInWrongZone) {
                // Reset the flag
                $this->isInWrongZone = false;
                // Capture the zone change though!
                $this->lastZoneChangeEvent = $parsedEvent;

                $this->log->parseCombatLogEventZoneChangeMismatchResolved();
            }

            // Did someone hearth out in the middle of a run?
            if ($this->lastZoneChangeEvent instanceof ZoneChangeEvent &&
                // This is correct - zoneID in the combatlog is mapID in the database/in WCDB stuff
                $this->lastZoneChangeEvent->getZoneId() !== $this->currentDungeon?->map_id) {
                // Don't spam this to death - just log this once
                if (!$this->isInWrongZone) {
                    $this->isInWrongZone = true;

                    $this->log->parseCombatLogEventZoneChangeMismatch(
                        zoneId: $this->lastZoneChangeEvent->getZoneId(),
                        zoneName: $this->lastZoneChangeEvent->getZoneName(),
                        dungeonZoneId: $this->currentDungeon?->zone_id,
                        dungeonName: __($this->currentDungeon->name ?? '', [], 'en_US'),
                    );
                }

                // Return - consume the event, we don't want events from whatever place you hearthed to in our dungeon
                return $parsedEvent;
            }

            // Save ALL events that come through after the challenge mode start event has been given
            $this->rawEvents->push($rawEvent);
            $this->lastTimestamp = $combatLogEntry->getParsedTimestamp();

            // And it's ended
            if ($parsedEvent instanceof ChallengeModeEndEvent) {
                $saveFilePath = $this->generateTargetCombatLogFileName($this->filePath);

                try {
                    $this->combatLogService->saveCombatLogToFile($this->rawEvents, $saveFilePath);

                    // Add the .txt to a .zip
                    $compressedTargetFilePath = $this->combatLogService->compressCombatLog($saveFilePath);
                    $this->result->push($compressedTargetFilePath);

                    // Reset variables
                    $this->resetCurrentChallengeMode();
                } finally {
                    // remove the .txt
                    unlink($saveFilePath);
                }
            }
        } // If we're going to start a challenge mode event
        elseif ($parsedEvent instanceof ChallengeModeStartEvent) {
            $this->log->parseCombatLogEventChallengeModeStartEvent();

            $this->lastChallengeModeStartEvent = $parsedEvent;
            $this->currentDungeon              = Dungeon::where('challenge_mode_id', $parsedEvent->getChallengeModeID())->firstOrFail();

            if ($this->lastCombatLogVersionEvent === null || $this->lastMapChangeEvent === null || $this->lastZoneChangeEvent === null) {
                throw new RuntimeException('Challenge mode started before the combat log version, map change and zone change events');
            }

            $this->rawEvents->push($this->lastCombatLogVersionEvent->getRawEvent());
            $this->rawEvents->push($this->lastMapChangeEvent->getRawEvent());
            $this->rawEvents->push($this->lastZoneChangeEvent->getRawEvent());
            $this->rawEvents->push($rawEvent);
        }

        // Always keep track of these events
        if ($parsedEvent instanceof CombatLogVersionEvent) {
            $this->log->parseCombatLogEventCombatLogVersionEvent();
            $this->lastCombatLogVersionEvent = $parsedEvent;
        } elseif ($parsedEvent instanceof ZoneChangeEvent) {
            $this->log->parseCombatLogEventZoneChangeEvent();
            $this->lastZoneChangeEvent = $parsedEvent;
        } elseif ($parsedEvent instanceof MapChangeEvent) {
            $this->log->parseCombatLogEventMapChangeEvent();
            $this->lastMapChangeEvent = $parsedEvent;
        }

        return $parsedEvent;
    }

    private function resetCurrentChallengeMode(): void
    {
        $this->log->resetCurrentChallengeMode();

        $this->rawEvents                   = collect();
        $this->lastTimestamp               = null;
        $this->lastChallengeModeStartEvent = null;
    }

    private function reset(): void
    {
        $this->log->reset();
        $this->resetCurrentChallengeMode();

        $this->lastCombatLogVersionEvent = null;
        $this->lastZoneChangeEvent       = null;
        $this->lastMapChangeEvent        = null;
        $this->challengeModes            = collect();
        $this->result                    = collect();
    }

    protected function getCombatLogFileName(string $countStr): string
    {
        return sprintf(
            '%s_%d_%s%s',
            pathinfo($this->filePath, PATHINFO_FILENAME),
            $this->lastChallengeModeStartEvent?->getKeystoneLevel(),
            Str::slug($this->lastChallengeModeStartEvent?->getZoneName() ?? ''),
            $countStr,
        );
    }
}
