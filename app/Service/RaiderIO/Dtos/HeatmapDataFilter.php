<?php

namespace App\Service\RaiderIO\Dtos;

use App\Models\Affix;
use App\Models\CharacterClass;
use App\Models\CharacterClassSpecialization;
use App\Models\CombatLog\CombatLogEventDataType;
use App\Models\CombatLog\CombatLogEventEventType;
use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\Mapping\MappingVersion;
use App\Models\Spell\Spell;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Collection;

/**
 * Class that is used to represent the filter that is received from the browser.
 *
 * @implements Arrayable<string, mixed>
 */
class HeatmapDataFilter implements Arrayable
{
    /** The parameter that identifies a continent to Raider.IO, in place of a dungeon's challengeModeId. */
    public const string CONTINENT_IDENTIFIER_PARAMETER = 'mapId';

    /**
     * Parameters a continent request drops, both when read from the request and when sent to Raider.IO: those that
     * only mean something inside a Mythic+ run, and the class, specialization and player spell filters the open-world
     * filter set does not offer. The names are shared by the request and toArray().
     */
    public const array CONTINENT_UNSUPPORTED_PARAMETERS = [
        'season',
        'minMythicLevel',
        'maxMythicLevel',
        'minTimerFraction',
        'maxTimerFraction',
        'minPlayerDeaths',
        'maxPlayerDeaths',
        'includeAffixIds',
        'excludeAffixIds',
        'includeClassIds',
        'excludeClassIds',
        'includeSpecIds',
        'excludeSpecIds',
        'includePlayerDeathClassIds',
        'excludePlayerDeathClassIds',
        'includePlayerDeathSpecIds',
        'excludePlayerDeathSpecIds',
        'includePlayerSpellIds',
    ];

    /**
     * Parameters a dungeon request drops: the character level band only means something in the open world, where
     * Raider.IO translates it to an item level range.
     */
    public const array DUNGEON_UNSUPPORTED_PARAMETERS = [
        'minLevel',
        'maxLevel',
    ];

    /** The event types a continent offers through its death type filter. */
    public const array CONTINENT_EVENT_TYPES = [
        CombatLogEventEventType::NpcDeath,
        CombatLogEventEventType::PlayerDeath,
    ];

    /** @var Collection<int, Spell> */
    private Collection $includePlayerSpellIds;
    private ?string $region         = null;
    private ?int $keyLevelMin       = null;
    private ?int $keyLevelMax       = null;
    private ?int $itemLevelMin      = null;
    private ?int $itemLevelMax      = null;
    private ?int $characterLevelMin = null;
    private ?int $characterLevelMax = null;
    private ?int $playerDeathsMin   = null;
    private ?int $playerDeathsMax   = null;
    /** @var Collection<int, Affix> */
    private Collection $includeAffixIds;
    /** @var Collection<int, CharacterClass> */
    private Collection $includeClassIds;
    /** @var Collection<int, CharacterClassSpecialization> */
    private Collection $includeSpecIds;
    /** @var Collection<int, CharacterClass> */
    private Collection $includePlayerDeathClassIds;
    /** @var Collection<int, CharacterClassSpecialization> */
    private Collection $includePlayerDeathSpecIds;
    private ?int $minPeriod = null;
    private ?int $maxPeriod = null;
    /** The region whose leaderboard periods minPeriod/maxPeriod are counted in; null for the default region */
    private ?GameServerRegion $periodRegion = null;
    /** The mapping version whose map the results are placed on; null for the dungeon's default */
    private ?MappingVersion $mappingVersion = null;
    private ?float $timerFractionMin        = null;
    private ?float $timerFractionMax        = null;
    private ?int $minSamplesRequired        = null;

    // Passthroughs
    private ?string $excludeAffixIds            = null;
    private ?string $excludeClassIds            = null;
    private ?string $excludeSpecIds             = null;
    private ?string $excludePlayerDeathSpecIds  = null;
    private ?string $excludePlayerDeathClassIds = null;
    private ?string $token                      = null;
    private ?string $season                     = null;

    public function __construct(
        private readonly Dungeon                 $dungeon,
        private readonly CombatLogEventEventType $eventType,
        private readonly CombatLogEventDataType  $dataType,
    ) {
        $this->includePlayerSpellIds      = collect();
        $this->includeAffixIds            = collect();
        $this->includeClassIds            = collect();
        $this->includeSpecIds             = collect();
        $this->includePlayerDeathClassIds = collect();
        $this->includePlayerDeathSpecIds  = collect();
    }

