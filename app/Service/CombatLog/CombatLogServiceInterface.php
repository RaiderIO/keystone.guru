<?php

namespace App\Service\CombatLog;

use App\Logic\Structs\MapBounds;
use App\Models\Dungeon;
use App\Service\CombatLog\Dtos\ChallengeMode;
use App\Service\CombatLog\Exceptions\CombatLogParseException;
use App\Service\CombatLog\Exceptions\DungeonNotSupportedException;
use App\Service\CombatLog\ResultEvents\BaseResultEvent;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Throwable;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\SpecialEvents\ChallengeModeStart as ChallengeModeStartEvent;

interface CombatLogServiceInterface
{
    /**
     * @return Collection<int, BaseEvent>
     */
    public function parseCombatLogToEvents(string $filePath): Collection;

    /**
     * Parse a combat log line by line and call $callable for every parsed event.
     *
     * @param callable(BaseEvent, int): void                $callable         Gets the event and its line number
     * @param (callable(string, int, Throwable): void)|null $onUnparsableLine When given, a line that cannot be parsed is
     *                                                                        handed to it (trimmed, with its line number
     *                                                                        and the parse failure) and skipped instead of
     *                                                                        aborting the parse
     */
    public function parseCombatLogStreaming(string $filePath, callable $callable, ?callable $onUnparsableLine = null): void;

    /**
     * @return Collection<int, ChallengeMode>
     */
    public function getChallengeModes(string $filePath): Collection;

    /**
     * @throws DungeonNotSupportedException When no dungeon carries the event's challenge mode id
     */
    public function createChallengeMode(ChallengeModeStartEvent $challengeModeStartEvent): ChallengeMode;

    /**
     * @return int The number of lines parseCombatLog() would hand to its callback for this file
     */
    public function countCombatLogLines(string $filePath): int;

    /**
     * @return Collection<int, string>
     */
    public function getUiMapIds(string $filePath): Collection;

    public function getBoundsFromEvents(string $filePath, Dungeon $dungeon): MapBounds;

    /**
     * @return Collection<int, BaseResultEvent>
     */
    public function getResultEventsForChallengeMode(string $combatLogFilePath): Collection;

    /**
     * @return Collection<int, BaseResultEvent>
     */
    public function getResultEventsForDungeonOrRaid(string $combatLogFilePath): Collection;

    /**
     * Calls the callback with the path of a readable combat log: the file itself, or for a .zip the log unpacked into a
     * temporary directory of its own. That directory is gone once the callback returns or throws, so read the file
     * inside the callback only.
     *
     * @template TReturn
     *
     * @param  callable(string): TReturn $callback
     * @return TReturn
     *
     * @throws InvalidArgumentException when the .zip cannot be read or holds no file
     */
    public function withExtractedCombatLog(string $filePath, callable $callback): mixed;

    public function compressCombatLog(string $filePathToTxt): string;

    /**
     * Iterates over a combat log and calls the callback for each event.
     */
    public function parseCombatLog(string $filePath, callable $callback): void;

    /**
     * Reports every unregistered combat log version a COMBAT_LOG_VERSION or RIO_LOG_VERSION line in the file names,
     * advanced logging on or off, without parsing any other line.
     *
     * @throws CombatLogParseException when such a line does not parse
     */
    public function reportUnregisteredCombatLogVersions(string $filePath): void;

    /**
     * @param Collection<int, string> $rawEvents
     */
    public function saveCombatLogToFile(Collection $rawEvents, string $filePath): bool;
}
