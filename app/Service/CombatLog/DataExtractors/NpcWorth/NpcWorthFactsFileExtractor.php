<?php

namespace App\Service\CombatLog\DataExtractors\NpcWorth;

use App\Service\CombatLog\Filters\UnitDefeatedFilter;
use Exception;
use InvalidArgumentException;
use RuntimeException;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatLogEntry;
use Wotuu\WowCombatLog\CombatLogVersion;
use Wotuu\WowCombatLog\SpecialEvents\Interfaces\HasCombatLogDungeonContextInterface;
use Wotuu\WowCombatLog\SpecialEvents\Interfaces\HasCombatLogVersionInterface;
use Wotuu\WowCombatLog\SpecialEvents\ZoneChange;

/**
 * The NpcWorth facts of one uncompressed combat log file, from reference data alone. Reads the lines the way
 * {@see \App\Service\CombatLog\CombatLogService::parseCombatLog()} and
 * {@see \App\Service\CombatLog\CombatLogDataExtractionService::extractData()} do, and follows the dungeon the way
 * the latter's extractDungeon() does, by id instead of by model.
 */
final readonly class NpcWorthFactsFileExtractor
{
    public function __construct(private NpcWorthFactsReference $reference)
    {
    }

    /**
     * @param int|null       $runKeyLevel the key level of the run context, for a log whose header has none
     * @param list<int>|null $runAffixIds the affixes of the run context, for a log whose header has none
     *
     * @throws RuntimeException when a line does not parse, or names a challenge mode the reference does not know
     */
    public function extract(string $filePath, ?int $runKeyLevel = null, ?array $runAffixIds = null): NpcWorthFacts
    {
        $handle = fopen($filePath, 'r');
        if ($handle === false) {
            throw new InvalidArgumentException(sprintf('Unable to read file %s', $filePath));
        }

        $collector = new NpcWorthFactsCollector(
            new UnitDefeatedFilter($this->reference->encounterNpcIds, $this->reference->defeatedPercentages, $this->reference->charmSpellIds),
            $this->reference->blockedSpellIds,
        );

        $combatLogVersion         = CombatLogVersion::getLatestRetail();
        $isAdvancedLoggingEnabled = true;
        $context                  = null;
        $lineNr                   = 0;

        try {
            while (($rawEvent = fgets($handle)) !== false) {
                $lineNr++;
                if (!$isAdvancedLoggingEnabled) {
                    continue;
                }

                $combatLogEntry = new CombatLogEntry($rawEvent);
                $parsedEvent    = $combatLogEntry->parseEvent([], $combatLogVersion);
                if ($parsedEvent === null || $combatLogEntry->getParsedTimestamp() === null) {
                    continue;
                }

                if ($parsedEvent instanceof HasCombatLogVersionInterface) {
                    $combatLogVersion         = $parsedEvent->getVersionLong();
                    $isAdvancedLoggingEnabled = $parsedEvent->isAdvancedLogEnabled();
                }

                $context = $this->extractContext($context, $parsedEvent, $runKeyLevel, $runAffixIds) ?? $context;
                if ($context !== null) {
                    $collector->extract($context, $parsedEvent);
                }
            }
        } catch (Exception $exception) {
            throw new RuntimeException(sprintf('Line %d: %s', $lineNr, $exception->getMessage()), 0, $exception);
        } finally {
            fclose($handle);
        }

        return $collector->finish();
    }

    /**
     * @param list<int>|null $runAffixIds
     */
    private function extractContext(
        ?NpcWorthContext $context,
        BaseEvent        $parsedEvent,
        ?int             $runKeyLevel,
        ?array           $runAffixIds,
    ): ?NpcWorthContext {
        if ($parsedEvent instanceof HasCombatLogDungeonContextInterface) {
            $dungeonId = $this->reference->dungeonIdsByChallengeModeId[$parsedEvent->getChallengeModeID()] ?? null;
            if ($dungeonId === null) {
                throw new RuntimeException(sprintf('No dungeon for challenge mode %d', $parsedEvent->getChallengeModeID()));
            }

            $keyLevel = $parsedEvent->getKeyLevel() ?? $runKeyLevel;
            $affixIds = $parsedEvent->getAffixIDs() ?? $runAffixIds;

            if ($keyLevel === null && $context?->dungeonId === $dungeonId) {
                return $context;
            }

            return new NpcWorthContext($dungeonId, $keyLevel, $affixIds === null ? null : array_values(array_map(intval(...), $affixIds)));
        }

        if ($parsedEvent instanceof ZoneChange && $context?->keyLevel === null) {
            $dungeonId = $this->reference->dungeonIdsByMapId[$parsedEvent->getZoneId()] ?? null;

            return $dungeonId === null ? null : new NpcWorthContext($dungeonId);
        }

        return null;
    }
}
