<?php

namespace App\Repositories\Database\Spell;

use App\Models\Spell\SpellDungeon;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Spell\SpellDungeonRepositoryInterface;
use Illuminate\Support\Collection;

class SpellDungeonRepository extends DatabaseRepository implements SpellDungeonRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(SpellDungeon::class);
    }

    public function firstOrCreateLink(int $spellId, int $dungeonId): SpellDungeon
    {
        return SpellDungeon::firstOrCreate([
            'spell_id'   => $spellId,
            'dungeon_id' => $dungeonId,
        ]);
    }

    public function insertOrIgnoreLink(int $spellId, int $dungeonId): int
    {
        return SpellDungeon::query()->insertOrIgnore([
            'spell_id'   => $spellId,
            'dungeon_id' => $dungeonId,
        ]);
    }

    public function getLinksBySpellIds(array $spellIds): Collection
    {
        return SpellDungeon::query()
            ->toBase()
            ->whereIn('spell_id', $spellIds)
            ->get(['spell_id', 'dungeon_id']);
    }

    public function deleteBySpellIds(array $spellIds): int
    {
        return SpellDungeon::query()->whereIn('spell_id', $spellIds)->toBase()->delete();
    }
}