    public function getDungeon(): Dungeon
    {
        return $this->dungeon;
    }

    public function getEventType(): CombatLogEventEventType
    {
        return $this->eventType;
    }

    public function getDataType(): CombatLogEventDataType
    {
        return $this->dataType;
    }

    /**
     * @return Collection<int, Spell>
     */
    public function getIncludePlayerSpellIds(): Collection
    {
        return $this->includePlayerSpellIds;
    }

    /**
     * @param  Collection<int, Spell> $includePlayerSpellIds
     * @return $this
     */
    public function setIncludePlayerSpellIds(Collection $includePlayerSpellIds): HeatmapDataFilter
    {
        $this->includePlayerSpellIds = $includePlayerSpellIds;

        return $this;
    }

    public function getRegion(): ?string
    {
        return $this->region;
    }

    public function setRegion(?string $region): HeatmapDataFilter
    {
        $this->region = $region;

        return $this;
    }

    public function getKeyLevelMin(): ?int
    {
        return $this->keyLevelMin;
    }

    public function setKeyLevelMin(?int $keyLevelMin): HeatmapDataFilter
    {
        $this->keyLevelMin = $keyLevelMin;

        return $this;
    }

    public function getKeyLevelMax(): ?int
    {
        return $this->keyLevelMax;
    }

    public function setKeyLevelMax(?int $keyLevelMax): HeatmapDataFilter
    {
        $this->keyLevelMax = $keyLevelMax;

        return $this;
    }

    public function getPlayerDeathsMax(): ?int
    {
        return $this->playerDeathsMax;
    }

    public function setPlayerDeathsMax(?int $playerDeathsMax): HeatmapDataFilter
    {
        $this->playerDeathsMax = $playerDeathsMax;

        return $this;
    }

    public function getPlayerDeathsMin(): ?int
    {
        return $this->playerDeathsMin;
    }

    public function setPlayerDeathsMin(?int $playerDeathsMin): HeatmapDataFilter
    {
        $this->playerDeathsMin = $playerDeathsMin;

        return $this;
    }

    public function getItemLevelMax(): ?int
    {
        return $this->itemLevelMax;
    }

    public function setItemLevelMax(?int $itemLevelMax): HeatmapDataFilter
    {
        $this->itemLevelMax = $itemLevelMax;

        return $this;
    }

    public function getItemLevelMin(): ?int
    {
        return $this->itemLevelMin;
    }

    public function setItemLevelMin(?int $itemLevelMin): HeatmapDataFilter
    {
        $this->itemLevelMin = $itemLevelMin;

        return $this;
    }

    public function getCharacterLevelMin(): ?int
    {
        return $this->characterLevelMin;
    }

    public function setCharacterLevelMin(?int $characterLevelMin): HeatmapDataFilter
    {
        $this->characterLevelMin = $characterLevelMin;

        return $this;
    }

    public function getCharacterLevelMax(): ?int
    {
        return $this->characterLevelMax;
    }

    public function setCharacterLevelMax(?int $characterLevelMax): HeatmapDataFilter
    {
        $this->characterLevelMax = $characterLevelMax;

        return $this;
    }

    /**
     * @return Collection<int, Affix>
     */
    public function getIncludeAffixIds(): Collection
    {
        return $this->includeAffixIds;
    }

    /**
     * @param  Collection<int, Affix> $includeAffixIds
     * @return HeatmapDataFilter
     */
    public function setIncludeAffixIds(Collection $includeAffixIds): HeatmapDataFilter
    {
        $this->includeAffixIds = $includeAffixIds;

        return $this;
    }

    /**
     * @return Collection<int, CharacterClass>
     */
    public function getIncludeClassIds(): Collection
    {
        return $this->includeClassIds;
    }

    /**
     * @param  Collection<int, CharacterClass> $includeClassIds
     * @return HeatmapDataFilter
     */
    public function setIncludeClassIds(Collection $includeClassIds): HeatmapDataFilter
    {
        $this->includeClassIds = $includeClassIds;

        return $this;
    }

