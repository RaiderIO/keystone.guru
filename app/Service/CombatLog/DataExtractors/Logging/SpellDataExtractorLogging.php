<?php

namespace App\Service\CombatLog\DataExtractors\Logging;

use App\Logging\StructuredLogging;

class SpellDataExtractorLogging extends StructuredLogging implements SpellDataExtractorLoggingInterface
{
    public function isSummonedNpcNpcWasSummoned(int $npcId, string $npcName): void
    {
        $this->debug(__METHOD__, get_defined_vars());
    }

    public function assignDungeonToSpellAssignedDungeonToSpell(int $spellId, int $dungeonId): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }

    public function extractDataAssignedSpellToNpc(int $npcId, int $spellId, string $rawEvent): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }

    public function extractDataSpellNpcNull(int $npcId): void
    {
        $this->debug(__METHOD__, get_defined_vars());
    }

    public function afterExtractDungeonStart(string $dungeonName): void
    {
        $this->start(__METHOD__, get_defined_vars());
    }

    public function ensureSpellExistsRepairedSchoolsMask(int $spellId, int $schoolsMask): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }

    public function createMissingSpellCreatedSpell(?string $name, int $spellId): void
    {
        $this->debug(__METHOD__, get_defined_vars());
    }

    public function createSpellLostRaceFoundExistingSpell(int $spellId): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }

    public function createSpellLostRaceSpellVanished(int $spellId): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    public function afterExtractDungeonEnd(): void
    {
        $this->end(__METHOD__);
    }
}
