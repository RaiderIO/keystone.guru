<?php
/**
 * Created by PhpStorm.
 * User: wouterk
 * Date: 20-11-2018
 * Time: 15:22
 */

namespace App\Logic\Datatables\ColumnHandler\DungeonRoutes;

use App\Logic\Datatables\ColumnHandler\DatatablesColumnHandler;
use App\Logic\Datatables\DatatablesHandler;
use App\Models\GameServerRegion;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Database\Eloquent\Builder;

class DungeonRouteAffixesColumnHandler extends DatatablesColumnHandler
{
    public function __construct(
        DatatablesHandler                                 $dtHandler,
        private readonly SeasonServiceInterface           $seasonService,
        private readonly SeasonAffixGroupServiceInterface $seasonAffixGroupService,
        private readonly GameServerRegion                 $region,
    ) {
        parent::__construct($dtHandler, 'affixes.id');
    }

    protected function applyFilter(
        Builder $subBuilder,
        Builder $orderBuilder,
                $columnData,
                $order,
                $generalSearch,
    ): void {
        $affixIds = $columnData['search']['value'] ?? [];
        // A select that isn't rendered for the current view sends the literal string 'undefined'
        // instead of omitting the param
        if (!is_array($affixIds)) {
            $affixIds = [];
        }
        if (!empty($affixIds)) {
            $subBuilder->whereHas('affixes', static function ($query) use (&$affixIds) {
                /** @var $query Builder */
                $query->whereIn('affix_groups.id', $affixIds);
            });
        }

        // Only order
        if ($order !== null) {
            $currentSeason = $this->seasonService->getCurrentSeason(null, $this->region);
            if ($currentSeason === null) {
                return;
            }

            // Order by the current affix on top, otherwise by ID
            $currentAffixId = $this->seasonAffixGroupService->getCurrentAffixGroup($currentSeason, $this->region)?->id;
            if ($currentAffixId === null) {
                return;
            }

            // In order to sort by another table, join it
            // $builder->leftJoin('dungeon_route_affix_groups', 'dungeon_routes.id', '=', 'dungeon_route_affix_groups.dungeon_route_id');
            // Then sort by current affix ID on top, THEN sort by ID ascending
            if ($order['dir'] === 'asc') {
                $orderBuilder->orderByRaw(
                    '(select if(MIN(ag.affix_group_id) is null, 10000, if(MAX(ag.affix_group_id = ?), -1, MIN(ag.affix_group_id)))
                    from dungeon_route_affix_groups ag where ag.dungeon_route_id = dungeon_routes.id)',
                    [$currentAffixId],
                );
            } else {
                $orderBuilder->orderByRaw(
                    '(select if(MIN(ag.affix_group_id) is null, -1, if(MAX(ag.affix_group_id = ?), 10000, MAX(ag.affix_group_id)))
                    from dungeon_route_affix_groups ag where ag.dungeon_route_id = dungeon_routes.id)',
                    [$currentAffixId],
                );
            }
        }
    }
}
