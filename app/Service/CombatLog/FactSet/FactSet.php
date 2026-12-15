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
 * sections in key order, each section exactly its own toJson().
 */
final readonly class FactSet
{
    public const int VERSION = 1;

    public function __construct(
        public NpcWorthFacts          $npcWorth,
        public WalkGraphFacts         $walkGraph,
        public EncounterMechanicFacts $encounterMechanic,
        public CreateMissingNpcFacts  $createMissingNpc,
        public SpellDataFacts         $spellData = new SpellDataFacts(),
        public NpcCharacteristicFacts $npcCharacteristic = new NpcCharacteristicFacts(),
        public SpellCounterFacts      $spellCounter = new SpellCounterFacts(),
        public ImmunityBypassFacts    $immunityBypass = new ImmunityBypassFacts(),
    ) {
    }

    /**
     * @throws JsonException            when the JSON does not decode
     * @throws UnexpectedValueException when it decodes into something other than a FactSet of this version
     */
    public static function fromJson(string $json): self
    {
        $facts = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($facts) || ($facts['version'] ?? null) !== self::VERSION) {
            throw new UnexpectedValueException(sprintf('Not a version %d FactSet', self::VERSION));
        }

        foreach ([CreateMissingNpcFacts::EXTRACTOR, EncounterMechanicFacts::EXTRACTOR, NpcWorthFacts::EXTRACTOR, SpellDataFacts::EXTRACTOR, WalkGraphFacts::EXTRACTOR] as $section) {
            if (!is_array($facts[$section] ?? null)) {
                throw new UnexpectedValueException(sprintf('The FactSet lacks the %s section', $section));
            }
        }

        if (!is_array($facts[NpcCharacteristicFacts::EXTRACTOR] ?? null)) {
            throw new UnexpectedValueException(sprintf('The FactSet lacks the %s section', NpcCharacteristicFacts::EXTRACTOR));
        }

        if (!is_array($facts[ImmunityBypassFacts::EXTRACTOR] ?? null)) {
            throw new UnexpectedValueException(sprintf('The FactSet lacks the %s section', ImmunityBypassFacts::EXTRACTOR));
        }

        return new self(
            NpcWorthFacts::fromArray($facts[NpcWorthFacts::EXTRACTOR]),
            WalkGraphFacts::fromArray($facts[WalkGraphFacts::EXTRACTOR]),
            EncounterMechanicFacts::fromArray($facts[EncounterMechanicFacts::EXTRACTOR]),
            CreateMissingNpcFacts::fromArray($facts[CreateMissingNpcFacts::EXTRACTOR]),
            SpellDataFacts::fromArray($facts[SpellDataFacts::EXTRACTOR]),
            NpcCharacteristicFacts::fromArray($facts[NpcCharacteristicFacts::EXTRACTOR]),
            self::spellCounterFromArray($facts),
            immunityBypass: ImmunityBypassFacts::fromArray($facts[ImmunityBypassFacts::EXTRACTOR]),
        );
    }

    /**
     * @throws JsonException
     */
    public function toJson(): string
    {
        return sprintf(
            '{"%s":%s,"%s":%s,"%s":%s,"%s":%s,"%s":%s,"%s":%s,"%s":%s,"version":%d,"%s":%s}',
            CreateMissingNpcFacts::EXTRACTOR,
            $this->createMissingNpc->toJson(),
            EncounterMechanicFacts::EXTRACTOR,
            json_encode($this->encounterMechanic->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            ImmunityBypassFacts::EXTRACTOR,
            $this->immunityBypass->toJson(),
            NpcCharacteristicFacts::EXTRACTOR,
            $this->npcCharacteristic->toJson(),
            NpcWorthFacts::EXTRACTOR,
            $this->npcWorth->toJson(),
            SpellCounterFacts::EXTRACTOR,
            $this->spellCounter->toJson(),
            SpellDataFacts::EXTRACTOR,
            $this->spellData->toJson(),
            self::VERSION,
            WalkGraphFacts::EXTRACTOR,
            json_encode($this->walkGraph->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );
    }

    /**
     * @param array<mixed> $facts
     *
     * @throws UnexpectedValueException when the section is missing or malformed
     */
    private static function spellCounterFromArray(array $facts): SpellCounterFacts
    {
        if (!is_array($facts[SpellCounterFacts::EXTRACTOR] ?? null)) {
            throw new UnexpectedValueException(sprintf('The FactSet lacks the %s section', SpellCounterFacts::EXTRACTOR));
        }

        return SpellCounterFacts::fromArray($facts[SpellCounterFacts::EXTRACTOR]);
    }
}
