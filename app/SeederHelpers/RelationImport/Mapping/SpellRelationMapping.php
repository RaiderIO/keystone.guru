<?php

namespace App\SeederHelpers\RelationImport\Mapping;

use App\Models\Spell\Spell;
use App\SeederHelpers\RelationImport\Parsers\Attribute\DefaultAttributeParser;
use App\SeederHelpers\RelationImport\Parsers\Attribute\JsonAttributeParser;
use App\SeederHelpers\RelationImport\Parsers\Attribute\TimestampAttributeParser;
use App\SeederHelpers\RelationImport\Parsers\Relation\SpellSpellEffectsRelationParser;
use App\SeederHelpers\RelationImport\Parsers\Relation\SpellSpellSpecializationsRelationParser;

class SpellRelationMapping extends RelationMapping
{
    /**
     * {@inheritDoc}
     */
    public function __construct()
    {
        parent::__construct('spells.json', Spell::class);

        $this->setAttributeParsers(collect([
            new DefaultAttributeParser(array_fill_keys(Spell::EXPORTED_WHEN_SET_COLUMNS, null)),
            new TimestampAttributeParser(),
            new JsonAttributeParser(['description_values']),
        ]));

        $this->setPreSaveRelationParsers(collect([
            new SpellSpellEffectsRelationParser(),
            new SpellSpellSpecializationsRelationParser(),
        ]));
    }

    /**
     * The combat-log-derived columns are no longer present in spells.json. Preserving them copies the
     * live values into the temp table before the swap, so a re-seed does not null the per-environment
     * combat-log data. Kept in lockstep with what the export hides via the shared constant - listing
     * them by hand here is what let `counters_mask` and `bypasses_immunities_mask` be wiped by every
     * deploy's `db:seed` (#4033).
     */
    #[\Override]
    public function getPreservedColumns(): array
    {
        return Spell::COMBAT_LOG_DERIVED_COLUMNS;
    }

    /**
     * An admin who shows or hides a spell in this environment keeps that choice, unless the file holds a later one.
     */
    #[\Override]
    public function getPreservedChoices(): array
    {
        return ['visibility_set_by_admin_at' => ['hidden_on_map', 'duplicate_of_spell_id']];
    }
}