    /**
     * @return Collection<int, CharacterClassSpecialization>
     */
    public function getIncludeSpecIds(): Collection
    {
        return $this->includeSpecIds;
    }

    /**
     * @param  Collection<int, CharacterClassSpecialization> $includeSpecIds
     * @return HeatmapDataFilter
     */
    public function setIncludeSpecIds(Collection $includeSpecIds): HeatmapDataFilter
    {
        $this->includeSpecIds = $includeSpecIds;

        return $this;
    }

    /**
     * @return Collection<int, CharacterClass>
     */
    public function getIncludePlayerDeathClassIds(): Collection
    {
        return $this->includePlayerDeathClassIds;
    }

    /**
     * @param  Collection<int, CharacterClass> $includePlayerDeathClassIds
     * @return HeatmapDataFilter
     */
    public function setIncludePlayerDeathClassIds(Collection $includePlayerDeathClassIds): HeatmapDataFilter
    {
        $this->includePlayerDeathClassIds = $includePlayerDeathClassIds;

        return $this;
    }

    /**
     * @return Collection<int, CharacterClassSpecialization>
     */
    public function getIncludePlayerDeathSpecIds(): Collection
    {
        return $this->includePlayerDeathSpecIds;
    }

    /**
     * @param  Collection<int, CharacterClassSpecialization> $includePlayerDeathSpecIds
     * @return HeatmapDataFilter
     */
    public function setIncludePlayerDeathSpecIds(Collection $includePlayerDeathSpecIds): HeatmapDataFilter
    {
        $this->includePlayerDeathSpecIds = $includePlayerDeathSpecIds;

        return $this;
    }

    public function getMinPeriod(): ?int
    {
        return $this->minPeriod;
    }

    public function setMinPeriod(?int $minPeriod): void
    {
        $this->minPeriod = $minPeriod;
    }

    public function getMaxPeriod(): ?int
    {
        return $this->maxPeriod;
    }

    public function setMaxPeriod(?int $maxPeriod): void
    {
        $this->maxPeriod = $maxPeriod;
    }

    public function getPeriodRegion(): ?GameServerRegion
    {
        return $this->periodRegion;
    }

    public function setPeriodRegion(?GameServerRegion $periodRegion): HeatmapDataFilter
    {
        $this->periodRegion = $periodRegion;

        return $this;
    }

    public function getMappingVersion(): ?MappingVersion
    {
        return $this->mappingVersion ??= $this->getDungeon()->getCurrentMappingVersionOrDefault(null);
    }

    public function setMappingVersion(?MappingVersion $mappingVersion): HeatmapDataFilter
    {
        $this->mappingVersion = $mappingVersion;

        return $this;
    }

    public function getTimerFractionMin(): ?float
    {
        return $this->timerFractionMin;
    }

    public function setTimerFractionMin(?float $timerFractionMin): HeatmapDataFilter
    {
        $this->timerFractionMin = $timerFractionMin;

        return $this;
    }

    public function getTimerFractionMax(): ?float
    {
        return $this->timerFractionMax;
    }

    public function setTimerFractionMax(?float $timerFractionMax): HeatmapDataFilter
    {
        $this->timerFractionMax = $timerFractionMax;

        return $this;
    }

    /**
     * @return int|null
     */
    public function getMinSamplesRequired(): ?int
    {
        return $this->minSamplesRequired;
    }

    /**
     * @param  int|null          $minSamplesRequired
     * @return HeatmapDataFilter
     */
    public function setMinSamplesRequired(?int $minSamplesRequired): HeatmapDataFilter
    {
        $this->minSamplesRequired = $minSamplesRequired;

        return $this;
    }

    public function getExcludeAffixIds(): ?string
    {
        return $this->excludeAffixIds;
    }

    public function setExcludeAffixIds(?string $excludeAffixIds): HeatmapDataFilter
    {
        $this->excludeAffixIds = $excludeAffixIds;

        return $this;
    }

    public function getExcludeClassIds(): ?string
    {
        return $this->excludeClassIds;
    }

    public function setExcludeClassIds(?string $excludeClassIds): HeatmapDataFilter
    {
        $this->excludeClassIds = $excludeClassIds;

        return $this;
    }

    public function getExcludeSpecIds(): ?string
    {
        return $this->excludeSpecIds;
    }

