<?php

namespace App\Repositories\Database\Translation;

use App\Models\Translation\TranslationSuggestion;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Translation\TranslationSuggestionRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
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
    public function getNewestFirstAfterId(string $project, ?string $locale, ?string $group, int $afterId): Collection
    {
        return $this->newestFirstQuery($project, $locale, $group)
            ->where('id', '>', $afterId)
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function paginateNewestFirst(string $project, ?string $locale, ?string $group, ?int $maxId, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->newestFirstQuery($project, $locale, $group)
            ->when($maxId !== null, static fn(Builder $query) => $query->where('id', '<=', $maxId))
            ->paginate($perPage, ['*'], 'page', $page);
    }

    public function countAfterId(string $project, int $afterId): int
    {
        return TranslationSuggestion::query()
            ->where('project', $project)
            ->where('id', '>', $afterId)
            ->count();
    }

    /**
     * @return Builder<TranslationSuggestion>
     */
    private function newestFirstQuery(string $project, ?string $locale, ?string $group): Builder
    {
        return TranslationSuggestion::query()
            ->with('user')
            ->where('project', $project)
            ->when($locale !== null, static fn(Builder $query) => $query->where('locale', $locale))
            ->when($group !== null, static fn(Builder $query) => $query->where('key', 'LIKE', sprintf('%s.%%', addcslashes((string)$group, '%_\\'))))
            ->orderByDesc('id');
    }
}
