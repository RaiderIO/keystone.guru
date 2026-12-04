<?php

namespace App\Repositories\Database\Translation;

use App\Models\Translation\TranslationSuggestion;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Translation\TranslationSuggestionRepositoryInterface;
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
    public function getAfterId(int $afterId, ?string $project, int $limit): Collection
    {
        return TranslationSuggestion::query()
            ->with('user')
            ->where('id', '>', $afterId)
            ->when($project !== null, static fn($query) => $query->where('project', $project))
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function deleteUpToId(int $id, string $project): int
    {
        return TranslationSuggestion::query()
            ->where('project', $project)
            ->where('id', '<=', $id)
            ->delete();
    }
}
