<?php

namespace App\Http\Requests\Team;

use App\Http\Requests\Team\Concerns\ResolvesCurrentSeason;

/**
 * The team's lineups for whoever manages them. The season decides which of their assigned routes a new lineup can take over.
 */
class TeamLineupListFormRequest extends TeamManageAssignedRoutesFormRequest
{
    use ResolvesCurrentSeason;
}
