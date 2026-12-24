<?php

namespace App\Service\MDT\Models;

use App\Logic\MDT\Exception\ImportError;
use App\Logic\MDT\Exception\ImportWarning;
use App\Models\Dungeon;
use App\Models\Mapping\MappingVersion;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Collection;

/**
 * @implements Arrayable<string, mixed>
 */
class ImportStringDetails implements Arrayable
{
    private ?string $faction = null;

    /**
     * @param Collection<int, ImportWarning> $warnings
     * @param Collection<int, ImportError>   $errors
     * @param Collection<int, string>        $affixes
     */
    public function __construct(
        private readonly Collection      $warnings,
        private readonly Collection      $errors,
        private readonly Dungeon         $dungeon,
        private readonly Collection      $affixes,
        private readonly bool            $hasThisWeeksAffixGroup,
        private readonly int             $pulls,
        private readonly int             $paths,
        private readonly int             $lines,
        private readonly int             $arrows,
        private readonly int             $notes,
        private readonly int             $mapTexts,
        private readonly int             $enemyForces,
        private readonly int             $enemyForcesMax,
        private readonly ?MappingVersion $mappingVersion = null,
    ) {
    }

    /**
     * @return Collection<int, ImportWarning>
     */
    public function getWarnings(): Collection
    {
        return $this->warnings;
    }

    /**
     * @return Collection<int, ImportError>
     */
    public function getErrors(): Collection
    {
        return $this->errors;
    }

    public function getDungeon(): Dungeon
    {
        return $this->dungeon;
    }

    public function isHasThisWeeksAffixGroup(): bool
    {
        return $this->hasThisWeeksAffixGroup;
    }

    public function getPulls(): int
    {
        return $this->pulls;
    }

    public function getPaths(): int
    {
        return $this->paths;
    }

    public function getLines(): int
    {
        return $this->lines;
    }

    public function getArrows(): int
    {
        return $this->arrows;
    }

    public function getNotes(): int
    {
        return $this->notes;
    }

    public function getMapTexts(): int
    {
        return $this->mapTexts;
    }

    public function getEnemyForces(): int
    {
        return $this->enemyForces;
    }

    public function getEnemyForcesMax(): int
    {
        return $this->enemyForcesMax;
    }

    /**
     * The mapping version the string resolves to, which is the one an import of it attaches the route to.
     */
    public function getMappingVersion(): ?MappingVersion
    {
        return $this->mappingVersion;
    }

    public function getFaction(): ?string
    {
        return $this->faction;
    }

    public function setFaction(string $faction): ImportStringDetails
    {
        $this->faction = $faction;

        return $this;
    }

    public function toArray(): array
    {
        return [
            'dungeon'                    => __($this->dungeon->name),
            'affixes'                    => $this->affixes,
            'has_this_weeks_affix_group' => $this->hasThisWeeksAffixGroup,
            'pulls'                      => $this->pulls,
            'paths'                      => $this->paths,
            'lines'                      => $this->lines,
            'arrows'                     => $this->arrows,
            'notes'                      => $this->notes,
            'map_texts'                  => $this->mapTexts,
            'enemy_forces'               => $this->enemyForces,
            'enemy_forces_max'           => $this->enemyForcesMax,
            'warnings'                   => $this->warnings,
            'errors'                     => $this->errors,
        ];
    }
}
