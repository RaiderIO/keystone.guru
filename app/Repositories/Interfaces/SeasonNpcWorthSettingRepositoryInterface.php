<?php

namespace App\Repositories\Interfaces;

use App\Models\SeasonNpcWorthSetting;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method SeasonNpcWorthSetting                  create(array<string, mixed> $attributes)
 * @method SeasonNpcWorthSetting|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method SeasonNpcWorthSetting                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method SeasonNpcWorthSetting                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                                   save(SeasonNpcWorthSetting $model)
 * @method bool                                   update(SeasonNpcWorthSetting $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                                   delete(SeasonNpcWorthSetting $model)
 * @method Collection<int, SeasonNpcWorthSetting> all()
 * @method bool                                   exists(array<string, mixed> $columns)
 */
interface SeasonNpcWorthSettingRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * The season's own key level brackets as stored, or null when it has none.
     *
     * @return list<int>|null
     */
    public function getKeyLevelBrackets(int $seasonId): ?array;

    /**
     * The own key level brackets of every given season that has them.
     *
     * @param  array<int, int>       $seasonIds
     * @return array<int, list<int>> season id => brackets
     */
    public function getKeyLevelBracketsBySeasonId(array $seasonIds): array;

    /**
     * Stores the season's own key level brackets, or removes them when null.
     *
     * @param list<int>|null $keyLevelBrackets
     */
    public function setKeyLevelBrackets(int $seasonId, ?array $keyLevelBrackets): void;
}
