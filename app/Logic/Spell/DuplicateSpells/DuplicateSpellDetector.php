<?php

namespace App\Logic\Spell\DuplicateSpells;

use App\Models\Spell\Spell;
use App\Service\Spell\Description\Dtos\SpellDescriptionValueKind;
use Illuminate\Support\Collection;

/**
 * Finds same-name spells on one NPC and decides which of them can be hidden for everyone.
 *
 * A spell without a cast time can be hidden when a spell with one is the same ability according to the game client (both
 * show the description of the same spell), reads the same and says everything else the hidden one says, and is on every NPC that has the hidden
 * one. Between two spells without a cast time nothing says which one players know: MDT often lists the other one.
 */
class DuplicateSpellDetector
{
    /** A description that only repeats the one of another spell */
    private const string DESCRIPTION_REFERENCE_REGEX = '/^\s*\$@spelldesc(\d+)\s*$/';

    private const array MILLISECONDS_BY_UNIT = [
        'sec' => 1000,
        'min' => 60000,
    ];

    /**
     * @param  Collection<int, Spell>               $spells          The visible spells NPCs have, keyed by spell id
     * @param  array<int, string>                   $namesBySpellId
     * @param  array<int, array<int, int>>          $npcIdsBySpellId
     * @return Collection<int, DuplicateSpellGroup> Ordered by name
     */
    public function detect(Collection $spells, array $namesBySpellId, array $npcIdsBySpellId): Collection
    {
        // An Eloquent collection's only() and diffKeys() drop the keys
        return $spells->toBase()
            ->filter(static fn(Spell $spell): bool => trim($namesBySpellId[$spell->id] ?? '') !== '' && isset($npcIdsBySpellId[$spell->id]))
            ->groupBy(fn(Spell $spell): string => $this->normalizeName($namesBySpellId[$spell->id]), true)
            ->filter(static fn(Collection $sameName): bool => $sameName->count() > 1)
            ->sortKeys(SORT_STRING)
            ->map(function (Collection $sameName) use ($namesBySpellId, $npcIdsBySpellId): ?DuplicateSpellGroup {
                $npcIds  = array_intersect_key($npcIdsBySpellId, $sameName->all());
                $doubled = $this->getDoubledSpells($sameName, $npcIds);
                if ($doubled->isEmpty()) {
                    return null;
                }

                $keptIdByHiddenId = $this->getKeptIdByHiddenId($doubled, $npcIds);
                $visibleSpells    = $sameName->diffKeys($keptIdByHiddenId);
                $undecidedSpells  = $this->getDoubledSpells($visibleSpells, $npcIds, true);

                return new DuplicateSpellGroup(
                    trim($namesBySpellId[$doubled->firstOrFail()->id]),
                    $doubled->sortKeys(),
                    array_intersect_key($npcIds, $doubled->all()),
                    $keptIdByHiddenId,
                    $undecidedSpells->sortKeys(),
                    $this->getLastOfNpcIds($undecidedSpells, array_intersect_key($npcIds, $visibleSpells->all())),
                );
            })
            ->filter()
            ->values();
    }

    /**
     * The hidden duplicates that left an NPC without a visible spell of their name, because the NPC got or lost a spell
     * after they were hidden.
     *
     * @param  Collection<int, Spell>      $hiddenSpells    Keyed by spell id
     * @param  Collection<int, Spell>      $visibleSpells   Keyed by spell id
     * @param  array<int, string>          $namesBySpellId
     * @param  array<int, array<int, int>> $npcIdsBySpellId
     * @return array<int, array<int, int>> The ids of those NPCs, keyed by hidden spell id
     */
    public function detectMissing(Collection $hiddenSpells, Collection $visibleSpells, array $namesBySpellId, array $npcIdsBySpellId): array
    {
        $visibleNpcIdsByName = [];
        foreach ($visibleSpells as $spell) {
            $name                       = $this->normalizeName($namesBySpellId[$spell->id] ?? '');
            $visibleNpcIdsByName[$name] = ($visibleNpcIdsByName[$name] ?? []) + array_flip($npcIdsBySpellId[$spell->id] ?? []);
        }

        $missing = [];
        foreach ($hiddenSpells as $spell) {
            $visibleNpcIds        = $visibleNpcIdsByName[$this->normalizeName($namesBySpellId[$spell->id] ?? '')] ?? [];
            $missing[$spell->id] = array_values(array_filter(
                $npcIdsBySpellId[$spell->id] ?? [],
                static fn(int $npcId): bool => !isset($visibleNpcIds[$npcId]),
            ));
        }

        return array_filter($missing);
    }

