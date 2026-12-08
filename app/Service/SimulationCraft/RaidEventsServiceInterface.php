<?php

namespace App\Service\SimulationCraft;

use App\Logic\SimulationCraft\RaidEventsCollection;
use App\Models\SimulationCraft\SimulationCraftRaidEventsOptions;
use App\Models\User;

interface RaidEventsServiceInterface
{
    /**
     * @param ?User $user The user requesting the simulation, for the feature flags that apply to them; null for a guest.
     */
    public function getRaidEvents(SimulationCraftRaidEventsOptions $options, ?User $user): RaidEventsCollection;
}
