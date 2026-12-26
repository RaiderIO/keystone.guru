<?php

namespace App\Repositories\Database\Patreon;

use App\Models\Patreon\PatreonAdFreeGiveaway;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Patreon\PatreonAdFreeGiveawayRepositoryInterface;
use Illuminate\Support\Collection;

class PatreonAdFreeGiveawayRepository extends DatabaseRepository implements PatreonAdFreeGiveawayRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(PatreonAdFreeGiveaway::class);
    }

    public function getWithExistingUsers(): Collection
    {
        return PatreonAdFreeGiveaway::query()
            ->whereHas('giver')
            ->whereHas('receiver')
            ->orderBy('id')
            ->get();
    }

    public function getActiveIds(): array
    {
        return PatreonAdFreeGiveaway::query()
            ->active()
            ->pluck('id')
            ->all();
    }
}
