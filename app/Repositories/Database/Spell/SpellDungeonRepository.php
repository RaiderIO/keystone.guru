<?php

namespace App\Repositories\Database\Spell;

use App\Models\Spell\SpellDungeon;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Spell\SpellDungeonRepositoryInterface;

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

    public function deleteBySpellIds(array $spellIds): int
    {
        return SpellDungeon::query()->whereIn('spell_id', $spellIds)->toBase()->delete();
    }
}
