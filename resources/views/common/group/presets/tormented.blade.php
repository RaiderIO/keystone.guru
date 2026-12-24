<?php

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Expansion;
use App\Models\Season;

/**
 * @var Expansion         $expansion
 * @var Season            $season
 * @var DungeonRoute|null $dungeonroute
 * @var string            $id
 */

$presets = [];
for ($i = 0; $i < $season->presets; ++$i) {
    $presets[$i] = __('view_common.group.affixes.seasonal_index_preset', ['count' => $i + 1]);
}

$expansionKey = $expansion->key;
?>

<div class="mb-3 {{ $expansionKey }} presets">
    {{ html()->label(__('view_common.group.affixes.tormented_preset'), $id) }}
    <span class="form-required">*</span>
    <i class="fas fa-info-circle" data-bs-toggle="tooltip" title="{{
            sprintf(__('view_common.group.affixes.tormented_preset_title'), $season->presets)
             }}"></i>
    {{ html()->select('seasonal_index[]', $presets, isset($dungeonroute) ? $dungeonroute->seasonal_index : 0)->id($id)->class('form-control selectpicker') }}

</div>