    public function setExcludeSpecIds(?string $excludeSpecIds): HeatmapDataFilter
    {
        $this->excludeSpecIds = $excludeSpecIds;

        return $this;
    }

    public function getExcludePlayerDeathSpecIds(): ?string
    {
        return $this->excludePlayerDeathSpecIds;
    }

    public function setExcludePlayerDeathSpecIds(?string $excludePlayerDeathSpecIds): HeatmapDataFilter
    {
        $this->excludePlayerDeathSpecIds = $excludePlayerDeathSpecIds;

        return $this;
    }

    public function getExcludePlayerDeathClassIds(): ?string
    {
        return $this->excludePlayerDeathClassIds;
    }

    public function setExcludePlayerDeathClassIds(?string $excludePlayerDeathClassIds): HeatmapDataFilter
    {
        $this->excludePlayerDeathClassIds = $excludePlayerDeathClassIds;

        return $this;
    }

    public function getToken(): ?string
    {
        return $this->token;
    }

    public function setToken(?string $token): HeatmapDataFilter
    {
        $this->token = $token;

        return $this;
    }

    public function getSeason(): ?string
    {
        return $this->season;
    }

    public function setSeason(?string $season): HeatmapDataFilter
    {
        $this->season = $season;

        return $this;
    }

    public function getFloorsAsArray(): ?bool
    {
        return config('keystoneguru.heatmap.api.floors_as_array');
    }

    /**
     * Converts the filter into an array that will be passed to the Raider.io API in the URL
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $result = array_merge($this->getDungeonIdentifierParameters(), [
            'type'             => $this->getEventType()->value,
            'dataType'         => $this->getDataType()->value,
            'minMythicLevel'   => $this->getKeyLevelMin(),
            'maxMythicLevel'   => $this->getKeyLevelMax(),
            'minItemLevel'     => $this->getItemLevelMin(),
            'maxItemLevel'     => $this->getItemLevelMax(),
            'minLevel'         => $this->getCharacterLevelMin(),
            'maxLevel'         => $this->getCharacterLevelMax(),
            'minPlayerDeaths'  => $this->getPlayerDeathsMin(),
            'maxPlayerDeaths'  => $this->getPlayerDeathsMax(),
            'minTimerFraction' => $this->getTimerFractionMin(),
            'maxTimerFraction' => $this->getTimerFractionMax(),
            // Passthroughs
            'excludeAffixIds'            => $this->getExcludeAffixIds(),
            'excludeClassIds'            => $this->getExcludeClassIds(),
            'excludeSpecIds'             => $this->getExcludeSpecIds(),
            'excludePlayerDeathSpecIds'  => $this->getExcludePlayerDeathSpecIds(),
            'excludePlayerDeathClassIds' => $this->getExcludePlayerDeathClassIds(),
            'token'                      => $this->getToken(),
            'season'                     => $this->getSeason(),
        ]);

        if ($this->getIncludePlayerSpellIds()->isNotEmpty()) {
            $result['includePlayerSpellIds'] = implode(',', $this->getIncludePlayerSpellIds()->map(
                fn(Spell $spell) => $spell->id,
            )->toArray());
        }

        if ($this->getRegion() !== GameServerRegion::WORLD) {
            $result['region'] = $this->getRegion();
        }

        if ($this->getIncludeAffixIds()->isNotEmpty()) {
            $result['includeAffixIds'] = implode(',', $this->getIncludeAffixIds()->map(
                fn(Affix $affix) => $affix->affix_id,
            )->toArray());
        }

        if ($this->getIncludeClassIds()->isNotEmpty()) {
            $result['includeClassIds'] = implode(',', $this->getIncludeClassIds()->map(
                fn(CharacterClass $characterClass) => $characterClass->class_id,
            )->toArray());
        }

        if ($this->getIncludeSpecIds()->isNotEmpty()) {
            $result['includeSpecIds'] = implode(',', $this->getIncludeSpecIds()->map(
                fn(
                    CharacterClassSpecialization $characterClassSpecialization,
                ) => $characterClassSpecialization->specialization_id,
            )->toArray());
        }

        if ($this->getIncludePlayerDeathClassIds()->isNotEmpty()) {
            $result['includePlayerDeathClassIds'] = implode(',', $this->getIncludePlayerDeathClassIds()->map(
                fn(CharacterClass $characterClass) => $characterClass->class_id,
            )->toArray());
        }

        if ($this->getIncludePlayerDeathSpecIds()->isNotEmpty()) {
            $result['includePlayerDeathSpecIds'] = implode(',', $this->getIncludePlayerDeathSpecIds()->map(
                fn(
                    CharacterClassSpecialization $characterClassSpecialization,
                ) => $characterClassSpecialization->specialization_id,
            )->toArray());
        }

        if ($this->getMinPeriod() !== null && $this->getMaxPeriod() !== null) {
            $result['minPeriod'] = $this->getMinPeriod();
            $result['maxPeriod'] = $this->getMaxPeriod();
        }

        /*
         * Exclude data points that fall below this factor of the max amount of points in the grid.
         * Say that the top hot spot was 10000 entries, then in order to be included in this heatmap, a data point
         * must have at least 10000 * factor entries in order to be returned. This cuts down on the amount of data
         * being sent by the server to KSG, and KSG to the browser.
         */
        $minRequiredSampleFactor = config('keystoneguru.heatmap.api.min_required_sample_factor_default');
        if ($this->getMinSamplesRequired() === null && $minRequiredSampleFactor !== null) {
            $result['minRequiredSamplesFactor'] = $minRequiredSampleFactor;
        } else {
            $result['minRequiredSamplesFactor'] = sprintf('%.6f', $this->getMinSamplesRequired() / 100000);
        }

