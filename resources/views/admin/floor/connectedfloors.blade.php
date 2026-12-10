<?php
/**
 * @var Dungeon $dungeon
 * @var Floor   $floor
 */

use App\Models\Dungeon;
use App\Models\Floor\Floor;
use App\Models\Floor\FloorCoupling;
use App\Models\Floor\FloorCouplingDirection;

$floorCouplings ??= collect();

$connectedFloorCandidates = $dungeon->floors;
?>
@if($connectedFloorCandidates->isNotEmpty())
    {{ html()->label(__('view_admin.floor.edit.connected_floors'), 'connectedfloors[]')->class('fw-bold') }}
    <i class="fas fa-info-circle" data-bs-toggle="tooltip" title="{{
                __('view_admin.floor.edit.connected_floors_title')
                 }}"></i>

    <div class="row mb-4">
        <div class="col-2">
            {{ __('view_admin.floor.edit.connected') }}
        </div>
        <div class="col-8">
            {{ __('view_admin.floor.edit.floor_name') }}
        </div>
        <div class="col-2">
            {{ __('view_admin.floor.edit.direction') }}
        </div>
    </div>

    <div class="mb-3">
            <?php
        foreach ($connectedFloorCandidates as $connectedFloorCandidate){
            /** @var FloorCoupling $floorCoupling */
            if ($floorCouplings->isNotEmpty()) {
                $floorCoupling = $floorCouplings->where('floor1_id', $floor->id)->where('floor2_id', $connectedFloorCandidate->id)->first();
            }

            $disabled = $connectedFloorCandidate->id === $floor->id ? ['disabled' => 'disabled'] : [];
            ?>
        <div class="row mb-3">
            <div class="col-2">
                <div class="form-check">
                    {{ html()->checkbox(sprintf('floor_%s_connected', $connectedFloorCandidate->id), isset($floorCoupling) ? 1 : 0, $connectedFloorCandidate->id)->attributes(array_merge(['class' => 'form-check-input'], $disabled)) }}
                </div>
            </div>
            <div class="col-8">
                <a href="{{ route('admin.floor.edit', ['dungeon' => $dungeon, 'floor' => $connectedFloorCandidate]) }}">{{ __($connectedFloorCandidate->name) }}</a>
            </div>
            <div class="col-2">
                {{ html()->select(sprintf('floor_%s_direction', $connectedFloorCandidate->id), [
                    FloorCouplingDirection::None->value => __('view_admin.floor.edit.floor_direction.none'),
                    FloorCouplingDirection::Up->value => __('view_admin.floor.edit.floor_direction.up'),
                    FloorCouplingDirection::Down->value => __('view_admin.floor.edit.floor_direction.down'),
                    FloorCouplingDirection::Left->value => __('view_admin.floor.edit.floor_direction.left'),
                    FloorCouplingDirection::Right->value => __('view_admin.floor.edit.floor_direction.right')
                ], isset($floorCoupling) ? $floorCoupling->direction->value : '')
                    ->attributes(array_merge(['class' => 'form-control selectpicker'], $disabled)) }}
            </div>
        </div>
        <?php }
            ?>
    </div>
@endif
