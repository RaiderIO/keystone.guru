<?php

use App\Models\DungeonRoute\DungeonRoute;
use App\Service\Season\Dtos\WeeklyAffixGroup;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Support\Collection;

?>
@inject('seasonService', SeasonServiceInterface::class)
<?php
/**
 * This is the template for the week selection, featuring the affix of that week, when using it in a dropdown
 *
 * @var SeasonServiceInterface            $seasonService
 * @var DungeonRoute                      $model
 * @var Collection<int, WeeklyAffixGroup> $seasonWeeklyAffixGroups
 */

$id ??= 'affixes';
?>
{{-- With an id of its own: $id would otherwise be the one of the select --}}
@include('common.general.inline', ['path' => 'common/handlebars/affixweekselect', 'section' => false, 'id' => bin2hex(random_bytes(16)), 'options' => [
    'selectSelector' => sprintf('#%s', $id),
    'weeklyAffixGroups' => $seasonWeeklyAffixGroups,
]])
