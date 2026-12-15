<?php

namespace App\Service\CombatLog\DataExtractors\Logging;

interface ImmunityBypassDataExtractorLoggingInterface
{
    public function afterExtractDetectedImmunityBypass(int $spellId, string $property, int $npcId, int $dungeonId): void;

    public function afterExtractSpellNotFound(int $spellId, string $property): void;

    public function afterExtractBypassAlreadyKnown(int $spellId, string $property): void;

    public function afterExtractAssignedBypassingSpellToNpc(int $npcId, int $spellId): void;
}
