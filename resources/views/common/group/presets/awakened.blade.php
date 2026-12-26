<?php
/**
 * @var Expansion         $expansion
 * @var Season            $season
 * @var DungeonRoute|null $dungeonroute
 * @var string            $id
 */

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Expansion;
use App\Models\Season;

$presets = [];
for ($i = 0; $i < $season->presets; ++$i) {
    $presets[$i] = __('view_common.group.affixes.seasonal_index_preset', ['count' => $i + 1]);
}

$expansionKey = $expansion->key;
?>

<div class="mb-3 {{ $expansionKey }} presets">
    {{ html()->label(__('view_common.group.affixes.awakened_enemy_set'), $id) }}
    <span class="form-required">*</span>
    <i class="fas fa-info-circle" data-bs-toggle="tooltip" title="{{
    __('view_common.group.affixes.awakened_enemy_set_title')
     }}"></i>
    {{ html()->select('seasonal_index[]', $presets, isset($dungeonroute) ? $dungeonroute->seasonal_index : 0)->id($id)->class('form-control selectpicker') }}
</div>
