<?php

use App\Models\Mapping\MapFacadeStyle;
use App\Service\View\RequestViewContextInterface;

$isFacade = app(RequestViewContextInterface::class)->getMapFacadeStyle() === MapFacadeStyle::Facade;
?>
    <!-- Facade toggle -->
<div class="row g-0">
    <div id="map_controls_element_facade_toggle_btn"
         class="col btn btn-info"
         data-current="{{ $mapFacadeStyle->value }}">
        <i class="fa fa-layer-group"></i>
        <span class="map_controls_element_label_toggle" style="display: none;">
            {{ $isFacade
                ? __('view_common.maps.controls.elements.facadetoggle.split_floors')
                : __('view_common.maps.controls.elements.facadetoggle.facade') }}
        </span>
    </div>
</div>
