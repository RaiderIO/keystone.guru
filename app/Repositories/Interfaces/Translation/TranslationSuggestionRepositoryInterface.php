<?php

namespace App\Repositories\Interfaces\Translation;

use App\Models\Translation\TranslationSuggestion;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method TranslationSuggestion                  create(array<string, mixed> $attributes)
 * @method TranslationSuggestion|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method TranslationSuggestion                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method TranslationSuggestion                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                                   save(TranslationSuggestion $model)
 * @method bool                                   update(TranslationSuggestion $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                                   delete(TranslationSuggestion $model)
 * @method Collection<int, TranslationSuggestion> all()
 * @method bool                                   exists(array<string, mixed> $columns)
 */
interface TranslationSuggestionRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * The user's most recent suggestion per key, for the given keys of one locale.
     *
     * @param  array<int, string>                        $keys
     * @return Collection<string, TranslationSuggestion> Keyed by translation key.
     */
    public function getLatestByUserForKeys(int $userId, string $project, string $locale, array $keys): Collection;

    /**
     * One page of the suggestions with an id above `$afterId`, in ascending id order, with their `user` loaded.
     *
     * @param  string|null                            $project Null for every project.
     * @return Collection<int, TranslationSuggestion>
     */
    public function getAfterId(int $afterId, ?string $project, int $limit): Collection;

    /**
     * Deletes the suggestions of one project with an id at or below `$id`.
     *
     * @return int The number of deleted suggestions.
     */
    public function deleteUpToId(int $id, string $project): int;
}
