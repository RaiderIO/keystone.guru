<?php

namespace App\Service\CombatLog\DataExtractors;

use App\Models\Dungeon;
use App\Models\Floor\Floor;
use App\Service\CombatLog\DataExtractors\WalkGraph\WalkGraphFactsCollector;
use App\Service\CombatLog\DataExtractors\WalkGraph\WalkGraphSettings;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\FactSet\WalkGraphFactsPersister;
use Wotuu\WowCombatLog\BaseEvent;

/**
 * Records where players walked in the dungeon: every player's advanced-logging position, turned into walk grid
 * edges per ui map and stored as one contribution per ui map per file. combatlog:buildwalkgraphs aggregates the
 * contributions into walk graphs.
 *
 * The facts come from {@see WalkGraphFactsCollector}; this class feeds it and persists what it found.
 */
class WalkGraphDataExtractor implements DataExtractorInterface
{
    private readonly WalkGraphFactsCollector $collector;

    private ?Dungeon $currentDungeon = null;

    public function __construct(
        private readonly WalkGraphFactsPersister $persister,
    ) {
        $this->collector = new WalkGraphFactsCollector(
            fn(int $dungeonId) => $this->getUiMapIds($dungeonId),
            Floor::UI_MAP_ID_MAPPING,
            WalkGraphSettings::fromConfig(),
        );
    }

    public function beforeExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        $this->collector->finish();
        $this->currentDungeon = null;
    }

    public function extractData(
        ExtractedDataResult          $result,
        DataExtractionCurrentDungeon $currentDungeon,
        BaseEvent                    $parsedEvent,
    ): void {
        $this->currentDungeon = $currentDungeon->dungeon;

        $this->collector->extract($currentDungeon->dungeon->id, $parsedEvent);
    }

    public function afterExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        $this->persister->persist($this->collector->finish(), $combatLogFilePath);
        $this->currentDungeon = null;
    }

    /**
     * The files of one Raider.IO run are its segments, named run_<id>_segment_<n> by both the ingestion job and
     * combatlog:downloadruns, or the whole run joined into full_run_<id> by the combatlog-download-runs skill's
     * reconstruct script. Any other file counts as a run of its own.
     */
    public static function getRunKey(string $combatLogFilePath): string
    {
        $fileName = basename($combatLogFilePath);
        if (preg_match('/run_(\d+)_segment_\d+/', $fileName, $matches) === 1 ||
            preg_match('/^full_run_(\d+)\./', $fileName, $matches) === 1) {
            return sprintf('run:%d', $matches[1]);
        }

        return sprintf('file:%s', md5($combatLogFilePath));
    }

    /**
     * @return array<int, true>
     */
    private function getUiMapIds(int $dungeonId): array
    {
        $dungeon  = $this->currentDungeon?->id === $dungeonId ? $this->currentDungeon : Dungeon::query()->findOrFail($dungeonId);
        $uiMapIds = [];
        foreach ($dungeon->floors()->whereNotNull('ui_map_id')->pluck('ui_map_id') as $uiMapId) {
            $uiMapIds[(int)$uiMapId] = true;
        }

        return $uiMapIds;
    }
}
