<?php

namespace App\Service\CombatLog\DataExtractors\Logging;

interface CreateMissingNpcDataExtractorLoggingInterface
{
    public function extractDataNpcNameNotFound(int $npcId): void;

    public function extractDataNpcWasAPet(int $npcId, string $name): void;

    public function extractDataCreatedNpc(int $npcId, string $name, int $dungeonId): void;

    public function extractDataNpcCreatedElsewhere(int $npcId, string $name): void;
}
