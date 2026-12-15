<?php

namespace App\Service\CombatLog\DataExtractors;

use App\Logic\CombatLog\CombatLogRunDate;
use App\Models\Spell\KnownSpell;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthContext;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFactsCollector;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\FactSet\FactSetReference;
use App\Service\CombatLog\FactSet\NpcWorthFactsPersister;
use App\Service\CombatLog\Filters\UnitDefeatedFilter;
use Illuminate\Support\Carbon;
use Wotuu\WowCombatLog\BaseEvent;

/**
 * Records, per combat log file, what killing each hostile NPC cost the party and what each pull looked like: one raw
 * combat_log_npc_worth_observations row per NPC id and one combat_log_pull_observations row per pull. Turning them
 * into a value per NPC is left to the aggregation. A file that holds several runs, such as a raw log uploaded for
 * analysis, writes one set of rows per CHALLENGE_MODE_START, all under the file's run_key.
 *
 * The facts come from {@see NpcWorthFactsCollector}; this class feeds it and persists what it found.
 */
class NpcWorthDataExtractor implements DataExtractorInterface
{
    private readonly NpcWorthFactsCollector $collector;

    private ?DataExtractionCurrentDungeon $currentDungeon = null;

    private ?NpcWorthContext $context = null;

    /** @var array<string, int|null> "<dungeon id>|<affix ids>" => the affix group id of the dungeon seen with them */
    private array $affixGroupIds = [];

    private ?int $seasonId = null;

    private ?Carbon $runAt = null;

    /**
     * @param FactSetReference|null $reference the encounter NPCs and spell and health lists to use instead of the
     *                                         database's and the code's
     */
    public function __construct(
        private readonly NpcWorthFactsPersister $persister,
        ?FactSetReference                       $reference = null,
    ) {
        $this->collector = $reference === null ?
            new NpcWorthFactsCollector(new UnitDefeatedFilter(), KnownSpell::combatLogBlockedSpellIds()) :
            new NpcWorthFactsCollector(
                new UnitDefeatedFilter($reference->encounterNpcIds, $reference->defeatedPercentages, $reference->charmSpellIds),
                $reference->blockedSpellIds,
            );
    }

    public function beforeExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        $this->collector->finish();
        $this->currentDungeon = null;
        $this->context        = null;
        $this->affixGroupIds  = [];
        $this->seasonId       = null;
        $this->runAt          = null;
    }

    public function extractData(
        ExtractedDataResult          $result,
        DataExtractionCurrentDungeon $currentDungeon,
        BaseEvent                    $parsedEvent,
    ): void {
        if ($this->currentDungeon !== $currentDungeon || $this->context === null) {
            $this->currentDungeon = $currentDungeon;
            $this->context        = new NpcWorthContext($currentDungeon->dungeon->id, $currentDungeon->keyLevel, $currentDungeon->affixIds);

            $this->affixGroupIds[self::affixGroupKey($this->context->dungeonId, $this->context->affixIds)] = $currentDungeon->affixGroup?->id;
            $this->seasonId ??= $currentDungeon->runSeasonId;
            $this->runAt ??= CombatLogRunDate::fromLine($parsedEvent->getRawEvent());
        }

        $this->collector->extract($this->context, $parsedEvent);
    }

    public function afterExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        $affixGroupIds = $this->affixGroupIds;
        $this->persister->persist(
            $this->collector->finish(),
            $combatLogFilePath,
            static fn(int $dungeonId, ?array $affixIds) => $affixGroupIds[self::affixGroupKey($dungeonId, $affixIds)] ?? null,
            $this->seasonId,
            $this->runAt,
        );

        $this->currentDungeon = null;
        $this->context        = null;
        $this->affixGroupIds  = [];
    }

    /**
     * @param list<int>|null $affixIds
     */
    private static function affixGroupKey(int $dungeonId, ?array $affixIds): string
    {
        return sprintf('%d|%s', $dungeonId, $affixIds === null ? 'null' : implode(',', $affixIds));
    }
}
