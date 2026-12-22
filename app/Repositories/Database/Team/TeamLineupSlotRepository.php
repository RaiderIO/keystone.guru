<?php

namespace App\Repositories\Database\Team;

use App\Models\Team\TeamLineupSlot;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Team\TeamLineupSlotRepositoryInterface;

class TeamLineupSlotRepository extends DatabaseRepository implements TeamLineupSlotRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(TeamLineupSlot::class);
    }
}
