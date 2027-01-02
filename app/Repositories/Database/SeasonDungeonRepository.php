<?php

namespace App\Repositories\Database;

use App\Models\SeasonDungeon;
use App\Repositories\Interfaces\SeasonDungeonRepositoryInterface;
use Illuminate\Support\Collection;

class SeasonDungeonRepository extends DatabaseRepository implements SeasonDungeonRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(SeasonDungeon::class);
    }

    public function getDungeonIds(): Collection
    {
        return SeasonDungeon::query()->distinct()->orderBy('dungeon_id')->pluck('dungeon_id');
    }

    public function getAllOrderedById(): Collection
    {
        return SeasonDungeon::without(['season', 'dungeon'])
            ->orderBy('id')
            ->get();
    }
}
