<?php

namespace App\Service\CombatLog\FactSet;

use App\Service\CombatLog\DataExtractors\CreateMissingNpc\CreateMissingNpcFacts;
use App\Service\CombatLog\DataExtractors\EncounterMechanics\EncounterMechanicFacts;
use App\Service\CombatLog\DataExtractors\ImmunityBypasses\ImmunityBypassFacts;
use App\Service\CombatLog\DataExtractors\NpcCharacteristic\NpcCharacteristicFacts;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFacts;
use App\Service\CombatLog\DataExtractors\SpellCounter\SpellCounterFacts;
use App\Service\CombatLog\DataExtractors\SpellData\SpellDataFacts;
use App\Service\CombatLog\DataExtractors\WalkGraph\WalkGraphFacts;
use JsonException;
use UnexpectedValueException;

/**
 * The facts of one combat log file: a section per extractor the Rust `ingest facts` subprocess ports, under a version
 * that changes whenever a section's shape does. {@see toJson()} is the canonical form both sides emit byte for byte:
 * every object's keys in sorted order, each section exactly its own toArray(). Its shape is
 * `rust/ingest/schema/factset.schema.json`, which {@see fromJson()} validates against.
 *
 * @phpstan-import-type CreateMissingNpcFactsArray from CreateMissingNpcFacts
 * @phpstan-import-type EncounterMechanicFactsArray from EncounterMechanicFacts
 * @phpstan-import-type ImmunityBypassFactsArray from ImmunityBypassFacts
 * @phpstan-import-type NpcCharacteristicFactsArray from NpcCharacteristicFacts
 * @phpstan-import-type NpcWorthFactsArray from NpcWorthFacts
 * @phpstan-import-type SpellCounterFactsArray from SpellCounterFacts
 * @phpstan-import-type SpellDataFactsArray from SpellDataFacts
 * @phpstan-import-type WalkGraphFactsArray from WalkGraphFacts
 *
 * @phpstan-type FactSetArray array{
 *     createmissingnpc: CreateMissingNpcFactsArray,
 *     encountermechanic: EncounterMechanicFactsArray,
 *     immunitybypass: ImmunityBypassFactsArray,
 *     last_dungeon: array{dungeon_id: int, project_id: int|null}|null,
 *     npccharacteristic: NpcCharacteristicFactsArray,
 *     npcworth: NpcWorthFactsArray,
 *     spellcounter: SpellCounterFactsArray,
 *     spelldata: SpellDataFactsArray,
 *     version: int,
 *     walkgraph: WalkGraphFactsArray,
 * }
 */
final readonly class FactSet
{
    public const int VERSION = 1;

    /**
     * What Rust's serde_json writes: UTF-8 with only quotes, backslashes and control characters escaped (U+2028 and
     * U+2029 included as-is), and a float that is a whole number keeps its `.0`.
     */
    public const int JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_LINE_TERMINATORS | JSON_PRESERVE_ZERO_FRACTION;

    /**
     * @param array{dungeon_id: int, project_id: int|null}|null $lastDungeon the dungeon of the log's last line that set
     *                                                                       one, with the PROJECT_ID in force on it: the
     *                                                                       log's game version resolves from it; null
     *                                                                       when no line named a dungeon
     */
    public function __construct(
        public NpcWorthFacts          $npcWorth,
        public WalkGraphFacts         $walkGraph,
        public EncounterMechanicFacts $encounterMechanic,
        public CreateMissingNpcFacts  $createMissingNpc,
        public SpellDataFacts         $spellData = new SpellDataFacts(),
        public NpcCharacteristicFacts $npcCharacteristic = new NpcCharacteristicFacts(),
        public SpellCounterFacts      $spellCounter = new SpellCounterFacts(),
        public ImmunityBypassFacts    $immunityBypass = new ImmunityBypassFacts(),
        public ?array                 $lastDungeon = null,
    ) {
    }

    /**
     * @throws JsonException            when the JSON does not decode
     * @throws UnexpectedValueException when it decodes into something other than a FactSet of this version
     */
    public static function fromJson(string $json): self
    {
        FactSetSchema::validate($json, FactSetSchema::FACT_SET);

        /** @var FactSetArray $facts */
        $facts = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        return self::fromArray($facts);
    }

    /**
     * Maps a FactSet {@see fromJson()} validated.
     *
     * @param FactSetArray $facts
     *
     * @throws UnexpectedValueException when a section breaks a rule its schema cannot express
     */
    public static function fromArray(array $facts): self
    {
        return new self(
            NpcWorthFacts::fromArray($facts[NpcWorthFacts::EXTRACTOR]),
            WalkGraphFacts::fromArray($facts[WalkGraphFacts::EXTRACTOR]),
            EncounterMechanicFacts::fromArray($facts[EncounterMechanicFacts::EXTRACTOR]),
            CreateMissingNpcFacts::fromArray($facts[CreateMissingNpcFacts::EXTRACTOR]),
            SpellDataFacts::fromArray($facts[SpellDataFacts::EXTRACTOR]),
            NpcCharacteristicFacts::fromArray($facts[NpcCharacteristicFacts::EXTRACTOR]),
            SpellCounterFacts::fromArray($facts[SpellCounterFacts::EXTRACTOR]),
            ImmunityBypassFacts::fromArray($facts[ImmunityBypassFacts::EXTRACTOR]),
            $facts['last_dungeon'] === null ? null : [
                'dungeon_id' => $facts['last_dungeon']['dungeon_id'],
                'project_id' => $facts['last_dungeon']['project_id'],
            ],
        );
    }

    /**
     * @throws JsonException
     */
    public function toJson(): string
    {
        $facts = [
            'version'                         => self::VERSION,
            CreateMissingNpcFacts::EXTRACTOR  => $this->createMissingNpc->toArray(),
            EncounterMechanicFacts::EXTRACTOR => $this->encounterMechanic->toArray(),
            ImmunityBypassFacts::EXTRACTOR    => $this->immunityBypass->toArray(),
            'last_dungeon'                    => $this->lastDungeon,
            NpcCharacteristicFacts::EXTRACTOR => $this->npcCharacteristic->toArray(),
            NpcWorthFacts::EXTRACTOR          => $this->npcWorth->toArray(),
            SpellCounterFacts::EXTRACTOR      => $this->spellCounter->toArray(),
            SpellDataFacts::EXTRACTOR         => $this->spellData->toArray(),
            WalkGraphFacts::EXTRACTOR         => $this->walkGraph->toArray(),
        ];
        ksort($facts, SORT_STRING);

        return json_encode($facts, self::JSON_FLAGS);
    }
}
