<?php

namespace App\Service\CombatLog\FactSet;

use App\Logic\Utils\Utf8;
use App\Service\CombatLog\DataExtractors\CreateMissingNpc\CreateMissingNpcFactsCollector;
use App\Service\CombatLog\DataExtractors\EncounterMechanics\EncounterMechanicFactsCollector;
use App\Service\CombatLog\DataExtractors\ImmunityBypasses\ImmunityBypassFactsCollector;
use App\Service\CombatLog\DataExtractors\NpcCharacteristic\NpcCharacteristicFactsCollector;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthContext;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFactsCollector;
use App\Service\CombatLog\DataExtractors\SpellCounter\SpellCounterFactsCollector;
use App\Service\CombatLog\DataExtractors\SpellData\SpellDataFactsCollector;
use App\Service\CombatLog\DataExtractors\WalkGraph\WalkGraphFactsCollector;
use App\Service\CombatLog\Exceptions\CombatLogParseException;
use App\Service\CombatLog\Filters\UnitDefeatedFilter;
use Exception;
use InvalidArgumentException;
use RuntimeException;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatLogEntry;
use Wotuu\WowCombatLog\CombatLogVersion;
use Wotuu\WowCombatLog\SpecialEvents\CombatLogVersion as CombatLogVersionEvent;
use Wotuu\WowCombatLog\SpecialEvents\Interfaces\HasCombatLogDungeonContextInterface;
use Wotuu\WowCombatLog\SpecialEvents\Interfaces\HasCombatLogVersionInterface;
use Wotuu\WowCombatLog\SpecialEvents\RioLogVersion;
use Wotuu\WowCombatLog\SpecialEvents\ZoneChange;

/**
 * The FactSet of one uncompressed combat log file, from reference data alone, in one pass over its lines. Reads the lines the way
 * {@see \App\Service\CombatLog\CombatLogService::parseCombatLog()} and
 * {@see \App\Service\CombatLog\CombatLogDataExtractionService::extractData()} do, and follows the dungeon the way
 * the latter's extractDungeon() does, by id instead of by model.
 */
final readonly class FactSetFileExtractor
{
    public function __construct(private FactSetReference $reference)
    {
    }

    /**
     * @param int|null       $runKeyLevel the key level of the run context, for a log whose header has none
     * @param list<int>|null $runAffixIds the affixes of the run context, for a log whose header has none
     *
     * @throws CombatLogParseException when a line does not parse, or names a challenge mode the reference does not know
     */
    public function extract(string $filePath, ?int $runKeyLevel = null, ?array $runAffixIds = null): FactSet
    {
        $handle = fopen($filePath, 'r');
        if ($handle === false) {
            throw new InvalidArgumentException(sprintf('Unable to read file %s', $filePath));
        }

        $npcWorthCollector = new NpcWorthFactsCollector(
            new UnitDefeatedFilter($this->reference->encounterNpcIds, $this->reference->defeatedPercentages, $this->reference->charmSpellIds),
            $this->reference->blockedSpellIds,
        );
        $walkGraphCollector = new WalkGraphFactsCollector(
            $this->reference->dungeonUiMapIds(...),
            $this->reference->uiMapIdMapping,
            $this->reference->walkGraphSettings,
        );
        $encounterMechanicCollector = new EncounterMechanicFactsCollector($this->reference->blockedSpellIds);
        $createMissingNpcCollector  = new CreateMissingNpcFactsCollector($this->reference->summonedNpcIds);
        $spellDataCollector         = new SpellDataFactsCollector($this->reference->blockedSpellIds);
        $spellCounterCollector      = new SpellCounterFactsCollector($this->reference->blockedSpellIds);
        $immunityBypassCollector    = new ImmunityBypassFactsCollector($this->reference->blockedSpellIds, $this->reference->immunityDefinitions);

        $npcCharacteristicCollector = new NpcCharacteristicFactsCollector();

        $combatLogVersion         = CombatLogVersion::getLatestRetail();
        $isAdvancedLoggingEnabled = true;
        $context                  = null;
        $projectId                = null;
        $lastDungeon              = null;
        $lineNr                   = 0;
        $rawEvent                 = '';

        try {
            while (($rawEvent = fgets($handle)) !== false) {
                $lineNr++;
                if (!$isAdvancedLoggingEnabled) {
                    continue;
                }
                $rawEvent = Utf8::toValidUtf8($rawEvent);

                $combatLogEntry = new CombatLogEntry($rawEvent);
                $parsedEvent    = $combatLogEntry->parseEvent([], $combatLogVersion);
                if ($parsedEvent === null || $combatLogEntry->getParsedTimestamp() === null) {
                    continue;
                }

                if ($parsedEvent instanceof HasCombatLogVersionInterface) {
                    $combatLogVersion         = $parsedEvent->getVersionLong();
                    $isAdvancedLoggingEnabled = $parsedEvent->isAdvancedLogEnabled();
                }

                if ($parsedEvent instanceof CombatLogVersionEvent || $parsedEvent instanceof RioLogVersion) {
                    $projectId = $parsedEvent->getProjectID();
                }

                $newContext = $this->extractContext($context, $parsedEvent, $projectId, $runKeyLevel, $runAffixIds);
                if ($newContext !== null) {
                    $context     = $newContext;
                    $lastDungeon = ['dungeon_id' => $context->dungeonId, 'project_id' => $projectId];
                }

                if ($context !== null) {
                    $createMissingNpcCollector->extract($context->dungeonId, $parsedEvent);
                    $spellDataCollector->extract($context->dungeonId, $parsedEvent);
                    $npcWorthCollector->extract($context, $parsedEvent);
                    $walkGraphCollector->extract($context->dungeonId, $parsedEvent);
                    $encounterMechanicCollector->extract($context, $parsedEvent);

                    $npcCharacteristicCollector->extract($parsedEvent);
                    $spellCounterCollector->extract($context->dungeonId, $parsedEvent);
                    $immunityBypassCollector->extract($context->dungeonId, $parsedEvent);
                }
            }
        } catch (Exception $exception) {
            throw new CombatLogParseException($lineNr, trim($rawEvent), sprintf('Line %d: %s', $lineNr, $exception->getMessage()), $exception);
        } finally {
            fclose($handle);
        }

        return new FactSet(
            $npcWorthCollector->finish(),
            $walkGraphCollector->finish(),
            $encounterMechanicCollector->finish(),
            $createMissingNpcCollector->finish(),
            $spellDataCollector->finish(),
            $npcCharacteristicCollector->finish(),
            $spellCounterCollector->finish(),
            $immunityBypassCollector->finish(),
            $lastDungeon,
        );
    }

    /**
     * @param list<int>|null $runAffixIds
     */
    private function extractContext(
        ?NpcWorthContext $context,
        BaseEvent        $parsedEvent,
        ?int             $projectId,
        ?int             $runKeyLevel,
        ?array           $runAffixIds,
    ): ?NpcWorthContext {
        if ($parsedEvent instanceof HasCombatLogDungeonContextInterface) {
            $dungeonId = $this->reference->dungeonIdByChallengeModeId($parsedEvent->getChallengeModeID(), $projectId);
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
            $dungeonId = $this->reference->dungeonIdByMapId($parsedEvent->getZoneId(), $projectId);

            return $dungeonId === null ? null : new NpcWorthContext($dungeonId);
        }

        return null;
    }
}
