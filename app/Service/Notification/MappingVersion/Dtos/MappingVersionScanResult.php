<?php

namespace App\Service\Notification\MappingVersion\Dtos;

use App\Service\Notification\MappingVersion\Enums\MappingVersionScanStatus;

readonly class MappingVersionScanResult
{
    /**
     * @param array<int, int> $upgradableDungeonIds The dungeons whose route owners were told their routes can be upgraded.
     * @param array<int, int> $newDungeonIds        The dungeons announced as new.
     */
    public function __construct(
        public MappingVersionScanStatus $status,
        public array                    $upgradableDungeonIds = [],
        public array                    $newDungeonIds = [],
    ) {
    }
}
