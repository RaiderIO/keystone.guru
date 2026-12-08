<?php

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\User;

/**
 * @var DungeonRoute $dungeonroute
 **/

/** @var User|null $user */
$user              = Auth::user();
$currentUserRating = $dungeonroute->getRatingByUser($user);
?>
    <!-- Rating -->
<div class="row g-0">
    <div class="col btn-group dropend">
        <button type="button" class="btn btn-info dropdown-toggle" data-bs-toggle="dropdown"
                aria-haspopup="true" aria-expanded="false"
                data-bs-boundary="viewport" data-bs-popper-config='{"strategy":"fixed"}'>
            <i class="{{ $currentUserRating !== null ? 'fas' : 'far' }} fa-star"></i>
            <span class="map_controls_element_label_toggle" style="display: none;">
                {{ __('view_common.maps.controls.elements.rating.rate_this_route') }}
            </span>
        </button>
        <div id="map_rating_dropdown" class="dropdown-menu">
            @cannot('rate', $dungeonroute)
                <a class="dropdown-item disabled">
                    {{ __('view_common.maps.controls.elements.rating.unable_to_rate_own_route') }}
                </a>
            @else
                <a class="dropdown-item disabled">
                    {{ __('view_common.maps.controls.elements.rating.your_rating') }}
                </a>
                @for($i = 1; $i <= 10; $i++)
                    <a class="dropdown-item {{ $currentUserRating === $i ? 'active' : '' }}" data-rating="{{ $i }}">
                        {{ $i }}
                    </a>
                @endfor
            @endcannot
        </div>
    </div>
</div>
