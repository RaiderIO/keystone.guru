<?php

namespace App\Service\CombatLog\Dtos\DataExtraction;

use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, int>
 */
class ExtractedDataResult implements Arrayable
{
    private int $createdNpcs                = 0;
    private int $createdNpcSpells           = 0;
    private int $createdNpcCharacteristics  = 0;
    private int $updatedNpcs                = 0;
    private int $updatedFloors              = 0;
    private int $updatedFloorConnections    = 0;
    private int $createdSpells              = 0;
    private int $createdSpellDungeon        = 0;
    private int $updatedSpells              = 0;
    private int $addedSpellCounters         = 0;
    private int $addedSpellImmunityBypasses = 0;

    private ?int $gameVersionId = null;

    /**
     * The game version of the log being extracted, once its dungeon is known; every event written for the log
     * records it.
     */
    public function setGameVersionId(?int $gameVersionId): void
    {
        $this->gameVersionId = $gameVersionId;
    }

    public function getGameVersionId(): ?int
    {
        return $this->gameVersionId;
    }

    public function updatedNpc(): void
    {
        $this->updatedNpcs++;
    }

    public function createdNpc(): void
    {
        $this->createdNpcs++;
    }

    public function createdNpcSpell(): void
    {
        $this->createdNpcSpells++;
    }

    public function createdNpcCharacteristic(): void
    {
        $this->createdNpcCharacteristics++;
    }

    public function updatedFloor(): void
    {
        $this->updatedFloors++;
    }

    public function updatedFloorConnection(): void
    {
        $this->updatedFloorConnections++;
    }

    public function createdSpell(): void
    {
        $this->createdSpells++;
    }

    public function createdSpellDungeon(): void
    {
        $this->createdSpellDungeon++;
    }

    public function updatedSpell(): void
    {
        $this->updatedSpells++;
    }

    public function addedSpellCounter(): void
    {
        $this->addedSpellCounters++;
    }

    public function addedSpellImmunityBypass(): void
    {
        $this->addedSpellImmunityBypasses++;
    }

    public function toArray(): array
    {
        return [
            'createdNpcs'                => $this->createdNpcs,
            'createdNpcSpells'           => $this->createdNpcSpells,
            'createdNpcCharacteristics'  => $this->createdNpcCharacteristics,
            'updatedNpcs'                => $this->updatedNpcs,
            'updatedFloors'              => $this->updatedFloors,
            'updatedFloorConnections'    => $this->updatedFloorConnections,
            'createdSpells'              => $this->createdSpells,
            'createdSpellDungeon'        => $this->createdSpellDungeon,
            'updatedSpells'              => $this->updatedSpells,
            'addedSpellCounters'         => $this->addedSpellCounters,
            'addedSpellImmunityBypasses' => $this->addedSpellImmunityBypasses,
        ];
    }
}
