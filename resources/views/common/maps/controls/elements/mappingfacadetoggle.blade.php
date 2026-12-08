<?php
/**
 * @var string $url       The mapping version editor in the other facade style
 * @var bool   $useFacade Whether the editor currently shows the facade
 */

$label = $useFacade
    ? __('view_common.maps.controls.elements.mappingfacadetoggle.split_floors')
    : __('view_common.maps.controls.elements.mappingfacadetoggle.facade');
?>
    <!-- Mapping facade toggle -->
<div class="row g-0">
    <a id="map_controls_element_mapping_facade_toggle_btn"
       class="col btn btn-info {{ $useFacade ? 'active' : '' }}"
       href="{{ $url }}"
       title="{{ __('view_common.maps.controls.elements.mappingfacadetoggle.title') }}"
       aria-label="{{ $label }}">
        <i class="fa fa-layer-group"></i>
        <span class="map_controls_element_label_toggle" style="display: none;">
            {{ $label }}
        </span>
    </a>
</div>
