<?php

namespace App\Repositories\Interfaces\Spell;

use App\Models\Spell\SpellDungeon;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;
use stdClass;

/**
 * @method SpellDungeon                  create(array<string, mixed> $attributes)
 * @method SpellDungeon|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method SpellDungeon                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method SpellDungeon                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                          save(SpellDungeon $model)
 * @method bool                          update(SpellDungeon $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                          delete(SpellDungeon $model)
 * @method Collection<int, SpellDungeon> all()
 * @method bool                          exists(array<int, string> $columns)
 */
interface SpellDungeonRepositoryInterface extends BaseRepositoryInterface
{
    public function firstOrCreateLink(int $spellId, int $dungeonId): SpellDungeon;

    /**
     * Links a spell to a dungeon; the unique index makes it a no-op when the link exists already.
     *
     * @return int The number of rows inserted
     */
    public function insertOrIgnoreLink(int $spellId, int $dungeonId): int;

    /**
     * The dungeon links of the given spells as plain rows of a spell_id and a dungeon_id.
     *
     * @param  array<int, int>           $spellIds
     * @return Collection<int, stdClass>
     */
    public function getLinksBySpellIds(array $spellIds): Collection;

    /**
     * Deletes every row of the given spells, whatever the dungeon.
     *
     * @param  array<int, int> $spellIds
     * @return int             The number of rows deleted
     */
    public function deleteBySpellIds(array $spellIds): int;
}
