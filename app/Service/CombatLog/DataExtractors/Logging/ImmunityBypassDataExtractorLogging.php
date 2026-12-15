<?php

namespace App\Service\CombatLog\DataExtractors\Logging;

use App\Logging\StructuredLogging;

class ImmunityBypassDataExtractorLogging extends StructuredLogging implements ImmunityBypassDataExtractorLoggingInterface
{
    public function afterExtractDetectedImmunityBypass(int $spellId, string $property, int $npcId, int $dungeonId): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }

    public function afterExtractSpellNotFound(int $spellId, string $property): void
    {
        $this->debug(__METHOD__, get_defined_vars());
    }

    public function afterExtractBypassAlreadyKnown(int $spellId, string $property): void
    {
        $this->debug(__METHOD__, get_defined_vars());
    }

    public function afterExtractAssignedBypassingSpellToNpc(int $npcId, int $spellId): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }
}
