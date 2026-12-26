<?php

use App\Models\Season;
use App\Models\User;
use App\Repositories\Database\Dtos\PublicCharacterScore;
use App\Service\Creator\Dtos\CreatorStats;
use App\Service\Creator\Dtos\CreatorTimedKey;

/**
 * A single creator tile, as the creator directory renders it. The featured-creators rail has its own flatter markup.
 *
 * The name's stretched link makes the whole tile open the profile, so the social links can sit inside the tile
 * without nesting one anchor in another.
 *
 * @var User        $creator     A user from UserRepository::buildListedCreatorsQuery(), which carries the stats columns,
 *                               with its social links loaded.
 * @var Season|null $statsSeason The season those stats were counted for.
 * @var CreatorTimedKey|null $timedKey
 * @var PublicCharacterScore|null $raiderIOScore
 */

$creatorStats = CreatorStats::fromAttributes($creator->getAttributes(), $statsSeason);
?>
<div class="creator_card card h-100">
    <div class="card-body text-center">
        @if($creator->iconFile !== null)
            <img src="{{ $creator->iconFile->getURL() }}"
                 alt=""
                 class="creator_card_avatar mb-2"/>
        @else
            <div class="creator_card_initials mb-2" aria-hidden="true">
                {{ $creator->initials }}
            </div>
        @endif

        <div>
            <a href="{{ route('profile.view', ['user' => $creator]) }}"
               class="creator_card_name stretched-link text-decoration-none">
                {{ $creator->name }}
            </a>
            @includeWhen($raiderIOScore !== null, 'common.user.raiderioscore', ['score' => $raiderIOScore])
        </div>

        <div class="text-body-secondary small">
            {{ implode(' · ', $creatorStats->getSummaryParts()) }}
        </div>

        @includeWhen($timedKey !== null, 'creator.timedkey', ['timedKey' => $timedKey])

        @include('creator.socials', ['user' => $creator, 'socialLinks' => $creator->socialLinks, 'class' => 'creator_card_socials'])
    </div>
</div>
