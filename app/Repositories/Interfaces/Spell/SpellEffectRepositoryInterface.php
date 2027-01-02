<?php

namespace App\Repositories\Interfaces\Spell;

use App\Models\Spell\SpellEffect;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method SpellEffect                  create(array<string, mixed> $attributes)
 * @method SpellEffect|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method SpellEffect                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method SpellEffect                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                         save(SpellEffect $model)
 * @method bool                         update(SpellEffect $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                         delete(SpellEffect $model)
 * @method Collection<int, SpellEffect> all()
 * @method bool                         exists(array<int, string> $columns)
 */
interface SpellEffectRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Inserts the rows, or overwrites the effect with the same spell and effect index.
     *
     * @param array<int, array<string, mixed>> $rows
     */
    public function upsertBySpellIdAndEffectIndex(array $rows): void;

    /**
     * Deletes the effects of one spell, except those with the given indexes. Without any given index it deletes
     * nothing.
     *
     * @param  array<int, int> $effectIndexes
     * @return int             The number of rows deleted
     */
    public function deleteBySpellIdExceptEffectIndexes(int $spellId, array $effectIndexes): int;
}
