<?php

namespace App\Service\RaiderIO;

use App\Models\Dungeon;
use App\Service\RaiderIO\Exceptions\InvalidApiResponseException;

interface RaiderIOHeatmapGridServiceInterface
{
    /**
     * @param  string                                                                                       $url     The Raider.IO heatmap URL, including every filter
     * @param  Dungeon                                                                                      $dungeon The dungeon the URL asks for
     * @return array{gridsByFloor: array<int, array<int|string, int>>, numRuns: int, maxSamplesInGrid: int}
     *
     * @throws InvalidApiResponseException
     */
    public function getGrid(string $url, Dungeon $dungeon): array;
}
