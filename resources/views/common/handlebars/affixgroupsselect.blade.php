<?php

use App\Models\DungeonRoute\DungeonRoute;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Support\Collection;
use App\Models\AffixGroup\AffixGroup;

?>
@inject('seasonService', SeasonServiceInterface::class)
<?php
/**
 * This is the template for the Affix Selection when using it in a dropdown
 *
 * @var SeasonServiceInterface           $seasonService
 * @var DungeonRoute                     $model
 * @var Collection<int, AffixGroup>|null $affixgroups
 */

if (!isset($affixgroups)) {
    $affixgroups = $seasonService->getCurrentSeason($userOrDefaultRegion)?->affixGroups()->with('affixes')->get() ?? collect();
}

$id ??= 'Affixes';
?>
{{-- With an id of its own: $id would otherwise be the one of the select --}}
@include('common.general.inline', ['path' => 'common/handlebars/affixgroupsselect', 'section' => false, 'id' => bin2hex(random_bytes(16)), 'options' => [
    'selectSelector' => sprintf('#%s', $id),
    'affixGroups' => $affixgroups,
]])
