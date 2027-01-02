<?php

namespace App\Repositories\Interfaces\CombatLog;

use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\GameVersion\GameVersion;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method CombatLogNpcEvent                  create(array<string, mixed> $attributes)
 * @method CombatLogNpcEvent|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method CombatLogNpcEvent                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method CombatLogNpcEvent                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                               save(CombatLogNpcEvent $model)
 * @method bool                               update(CombatLogNpcEvent $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                               delete(CombatLogNpcEvent $model)
 * @method Collection<int, CombatLogNpcEvent> all()
 * @method bool                               exists(array<int, string> $columns)
 */
interface CombatLogNpcEventRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Re-point every event from one NPC id to another.
     *
     * @return int The number of rows updated
     */
    public function updateNpcId(int $oldNpcId, int $newNpcId): int;

    /**
     * The most recent events for a single NPC, excluding any event pointing at a hidden spell.
     *
     * @param  Collection<int, int>               $hiddenSpellIds
     * @return Collection<int, CombatLogNpcEvent>
     */
    public function getLatestByNpcId(int $npcId, Collection $hiddenSpellIds, int $limit, ?GameVersion $gameVersion = null): Collection;

    /**
     * The distinct spells the events of a single NPC point at, hidden ones included.
     *
     * @return Collection<int, int>
     */
    public function getSpellIdsByNpcId(int $npcId): Collection;

    /**
     * The distinct calendar days (as `Y-m-d` strings) on which NPC events occurred.
     *
     * @param  Collection<int, int>      $hiddenSpellIds
     * @param  Collection<int, int>|null $npcIds         when given, only these NPCs are considered
     * @return Collection<int, string>
     */
    public function getDistinctEventDates(Collection $hiddenSpellIds, ?Collection $npcIds = null, ?GameVersion $gameVersion = null): Collection;

    /**
     * Every event on any of the given calendar days, newest first.
     *
     * @param  Collection<int, string>            $dates          `Y-m-d` dates
     * @param  Collection<int, int>               $hiddenSpellIds
     * @param  Collection<int, int>|null          $npcIds         when given, only these NPCs are considered
     * @return Collection<int, CombatLogNpcEvent>
     */
    public function getByDates(Collection $dates, Collection $hiddenSpellIds, ?Collection $npcIds = null, ?GameVersion $gameVersion = null): Collection;
}
