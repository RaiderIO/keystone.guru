<?php

namespace App\Service\CombatLog\DataExtractors\WalkGraph;

use App\Logic\WalkGraph\WalkEdgeCollector;
use Closure;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatEvents\AdvancedCombatLogEvent;

/**
 * The WalkGraph facts of one combat log file, line by line, from plain data alone: every player's advanced-logging
 * position on one of the current dungeon's ui maps, turned into walk grid edges per ui map.
 */
final class WalkGraphFactsCollector
{
    private const string PLAYER_GUID_PREFIX = 'Player-';

    private readonly WalkEdgeCollector $walkEdgeCollector;

    /** @var array<int, array<int, true>> dungeon id => the ui map ids of its floors */
    private array $uiMapIdsByDungeonId = [];

    /**
     * @param Closure(int): array<int, true> $dungeonUiMapIds dungeon id => the ui map ids of its floors, asked once
     *                                                        per dungeon per file
     * @param array<int, int>                $uiMapIdMapping  ui map id => the ui map id its floor stores
     */
    public function __construct(
        private readonly Closure $dungeonUiMapIds,
        private readonly array   $uiMapIdMapping,
        WalkGraphSettings        $settings,
    ) {
        $this->walkEdgeCollector = new WalkEdgeCollector($settings->cellSize, $settings->maxStepSeconds, $settings->maxStepDistance, $settings->maxSpeed);
    }

    public function extract(int $dungeonId, BaseEvent $parsedEvent): void
    {
        if (!($parsedEvent instanceof AdvancedCombatLogEvent)) {
            return;
        }

        $advancedData = $parsedEvent->getAdvancedData();
        if (!str_starts_with($advancedData->getInfoGuidRaw(), self::PLAYER_GUID_PREFIX)) {
            return;
        }

        // Positions outside the dungeon's own maps (a city before the key, a ui map nobody mapped) are not ours to graph
        $uiMapId = $advancedData->getUiMapId();
        $uiMapId = $this->uiMapIdMapping[$uiMapId] ?? $uiMapId;
        $this->uiMapIdsByDungeonId[$dungeonId] ??= ($this->dungeonUiMapIds)($dungeonId);
        if (!isset($this->uiMapIdsByDungeonId[$dungeonId][$uiMapId])) {
            return;
        }

        $this->walkEdgeCollector->addSample(
            $advancedData->getInfoGuidRaw(),
            $uiMapId,
            $parsedEvent->getTimestamp()->getTimestampMs() / 1000,
            $advancedData->getPositionX(),
            $advancedData->getPositionY(),
        );
    }

    /**
     * The facts so far; the collector starts over for the next file.
     */
    public function finish(): WalkGraphFacts
    {
        $facts = WalkGraphFacts::fromEdgeKeysByUiMapId($this->walkEdgeCollector->getEdgeKeysByUiMapId());
        $this->walkEdgeCollector->reset();
        $this->uiMapIdsByDungeonId = [];

        return $facts;
    }
}
