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
use App\Models\RouteAttribute;
use Illuminate\Database\Eloquent\Builder;

class DungeonRouteAttributesColumnHandler extends DatatablesColumnHandler
{
    public function __construct(DatatablesHandler $dtHandler)
    {
        parent::__construct($dtHandler, 'routeattributes.name');
    }

    protected function applyFilter(
        Builder $subBuilder,
        Builder $orderBuilder,
                $columnData,
                $order,
                $generalSearch,
    ): void {
        $routeAttributeIds = $columnData['search']['value'] ?? null;
        // A select that isn't rendered for the current view sends the literal string 'undefined'
        // instead of omitting the param
        if (!is_array($routeAttributeIds)) {
            $routeAttributeIds = [];
        }
        // If filtering or ordering
        if (!empty($routeAttributeIds) || $order !== null) {
            // $builder->leftJoin('dungeon_route_attributes', 'dungeon_route_attributes.dungeon_route_id', '=', 'dungeon_routes.id');
            $subBuilder->groupBy('dungeon_routes.id');
        }

        // If filtering OR ordering add the join
        if (!empty($routeAttributeIds) || $order !== null) {
            // If filtering
            if (!empty($routeAttributeIds)) {
                $allRouteAttributeIds = RouteAttribute::all()
                    ->pluck('id')
                    ->toArray();
                // Compute the attribute IDs that the user does NOT want
                $invalidAttributeIds = array_diff($allRouteAttributeIds, $routeAttributeIds);

                $filterFn = static function ($query) use (&$invalidAttributeIds) {
                    /** @var $query Builder */
                    $query->whereIn('dungeon_route_attributes.route_attribute_id', $invalidAttributeIds);
                };

                // If we should account for dungeon routes having no attributes
                if (in_array(-1, $routeAttributeIds)) {
                    // Wrap this in a where so both these statements get brackets around them
                    $subBuilder->where(static function ($query) use (&$filterFn) {
                        /** @var $query Builder */
                        // May not have attributes at all
                        $query->whereHas('routeAttributes', null, '=', 0);
                        $query->orWhereHas('routeAttributes', $filterFn, '=', 0);
                    });
                } else {
                    // Must have attributes
                    $subBuilder->whereHas('routeAttributes');
                    // But may not have some specific attributes
                    $subBuilder->whereHas('routeAttributes', $filterFn, '=', 0);
                }
            }

            // If ordering
            if ($order !== null) {
                $orderBuilder->leftJoin('dungeon_route_attributes', 'dungeon_route_attributes.dungeon_route_id', '=', 'dungeon_routes.id')
                    ->orderByRaw('COUNT(dungeon_route_attributes.id) ' . ($order['dir'] === 'asc' ? 'asc' : 'desc'));
            }
        }
    }
}
