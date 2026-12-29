<?php

use App\Models\Team\TeamLineup;
use App\Models\Team\TeamLineupSlot;

/**
 * @var TeamLineup $lineup
 */
$tankSlot = $lineup->slots->firstWhere('position', TeamLineupSlot::POSITION_TANK);
?>
@if($tankSlot !== null)
    <img src="{{ $tankSlot->characterClassSpecialization->icon_url }}" alt="" width="24" height="24">
@endif
{{ $lineup->name }}
