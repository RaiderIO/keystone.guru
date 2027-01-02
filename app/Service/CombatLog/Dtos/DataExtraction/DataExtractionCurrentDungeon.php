<?php

namespace App\Service\CombatLog\Dtos\DataExtraction;

use App\Models\AffixGroup\AffixGroup;
use App\Models\Dungeon;

readonly class DataExtractionCurrentDungeon
{
    public function __construct(
        public Dungeon     $dungeon,
        public ?int        $keyLevel = null,
        public ?AffixGroup $affixGroup = null,
        /** @var list<int>|null as the log or the run context gave them */
        public ?array      $affixIds = null,
        /** The season the run context says the run was played in */
        public ?int        $runSeasonId = null,
    ) {
    }
}