        if ($this->getFloorsAsArray() === true) {
            $result['floorsAsArray'] = 'true';
        }

        $result = array_diff_key($result, array_flip(self::getUnsupportedParameters($this->dungeon)));

        // If a value is 0 we DO want to send the value to Raider.IO
        // For example, maxPlayerDeaths 0 is a valid value.
        return array_filter(
            $result,
            fn($value) => (is_string($value) && strlen($value) > 0) ||
            (is_array($value) && count($value) > 0) ||
            is_numeric($value),
        );
    }

    /**
     * @return array<string, int|null>
     */
    private function getDungeonIdentifierParameters(): array
    {
        if ($this->dungeon->isContinent()) {
            return [self::CONTINENT_IDENTIFIER_PARAMETER => $this->dungeon->map_id];
        }

        return ['challengeModeId' => $this->dungeon->challenge_mode_id];
    }

    /**
     * The parameters the filter set of this kind of dungeon does not offer, so neither the request nor toArray()
     * carries them.
     *
     * @return array<int, string>
     */
    public static function getUnsupportedParameters(Dungeon $dungeon): array
    {
        return $dungeon->isContinent() ? self::CONTINENT_UNSUPPORTED_PARAMETERS : self::DUNGEON_UNSUPPORTED_PARAMETERS;
    }

    /**
     * Populates a new HeatmapDataFilter object from the request array.
     *
     * @param  array<string, mixed> $requestArray
     * @return HeatmapDataFilter
     */
    public static function fromArray(array $requestArray): HeatmapDataFilter
    {
        $dungeon = Dungeon::firstWhere('id', $requestArray['dungeonId']);

        $heatmapDataFilter = new HeatmapDataFilter(
            dungeon: $dungeon,
            eventType: CombatLogEventEventType::from($requestArray['type'] ?? CombatLogEventEventType::NpcDeath->value),
            dataType: CombatLogEventDataType::from($requestArray['dataType'] ?? CombatLogEventDataType::PlayerPosition->value),
        );

        $requestArray = array_diff_key($requestArray, array_flip(self::getUnsupportedParameters($dungeon)));

        $heatmapDataFilter->setIncludePlayerSpellIds(isset($requestArray['includePlayerSpellIds']) ?
            Spell::whereIn('id', $requestArray['includePlayerSpellIds'])->get() : collect());
        $heatmapDataFilter->setRegion($requestArray['region'] ?? null);
        $heatmapDataFilter->setKeyLevelMin(isset($requestArray['minMythicLevel']) ? (int)$requestArray['minMythicLevel'] : null);
        $heatmapDataFilter->setKeyLevelMax(isset($requestArray['maxMythicLevel']) ? (int)$requestArray['maxMythicLevel'] : null);
        $heatmapDataFilter->setItemLevelMin(isset($requestArray['minItemLevel']) ? (int)$requestArray['minItemLevel'] : null);
        $heatmapDataFilter->setItemLevelMax(isset($requestArray['maxItemLevel']) ? (int)$requestArray['maxItemLevel'] : null);
        $heatmapDataFilter->setCharacterLevelMin(isset($requestArray['minLevel']) ? (int)$requestArray['minLevel'] : null);
        $heatmapDataFilter->setCharacterLevelMax(isset($requestArray['maxLevel']) ? (int)$requestArray['maxLevel'] : null);
        $heatmapDataFilter->setPlayerDeathsMin(isset($requestArray['minPlayerDeaths']) ? (int)$requestArray['minPlayerDeaths'] : null);
        $heatmapDataFilter->setPlayerDeathsMax(isset($requestArray['maxPlayerDeaths']) ? (int)$requestArray['maxPlayerDeaths'] : null);
        $heatmapDataFilter->setTimerFractionMin($requestArray['minTimerFraction'] ?? null);
        $heatmapDataFilter->setTimerFractionMax($requestArray['maxTimerFraction'] ?? null);
        $heatmapDataFilter->setMinSamplesRequired($requestArray['minSamplesRequired'] ?? null);

        $heatmapDataFilter->setIncludeAffixIds(isset($requestArray['includeAffixIds']) ?
            Affix::whereIn('affix_id', $requestArray['includeAffixIds'])->get() : collect());

        $heatmapDataFilter->setIncludeClassIds(isset($requestArray['includeClassIds']) ?
            CharacterClass::whereIn('class_id', $requestArray['includeClassIds'])->get() : collect());
        $heatmapDataFilter->setIncludeSpecIds(isset($requestArray['includeSpecIds']) ?
            CharacterClassSpecialization::whereIn('specialization_id', $requestArray['includeSpecIds'])->get() : collect());

        $heatmapDataFilter->setIncludePlayerDeathClassIds(isset($requestArray['includePlayerDeathClassIds']) ?
            CharacterClass::whereIn('class_id', $requestArray['includePlayerDeathClassIds'])->get() : collect());
        $heatmapDataFilter->setIncludePlayerDeathSpecIds(isset($requestArray['includePlayerDeathSpecIds']) ?
            CharacterClassSpecialization::whereIn('specialization_id', $requestArray['includePlayerDeathSpecIds'])->get() : collect());

        if (isset($requestArray['minPeriod']) && (int)$requestArray['minPeriod'] > 0) {
            $heatmapDataFilter->setMinPeriod($requestArray['minPeriod']);
        }

        if (isset($requestArray['maxPeriod']) && (int)$requestArray['maxPeriod'] > 0) {
            $heatmapDataFilter->setMaxPeriod($requestArray['maxPeriod']);
        }

        // Passthroughs
        $heatmapDataFilter->setExcludeAffixIds($requestArray['excludeAffixIds'] ?? null);
        $heatmapDataFilter->setExcludeClassIds($requestArray['excludeClassIds'] ?? null);
        $heatmapDataFilter->setExcludeSpecIds($requestArray['excludeSpecIds'] ?? null);
        $heatmapDataFilter->setExcludePlayerDeathSpecIds($requestArray['excludePlayerDeathSpecIds'] ?? null);
        $heatmapDataFilter->setExcludePlayerDeathClassIds($requestArray['excludePlayerDeathClassIds'] ?? null);
        $heatmapDataFilter->setToken($requestArray['token'] ?? null);
        $heatmapDataFilter->setSeason($requestArray['season'] ?? null);

        return $heatmapDataFilter;
    }

//    public static function fromCombatLogEventFilter(CombatLogEventFilter $combatLogEventFilter): HeatmapDataFilter
//    {
//        $heatmapDataFilter = new HeatmapDataFilter($combatLogEventFilter->getDungeon(), $combatLogEventFilter->getEventType());
//        $heatmapDataFilter->setLevelMin($combatLogEventFilter->getLevelMin());
//        $heatmapDataFilter->setLevelMax($combatLogEventFilter->getLevelMax());
//        $heatmapDataFilter->setAffixes($combatLogEventFilter->getAffixes());
//        $heatmapDataFilter->setDurationMin($combatLogEventFilter->getDurationMin());
//        $heatmapDataFilter->setDurationMax($combatLogEventFilter->getDurationMax());
//
//        return $heatmapDataFilter;
//    }
}
