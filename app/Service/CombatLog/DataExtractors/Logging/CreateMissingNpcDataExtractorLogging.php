<?php

namespace App\Service\CombatLog\DataExtractors\Logging;

use App\Logging\StructuredLogging;

class CreateMissingNpcDataExtractorLogging extends StructuredLogging implements CreateMissingNpcDataExtractorLoggingInterface
{
    public function extractDataNpcNameNotFound(int $npcId): void
    {
        $this->warning(__METHOD__, get_defined_vars());
    }

    public function extractDataNpcWasAPet(int $npcId, string $name): void
    {
        $this->debug(__METHOD__, get_defined_vars());
    }

    public function extractDataCreatedNpc(int $npcId, string $name, int $dungeonId): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }

    public function extractDataNpcCreatedElsewhere(int $npcId, string $name): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }
}
