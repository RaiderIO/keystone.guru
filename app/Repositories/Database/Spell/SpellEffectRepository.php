<?php

namespace App\Repositories\Database\Spell;

use App\Models\Spell\SpellEffect;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Spell\SpellEffectRepositoryInterface;

class SpellEffectRepository extends DatabaseRepository implements SpellEffectRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(SpellEffect::class);
    }

    public function upsertBySpellIdAndEffectIndex(array $rows): void
    {
        SpellEffect::query()->upsert($rows, ['spell_id', 'effect_index']);
    }

    public function deleteBySpellIdExceptEffectIndexes(int $spellId, array $effectIndexes): int
    {
        // whereNotIn() with an empty list matches every row
        if ($effectIndexes === []) {
            return 0;
        }

        return SpellEffect::query()
            ->where('spell_id', $spellId)
            ->whereNotIn('effect_index', $effectIndexes)
            ->delete();
    }
}