    private function normalizeName(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    /**
     * The spells that share an NPC with another one of the same name.
     *
     * @param  Collection<int, Spell>      $sameName
     * @param  array<int, array<int, int>> $npcIdsBySpellId
     * @return Collection<int, Spell>
     */
    private function getDoubledSpells(Collection $sameName, array $npcIdsBySpellId, bool $skipSetByAdmin = false): Collection
    {
        $spellIdsByNpcId = [];
        foreach ($sameName as $spell) {
            foreach ($npcIdsBySpellId[$spell->id] as $npcId) {
                $spellIdsByNpcId[$npcId][] = $spell->id;
            }
        }

        $doubledIds = [];
        foreach ($spellIdsByNpcId as $spellIds) {
            $isSetByAdmin = $skipSetByAdmin
                && $sameName->only($spellIds)->every(static fn(Spell $spell): bool => $spell->visibility_set_by_admin_at !== null);
            if (count($spellIds) > 1 && !$isSetByAdmin) {
                $doubledIds = [...$doubledIds, ...$spellIds];
            }
        }

        return $sameName->only($doubledIds);
    }

    /**
     * @param  Collection<int, Spell>      $undecidedSpells
     * @param  array<int, array<int, int>> $npcIdsBySpellId The NPCs of every visible spell of the name
     * @return array<int, array<int, int>>
     */
    private function getLastOfNpcIds(Collection $undecidedSpells, array $npcIdsBySpellId): array
    {
        $spellCountByNpcId = array_count_values(array_merge(...array_values($npcIdsBySpellId)));

        return array_filter($undecidedSpells->map(static fn(Spell $spell): array => array_values(array_filter(
            $npcIdsBySpellId[$spell->id],
            static fn(int $npcId): bool => $spellCountByNpcId[$npcId] === 1,
        )))->all());
    }

    /**
     * @param  Collection<int, Spell>      $spells
     * @param  array<int, array<int, int>> $npcIdsBySpellId
     * @return array<int, int>
     */
    private function getKeptIdByHiddenId(Collection $spells, array $npcIdsBySpellId): array
    {
        // What an NPC casts and what that cast then does are separate spells; only the cast has a cast time
        [$casts, $effects] = $spells->sortKeys()->partition(static fn(Spell $spell): bool => $spell->cast_time > 0);

        $keptIdByHiddenId = [];
        foreach ($effects as $effect) {
            // A selectable spell is one a player can assign to a pull
            if ($effect->selectable || $effect->visibility_set_by_admin_at !== null) {
                continue;
            }

            $kept = $casts->first(
                fn(Spell $cast): bool => $this->getDifferences($cast, $effect) === []
                && array_diff($npcIdsBySpellId[$effect->id], $npcIdsBySpellId[$cast->id]) === [],
            );
            if ($kept !== null) {
                $keptIdByHiddenId[$effect->id] = $kept->id;
            }
        }

        return $keptIdByHiddenId;
    }

    /**
     * What a visitor can read about `$spell` that is missing from, or different on, `$kept`.
     *
     * @return array<int, DuplicateSpellDifference>
     */
    private function getDifferences(Spell $kept, Spell $spell): array
    {
        $isOnlyOn = static fn(string $column): bool => ((int)$spell->getAttribute($column) & ~(int)$kept->getAttribute($column)) !== 0;

        return array_values(array_filter([
            $this->getDescriptionSpellId($kept) === $this->getDescriptionSpellId($spell) ? null : DuplicateSpellDifference::Ability,
            $this->hasSameDescription($kept, $spell) ? null : DuplicateSpellDifference::Description,
            $isOnlyOn('schools_mask') ? DuplicateSpellDifference::School : null,
            $spell->hasUninformativeDispelType() || $spell->dispel_type === $kept->dispel_type ? null : DuplicateSpellDifference::DispelType,
            (string)$spell->mechanic === '' || $spell->mechanic === $kept->mechanic ? null : DuplicateSpellDifference::Mechanic,
            $spell->characteristic_id === null || $spell->characteristic_id === $kept->characteristic_id ? null : DuplicateSpellDifference::Characteristic,
            (int)$spell->cooldown_ms <= 0 || $spell->cooldown_ms === $kept->cooldown_ms ? null : DuplicateSpellDifference::Cooldown,
            $this->saysDuration($kept, (int)$spell->duration) ? null : DuplicateSpellDifference::Duration,
            $isOnlyOn('miss_types_mask') ? DuplicateSpellDifference::MissTypes : null,
            $isOnlyOn('counters_mask') ? DuplicateSpellDifference::Counters : null,
            $isOnlyOn('bypasses_immunities_mask') ? DuplicateSpellDifference::BypassedImmunities : null,
            $spell->aura && !$kept->aura ? DuplicateSpellDifference::Aura : null,
            $spell->debuff && !$kept->debuff ? DuplicateSpellDifference::Debuff : null,
        ]));
    }

    private function getDescriptionSpellId(Spell $spell): int
    {
        return preg_match(self::DESCRIPTION_REFERENCE_REGEX, (string)$spell->description_template, $matches) === 1
            ? (int)$matches[1]
            : $spell->id;
    }

    /**
     * Whether both read the same, numbers included: spells that share a template are measured separately, so one of
     * them can still show the damage of an earlier season.
     */
    private function hasSameDescription(Spell $kept, Spell $spell): bool
    {
        $texts = static fn(Spell $described): array => array_column($described->description_values ?? [], 'text');

        return trim((string)$kept->description_format) !== ''
            && $kept->description_format === $spell->description_format
            && $texts($kept) === $texts($spell);
    }

    private function saysDuration(Spell $kept, int $duration): bool
    {
        if ($duration <= 0 || $duration === $kept->duration) {
            return true;
        }

        return (int)$kept->duration <= 0 && in_array($duration, $this->getDescribedDurations($kept), true);
    }

    /**
     * The durations the spell's description mentions, in milliseconds.
     *
     * @return array<int, int>
     */
    private function getDescribedDurations(Spell $spell): array
    {
        $durations = [];
        foreach ($spell->description_values ?? [] as $value) {
            if (($value['kind'] ?? null) === SpellDescriptionValueKind::Duration->value
                && preg_match('/^([\d.]+) (sec|min)$/', (string)($value['text'] ?? ''), $matches) === 1
            ) {
                $durations[] = (int)round((float)$matches[1] * self::MILLISECONDS_BY_UNIT[$matches[2]]);
            }
        }

        return $durations;
    }
}
