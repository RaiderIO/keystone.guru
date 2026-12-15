<?php

namespace App\Service\CombatLog\DataExtractors\SpellCounter;

use App\Models\Spell\Spell;
use App\Models\Spell\SpellDispelType;
use App\Models\Spell\SpellMechanic;
use App\Service\CombatLog\DataExtractors\SpellCounters\SpellCounterDefinitionInterface;
use App\Service\CombatLog\DataExtractors\SpellCounters\SpellCounterDefinitions;
use Illuminate\Support\Collection;
use Str;

/**
 * What the SpellCounter facts need besides the combat log, as plain data: the counter definitions, and per spell
 * only the catalog columns that can change a decision - a positive duration, a loss-of-control mechanic, or a
 * dispel type some definition cannot strip. A spell without an entry behaves like one the catalog lacks.
 *
 * @phpstan-type DefinitionRow array{drops_threat: bool, property: string, trigger_aura_spell_ids: list<int>, trigger_cast_spell_ids: list<int>, unstrippable_dispel_types: list<string>}
 * @phpstan-type SpellRow array{cast_disturbing: bool, dispel_type: string|null, duration_ms: int|null}
 */
final readonly class SpellCounterReference
{
    /**
     * Debuff mechanics that plausibly explain an NPC abandoning a cast (loss of control). Damage and utility debuffs
     * (bleeds, Judgment, Consecration, ...) land on trash NPCs near-constantly mid-combat and must not veto signature
     * C, or it would never fire in practice.
     *
     * @var list<SpellMechanic>
     */
    public const array CAST_DISTURBING_MECHANICS = [
        SpellMechanic::Asleep,
        SpellMechanic::Banished,
        SpellMechanic::Charmed,
        SpellMechanic::Disoriented,
        SpellMechanic::Fleeing,
        SpellMechanic::Frozen,
        SpellMechanic::Gripped,
        SpellMechanic::Horrified,
        SpellMechanic::Incapacitated,
        SpellMechanic::Interrupted,
        SpellMechanic::Polymorphed,
        SpellMechanic::Sapped,
        SpellMechanic::Shackled,
        SpellMechanic::Silenced,
        SpellMechanic::Stunned,
        SpellMechanic::Turned,
    ];

    /**
     * @param list<DefinitionRow>  $definitions in {@see SpellCounterDefinitions::all()} order
     * @param array<int, SpellRow> $spells      spell id => its decision-relevant columns
     */
    public function __construct(
        public array $definitions = [],
        public array $spells = [],
    ) {
    }

    /**
     * @param Collection<int, Spell> $catalog
     */
    public static function fromCatalog(Collection $catalog): self
    {
        $definitions = self::definitionsFromCode();

        $unstrippableDispelTypes = [];
        foreach ($definitions as $definition) {
            foreach ($definition['unstrippable_dispel_types'] as $dispelType) {
                $unstrippableDispelTypes[$dispelType] = true;
            }
        }

        $castDisturbingMechanics = [];
        foreach (self::CAST_DISTURBING_MECHANICS as $mechanic) {
            $castDisturbingMechanics[$mechanic->translationKey()] = true;
        }

        $spells = [];
        foreach ($catalog as $spellId => $spell) {
            $attributes = $spell->getAttributes();

            $duration = $attributes['duration'] ?? null;
            $duration = $duration === null ? null : (int)$duration;

            $mechanic       = $attributes['mechanic'] ?? null;
            $castDisturbing = is_string($mechanic) && isset($castDisturbingMechanics[$mechanic]);

            $dispelType = $attributes['dispel_type'] ?? null;
            // Rows predating the translation-key migration still hold the bare value, so compare on that
            $dispelType = is_string($dispelType) ? Str::after($dispelType, SpellDispelType::TRANSLATION_KEY_PREFIX) : null;
            $dispelType = $dispelType !== null && isset($unstrippableDispelTypes[$dispelType]) ? $dispelType : null;

            if (($duration === null || $duration <= 0) && !$castDisturbing && $dispelType === null) {
                continue;
            }

            $spells[(int)$spellId] = [
                'cast_disturbing' => $castDisturbing,
                'dispel_type'     => $dispelType,
                'duration_ms'     => $duration !== null && $duration > 0 ? $duration : null,
            ];
        }

        ksort($spells);

        return new self($definitions, $spells);
    }

    /**
     * @return list<DefinitionRow>
     */
    public static function definitionsFromCode(): array
    {
        return array_values(SpellCounterDefinitions::all()
            ->map(static fn(SpellCounterDefinitionInterface $definition) => [
                'drops_threat'              => $definition->dropsThreat(),
                'property'                  => $definition->getProperty()->value,
                'trigger_aura_spell_ids'    => array_values(array_map(intval(...), $definition->getTriggerAuraSpellIds())),
                'trigger_cast_spell_ids'    => array_values(array_map(intval(...), $definition->getTriggerCastSpellIds())),
                'unstrippable_dispel_types' => array_values(array_map(strval(...), $definition->getUnstrippableDebuffDispelTypes())),
            ])
            ->all());
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $definitions = [];
        foreach ($data['definitions'] ?? [] as $definition) {
            $definitions[] = [
                'drops_threat'              => (bool)$definition['drops_threat'],
                'property'                  => (string)$definition['property'],
                'trigger_aura_spell_ids'    => array_values(array_map(intval(...), $definition['trigger_aura_spell_ids'])),
                'trigger_cast_spell_ids'    => array_values(array_map(intval(...), $definition['trigger_cast_spell_ids'])),
                'unstrippable_dispel_types' => array_values(array_map(strval(...), $definition['unstrippable_dispel_types'])),
            ];
        }

        $spells = [];
        foreach ($data['spells'] ?? [] as $spellId => $spell) {
            $spells[(int)$spellId] = [
                'cast_disturbing' => (bool)$spell['cast_disturbing'],
                'dispel_type'     => $spell['dispel_type'] === null ? null : (string)$spell['dispel_type'],
                'duration_ms'     => $spell['duration_ms'] === null ? null : (int)$spell['duration_ms'],
            ];
        }

        return new self($definitions, $spells);
    }

    /**
     * @return array{definitions: list<DefinitionRow>, spells: object}
     */
    public function toArray(): array
    {
        $spells = $this->spells;
        ksort($spells, SORT_STRING);

        return [
            'definitions' => $this->definitions,
            'spells'      => (object)$spells,
        ];
    }
}
