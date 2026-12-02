<?php

namespace App\Repositories\Database\Translation;

use App\Models\Translation\TranslationSuggestion;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Translation\TranslationSuggestionRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class TranslationSuggestionRepository extends DatabaseRepository implements TranslationSuggestionRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(TranslationSuggestion::class);
    }

    /**
     * {@inheritDoc}
     */
    public function getLatestByUserForKeys(int $userId, string $project, string $locale, array $keys): Collection
    {
        /** @var Collection<string, TranslationSuggestion> $result */
        $result = TranslationSuggestion::query()
            ->where('user_id', $userId)
            ->where('project', $project)
            ->where('locale', $locale)
            ->whereIn('key', $keys)
            ->orderBy('id')
            ->get()
            ->keyBy('key');

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function getNewestFirst(string $project, ?string $locale, ?string $group): Collection
    {
        return TranslationSuggestion::query()
            ->with('user')
            ->where('project', $project)
            ->when($locale !== null, static fn(Builder $query) => $query->where('locale', $locale))
            ->when($group !== null, static fn(Builder $query) => $query->where('key', 'LIKE', sprintf('%s.%%', addcslashes((string)$group, '%_\\'))))
            ->orderByDesc('id')
            ->get();
    }

    public function countAfterId(string $project, int $afterId): int
    {
        return TranslationSuggestion::query()
            ->where('project', $project)
            ->where('id', '>', $afterId)
            ->count();
    }
}
