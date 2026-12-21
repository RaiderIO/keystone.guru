<?php

namespace App\Service\Npc;

use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use App\Repositories\Interfaces\Npc\NpcSpellRepositoryInterface;
use App\Service\Npc\Dtos\NpcSpellVisibilityChange;
use Illuminate\Support\Collection;

class NpcSpellVisibilityService implements NpcSpellVisibilityServiceInterface
{
    private const string NAME_LOCALE = 'en_US';

    private const int NPCS_PER_CHUNK = 500;

    public function __construct(
        private readonly NpcSpellRepositoryInterface $npcSpellRepository,
    ) {
    }

    public function hideDuplicateSpells(array $npcIds = [], bool $dryRun = false): Collection
    {
        /** @var Collection<int, NpcSpellVisibilityChange> $changes */
        $changes = collect();

        $this->npcSpellRepository->eachNpcChunkWithSpell($npcIds, self::NPCS_PER_CHUNK, function (Collection $chunk) use ($changes): void {
            $chunk->groupBy('npc_id')->each(function (Collection $npcSpells) use ($changes): void {
                $this->getNameGroups($npcSpells)->each(function (Collection $group, string $spellName) use ($changes): void {
                    foreach ($this->getChangesForGroup($group, $spellName) as $change) {
                        $changes->push($change);
                    }
                });
            });
        });

        if (!$dryRun) {
            foreach ([true, false] as $hiddenForNpc) {
                $this->npcSpellRepository->setHiddenForNpcUnlessManual(
                    $changes->where('hiddenForNpc', $hiddenForNpc)->pluck('npcSpellId'),
                    $hiddenForNpc,
                );
            }
        }

        return $changes->values();
    }

    public function setHiddenForNpcManually(NpcSpell $npcSpell, bool $hiddenForNpc): void
    {
        $this->npcSpellRepository->setHiddenForNpcManually($npcSpell, $hiddenForNpc);
    }

    public function getInformationScore(Spell $spell): int
    {
        return (int)($spell->cast_time > 0)
            + (int)($spell->duration > 0)
            + (int)($spell->cooldown_ms > 0)
            + (int)!empty($spell->description_template)
            + (int)!$spell->hasUninformativeDispelType()
            + (int)!empty($spell->mechanic)
            + (int)($spell->schools_mask > 0)
            + (int)($spell->miss_types_mask > 0)
            + (int)($spell->counters_mask > 0)
            + (int)($spell->bypasses_immunities_mask > 0)
            + (int)($spell->fetched_data_at !== null);
    }

    /**
     * The NPC's spells keyed by lowercased English name. A spell hidden on the map for every NPC does not count, so
     * the NPC keeps a visible spell of that name. A name with one spell left still counts: that spell may be one the
     * detection hid while a since-removed spell of the name was the one kept.
     *
     * @param  Collection<int, NpcSpell>                     $npcSpells
     * @return Collection<string, Collection<int, NpcSpell>>
     */
    private function getNameGroups(Collection $npcSpells): Collection
    {
        return $npcSpells
            ->filter(static fn(NpcSpell $npcSpell) => $npcSpell->spell !== null && !$npcSpell->spell->hidden_on_map)
            ->groupBy(fn(NpcSpell $npcSpell) => $this->getGroupName($npcSpell->spell))
            ->filter(static fn(Collection $group, string $spellName) => $spellName !== '');
    }

    /**
     * @param  Collection<int, NpcSpell>                 $group
     * @return Collection<int, NpcSpellVisibilityChange>
     */
    private function getChangesForGroup(Collection $group, string $spellName): Collection
    {
        // A spell an admin hid for this NPC cannot be the one kept, else the name would vanish from the NPC
        $candidates = $group->reject(static fn(NpcSpell $npcSpell) => $npcSpell->hidden_manually_set_at !== null && $npcSpell->hidden_for_npc);
        if ($candidates->isEmpty()) {
            return collect();
        }

        /** @var NpcSpell $kept */
        $kept = $candidates->sort(fn(NpcSpell $a, NpcSpell $b) => $this->compareInformation($a, $b))->first();

        return $group
            ->filter(static fn(NpcSpell $npcSpell) => $npcSpell->hidden_manually_set_at === null)
            ->filter(static fn(NpcSpell $npcSpell) => $npcSpell->hidden_for_npc !== ($npcSpell->id !== $kept->id))
            ->map(static fn(NpcSpell $npcSpell) => new NpcSpellVisibilityChange(
                $npcSpell->id,
                $npcSpell->npc_id,
                $npcSpell->spell_id,
                $spellName,
                $npcSpell->id !== $kept->id,
                $kept->spell_id,
            ))
            ->values();
    }

    /**
     * Most informative first: highest score, then the longest description template, then the lowest spell id.
     */
    private function compareInformation(NpcSpell $a, NpcSpell $b): int
    {
        return $this->getInformationSortKey($b->spell) <=> $this->getInformationSortKey($a->spell);
    }

    /**
     * @return array{int, int, int}
     */
    private function getInformationSortKey(?Spell $spell): array
    {
        if ($spell === null) {
            return [-1, 0, PHP_INT_MIN];
        }

        return [$this->getInformationScore($spell), mb_strlen($spell->description_template ?? ''), -$spell->id];
    }

    private function getGroupName(?Spell $spell): string
    {
        if ($spell?->name === null) {
            return '';
        }

        return mb_strtolower(trim((string)__($spell->name, [], self::NAME_LOCALE)));
    }
}
