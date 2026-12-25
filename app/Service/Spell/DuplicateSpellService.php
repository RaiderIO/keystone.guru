<?php

namespace App\Service\Spell;

use App\Logic\Spell\DuplicateSpells\DuplicateSpellDetector;
use App\Logic\Spell\DuplicateSpells\DuplicateSpellGroup;
use App\Models\Spell\Spell;
use App\Repositories\Interfaces\Npc\NpcSpellRepositoryInterface;
use App\Repositories\Interfaces\SpellRepositoryInterface;
use App\Service\Cache\CacheServiceInterface;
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
            $spells->map(static fn(Spell $spell): string => (string)$spell->getTranslatedName('en_US'))->all(),
            $this->npcSpellRepository->getNpcIdsBySpellId(),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function hideDuplicates(Collection $groups): int
    {
        $spellIds = $groups
            ->flatMap(static fn(DuplicateSpellGroup $group): array => array_keys($group->keptIdByHiddenId))
            ->values();

        $hidden = $this->spellRepository->hideOnMap($spellIds);
        $this->forgetCandidateCount();

        return $hidden;
    }

    public function getCandidateCount(): int
    {
        return $this->candidateCount ??= (int)$this->cacheService->remember(
            self::CANDIDATE_COUNT_CACHE_KEY,
            fn(): int => $this->getGroups()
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
}
