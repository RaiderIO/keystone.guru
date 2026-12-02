<?php

namespace App\Repositories\Interfaces\Translation;

use App\Models\Translation\TranslationSuggestion;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;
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
     * The suggestions of a project with an id above `$afterId`, newest first, with their `user` loaded.
     *
     * @param  string|null                            $locale Null for every locale.
     * @param  string|null                            $group  Null for every group, else e.g. view_common.
     * @return Collection<int, TranslationSuggestion>
     */
    public function getNewestFirstAfterId(string $project, ?string $locale, ?string $group, int $afterId): Collection;

    /**
     * One page of the suggestions of a project, newest first, with their `user` loaded.
     *
     * @param  string|null                                      $locale Null for every locale.
     * @param  string|null                                      $group  Null for every group, else e.g. view_common.
     * @param  int|null                                         $maxId  Null for every suggestion, else only ids up to and including it.
     * @return LengthAwarePaginator<int, TranslationSuggestion>
     */
    public function paginateNewestFirst(string $project, ?string $locale, ?string $group, ?int $maxId, int $perPage, int $page): LengthAwarePaginator;

    /**
     * How many suggestions of a project have an id above `$afterId`.
     */
    public function countAfterId(string $project, int $afterId): int;
}
