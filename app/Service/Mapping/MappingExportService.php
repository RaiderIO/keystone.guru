<?php

namespace App\Service\Mapping;

use App\Models\Spell\Spell;
use App\Models\Spell\SpellDescriptionTranslation;
use App\Models\Spell\SpellTuningBuild;
use App\Models\Spell\SpellTuningChange;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use App\Repositories\Interfaces\Spell\SpellDescriptionTranslationRepositoryInterface;
use App\Repositories\Interfaces\Spell\SpellTuningBuildRepositoryInterface;
use App\Repositories\Interfaces\Spell\SpellTuningChangeRepositoryInterface;
use App\Repositories\Interfaces\SpellRepositoryInterface;
use App\Service\WagoTools\GameLocale;

class MappingExportService implements MappingExportServiceInterface
{
    public function __construct(
        private readonly SpellRepositoryInterface                       $spellRepository,
        private readonly NpcRepositoryInterface                         $npcRepository,
        private readonly SpellDescriptionTranslationRepositoryInterface $spellDescriptionTranslationRepository,
        private readonly SpellTuningBuildRepositoryInterface            $spellTuningBuildRepository,
        private readonly SpellTuningChangeRepositoryInterface           $spellTuningChangeRepository,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function serializeSpells(): array
    {
        // The effects are eager loaded (rather than lazily accessed) so they are serialized into the
        // spells.json output - they are inferred from the game client's data, so every environment has
        // to be told about them rather than deriving them itself.
        $spells = $this->spellRepository->getAllForMappingExport();
        foreach ($spells as $spell) {
            $spell->spellEffects->makeHidden(['id', 'spell_id', 'spell']);
            $spell->spellSpecializations->makeHidden(['id', 'spell_id']);

            // icon_url, wowhead_url and wowhead_tooltip_data are computed accessors in Spell::$appends,
            // not columns - every entry in that list must be hidden here or it lands in the seeder file.
            // The combat-log-derived columns must not round-trip through the git seeders either; they are
            // re-applied per environment from the combatlog pipeline, and SpellRelationMapping preserves
            // them across a re-seed from the same constant.
            $spell->makeHidden([
                'icon_url',
                'wowhead_url',
                'wowhead_tooltip_data',
                'tooltip_data',
                ...Spell::COMBAT_LOG_DERIVED_COLUMNS,
            ]);
            $spell->makeHidden(array_filter(
                Spell::EXPORTED_WHEN_SET_COLUMNS,
                static fn(string $column): bool => $spell->getAttribute($column) === null,
            ));
        }

        return $spells->toArray();
    }

    /**
     * {@inheritDoc}
     */
    public function serializeNpcs(): array
    {
        // Save all NPCs which aren't directly tied to a dungeon. Their relations are eager loaded
        // (rather than lazily accessed) so they are serialized into the npcs.json output.
        $npcs = $this->npcRepository->getAllForMappingExport();

        foreach ($npcs as $npc) {
            // wowhead_url is a computed accessor in Npc::$appends, not a column, and it now depends on
            // the mapping version being viewed - a value frozen into the seeder file would be a guess
            $npc->makeHidden([
                'enemy_portrait_url',
                'wowhead_url',
            ]);
            $npc->npcBolsteringWhitelists->makeHidden(['whitelistNpc']);
            foreach ($npc->npcDungeons as $npcDungeon) {
                $npcDungeon->makeHidden(['dungeon']);
            }
        }

        return $npcs->toArray();
    }

    /**
     * {@inheritDoc}
     */
    public function serializeSpellDescriptionTranslations(GameLocale $locale): array
    {
        // The id is assigned on insert by whichever environment loads the file; leaving it out keeps the
        // file from churning on every re-run, and the explicit order keeps it deterministic.
        $translations = $this->spellDescriptionTranslationRepository->getForLocale($locale)
            ->each(static fn(SpellDescriptionTranslation $translation) => $translation->makeHidden(['id']));

        return $translations->toArray();
    }

    /**
     * {@inheritDoc}
     */
    public function serializeSpellTuningBuilds(): array
    {
        // Same as the changes: no ids, so the file only churns when the data does
        return $this->spellTuningBuildRepository->getAllForMappingExport()
            ->each(static fn(SpellTuningBuild $build) => $build->makeHidden(['id']))
            ->toArray();
    }

    /**
     * {@inheritDoc}
     */
    public function serializeSpellTuningChanges(): array
    {
        // The id is assigned on insert by whichever environment loads the file; leaving it out keeps the
        // file from churning on every re-run, and the explicit order keeps it deterministic.
        $changes = $this->spellTuningChangeRepository->getAllForMappingExport()
            ->each(static fn(SpellTuningChange $change) => $change->makeHidden(['id']));

        return $changes->toArray();
    }
}
