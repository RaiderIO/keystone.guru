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

        $hidden = $this->spellRepository->hideAsDuplicate($keptIdByHiddenId);
        $this->forgetCandidateCount();

        return $hidden;
    }

    public function getSpellShownInstead(Spell $hiddenSpell): ?Spell
    {
        $name        = mb_strtolower(trim((string)$hiddenSpell->getTranslatedName('en_US')));
        $shownSpells = $this->spellRepository->getVisibleOnNpcsOf($hiddenSpell)
            ->filter(static fn(Spell $spell): bool => mb_strtolower(trim((string)$spell->getTranslatedName('en_US'))) === $name);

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
        $this->spellRepository->setVisibilityByAdmin($shownSpellIds, false);
        $this->spellRepository->setVisibilityByAdmin($hiddenSpellIds, true);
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
     * @param  Collection<int, Spell> $spells Keyed by spell id
     * @return array<int, string>
     */
    private function getNamesBySpellId(Collection $spells): array
    {
        return $spells->map(static fn(Spell $spell): string => (string)$spell->getTranslatedName('en_US'))->all();
    }
}
