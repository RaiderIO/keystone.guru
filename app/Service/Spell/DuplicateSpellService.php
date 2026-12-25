<?php

namespace App\Service\Spell;

use App\Logic\Spell\DuplicateSpells\DuplicateSpellDetector;
use App\Logic\Spell\DuplicateSpells\DuplicateSpellGroup;
use App\Logic\Spell\DuplicateSpells\MissingSpell;
use App\Models\Spell\Spell;
use App\Repositories\Interfaces\Npc\NpcSpellRepositoryInterface;
use App\Repositories\Interfaces\SpellRepositoryInterface;
use App\Service\Cache\CacheServiceInterface;
use App\Service\MDT\MDTNpcSpellServiceInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DuplicateSpellService implements DuplicateSpellServiceInterface
{
    private const string CANDIDATE_COUNT_CACHE_KEY = 'duplicate_spell_candidate_count';

    private const string CANDIDATE_COUNT_TTL = '1 hour';

    private ?int $candidateCount = null;

    public function __construct(
        private readonly SpellRepositoryInterface    $spellRepository,
        private readonly NpcSpellRepositoryInterface $npcSpellRepository,
        private readonly CacheServiceInterface       $cacheService,
        private readonly MDTNpcSpellServiceInterface $mdtNpcSpellService,
        private readonly DuplicateSpellDetector      $duplicateSpellDetector,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function getGroups(): Collection
    {
        $spells = $this->spellRepository->getVisibleWithNpc();

        return $this->duplicateSpellDetector->detect(
            $spells,
            $this->getNamesBySpellId($spells),
            $this->npcSpellRepository->getNpcIdsBySpellId(),
            $this->mdtNpcSpellService->getListedSpellIds(),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function getMissing(): Collection
    {
        $hiddenSpells = $this->spellRepository->getHiddenAsDuplicate();
        if ($hiddenSpells->isEmpty()) {
            return new Collection();
        }

        $visibleSpells = $this->spellRepository->getVisibleWithNpc();
        $npcIds        = $this->duplicateSpellDetector->detectMissing(
            $hiddenSpells,
            $visibleSpells,
            $this->getNamesBySpellId($hiddenSpells) + $this->getNamesBySpellId($visibleSpells),
            $this->npcSpellRepository->getNpcIdsBySpellId(),
        );

        return new Collection($npcIds)->map(static fn(array $missingNpcIds, int $spellId): MissingSpell => new MissingSpell(
            $hiddenSpells[$spellId],
            $missingNpcIds,
        ));
    }

    /**
     * {@inheritDoc}
     */
    public function hideDuplicates(Collection $groups): int
    {
        $keptIdByHiddenId = [];
        foreach ($groups as $group) {
            $keptIdByHiddenId += $group->keptIdByHiddenId;
        }

        $hidden = DB::transaction(function () use ($keptIdByHiddenId): int {
            // First in the transaction, as in saveChoice(): an admin may have hidden a kept spell since the detection
            $this->spellRepository->lockForUpdate(new Collection($keptIdByHiddenId)->merge(array_keys($keptIdByHiddenId))->unique());

            $visibleSpells = $this->spellRepository->getVisibleWithNpc();

            return $this->spellRepository->hideAsDuplicate(
                array_filter($keptIdByHiddenId, static fn(int $keptId): bool => $visibleSpells->has($keptId)),
            );
        }, 3);
        $this->forgetCandidateCount();

        return $hidden;
    }

    public function getSpellShownInstead(Spell $hiddenSpell): ?Spell
    {
        $name        = $this->getComparableName($hiddenSpell);
        $shownSpells = $this->spellRepository->getVisibleOnNpcsOf($hiddenSpell)
            ->filter(fn(Spell $spell): bool => $this->getComparableName($spell) === $name);

        return $shownSpells->count() === 1 ? $shownSpells->first() : null;
    }

    /**
     * {@inheritDoc}
     */
    public function getNpcIdsLeftWithout(Collection $shownSpellIds, Collection $hiddenSpellIds): array
    {
        $hiddenSpells  = $this->spellRepository->findAllById($hiddenSpellIds)->keyBy('id');
        $visibleSpells = $this->spellRepository->getVisibleWithNpc()
            ->union($this->spellRepository->findAllById($shownSpellIds)->keyBy('id'))
            ->forget($hiddenSpellIds->all());

        $npcIds = $this->duplicateSpellDetector->detectMissing(
            $hiddenSpells,
            $visibleSpells,
            $this->getNamesBySpellId($hiddenSpells) + $this->getNamesBySpellId($visibleSpells),
            $this->npcSpellRepository->getNpcIdsBySpellId(),
        );

        return array_values(array_unique(array_merge(...$npcIds)));
    }

    /**
     * {@inheritDoc}
     */
    public function saveChoice(Collection $shownSpellIds, Collection $hiddenSpellIds): void
    {
        $groupSpellIds = $this->getSpellIdsOfSameNames($shownSpellIds->merge($hiddenSpellIds));

        DB::transaction(function () use ($shownSpellIds, $hiddenSpellIds, $groupSpellIds): void {
            // First in the transaction: a plain read before it would fix the snapshot the check below reads from
            $this->spellRepository->lockForUpdate($groupSpellIds);

            $npcIds = $this->getNpcIdsLeftWithout($shownSpellIds, $hiddenSpellIds);
            if ($npcIds !== []) {
                throw ValidationException::withMessages([
                    'hidden' => __('view_admin.tools.npc.duplicatespells.npc_left_without', ['npcs' => implode(', ', $npcIds)]),
                ]);
            }

            $this->spellRepository->setVisibilityByAdmin($shownSpellIds, false);
            $this->spellRepository->setVisibilityByAdmin($hiddenSpellIds, true);
        }, 3);

        $this->forgetCandidateCount();
    }

    public function getCandidateCount(): int
    {
        return $this->candidateCount ??= (int)$this->cacheService->remember(
            self::CANDIDATE_COUNT_CACHE_KEY,
            fn(): int => $this->getMissing()->count() + $this->getGroups()
                ->filter(static fn(DuplicateSpellGroup $group): bool => $group->isCandidate())
                ->count(),
            self::CANDIDATE_COUNT_TTL,
        );
    }

    public function forgetCandidateCount(): void
    {
        $this->candidateCount = null;
        Cache::forget(self::CANDIDATE_COUNT_CACHE_KEY);
    }

    /**
     * The given spells and every visible spell an NPC has under one of their names.
     *
     * @param  Collection<int, int> $spellIds
     * @return Collection<int, int>
     */
    private function getSpellIdsOfSameNames(Collection $spellIds): Collection
    {
        $names = $this->spellRepository->findAllById($spellIds)
            ->mapWithKeys(fn(Spell $spell): array => [$this->getComparableName($spell) => true]);

        return $this->spellRepository->getVisibleWithNpc()
            ->filter(fn(Spell $spell): bool => $names->has($this->getComparableName($spell)))
            ->keys()
            ->merge($spellIds)
            ->unique()
            ->values();
    }

    private function getComparableName(Spell $spell): string
    {
        return mb_strtolower(trim((string)$spell->getTranslatedName('en_US')));
    }

    /**
     * @param  Collection<int, Spell> $spells Keyed by spell id
     * @return array<int, string>
     */
    private function getNamesBySpellId(Collection $spells): array
    {
        return $spells->map(static fn(Spell $spell): string => (string)$spell->getTranslatedName('en_US'))->all();
    }
}
