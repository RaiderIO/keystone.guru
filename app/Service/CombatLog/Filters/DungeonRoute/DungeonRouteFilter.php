<?php

namespace App\Service\CombatLog\Filters\DungeonRoute;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Faction;
use App\Models\GameServerRegion;
use App\Models\PublishedState;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteAffixGroupRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Service\CombatLog\Exceptions\AdvancedLogNotEnabledException;
use App\Service\CombatLog\Exceptions\DungeonNotSupportedException;
use App\Service\CombatLog\Interfaces\CombatLogParserInterface;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Exception;
use Illuminate\Support\Carbon;
use Random\RandomException;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\SpecialEvents\ChallengeModeStart;
use Wotuu\WowCombatLog\SpecialEvents\CombatLogVersion;
use Wotuu\WowCombatLog\SpecialEvents\ZoneChange;

class DungeonRouteFilter implements CombatLogParserInterface
{
    private ?DungeonRoute $dungeonRoute = null;

    public function __construct(
        private readonly SeasonServiceInterface                    $seasonService,
        private readonly SeasonAffixGroupServiceInterface          $seasonAffixGroupService,
        private readonly DungeonRouteRepositoryInterface           $dungeonRouteRepository,
        private readonly DungeonRouteAffixGroupRepositoryInterface $dungeonRouteAffixGroupRepository,
    ) {
    }

    /**
     * @param bool $waitForChallengeModeStart True to wait for a ChallengeModeStart event before parsing, otherwise ZONE_CHANGE will be used
     *
     * @throws AdvancedLogNotEnabledException
     * @throws DungeonNotSupportedException
     * @throws RandomException
     */
    public function parse(BaseEvent $combatLogEvent, int $lineNr, bool $waitForChallengeModeStart = true): bool
    {
        if ($combatLogEvent instanceof CombatLogVersion && !$combatLogEvent->isAdvancedLogEnabled()) {
            throw new AdvancedLogNotEnabledException(
                'Advanced combat logging must be enabled in order to create a dungeon route from a combat log!',
            );
        } elseif ($combatLogEvent instanceof ChallengeModeStart || $combatLogEvent instanceof ZoneChange) {
            $dungeon       = null;
            $keystoneLevel = null;

            if ($combatLogEvent instanceof ChallengeModeStart) {
                try {
                    $dungeon = Dungeon::where('challenge_mode_id', $combatLogEvent->getChallengeModeID())->firstOrFail();
                } catch (Exception) {
                    throw new DungeonNotSupportedException(
                        sprintf('Dungeon with instance ID %d not found', $combatLogEvent->getInstanceID()),
                    );
                }

                $keystoneLevel = $combatLogEvent->getKeystoneLevel();
            } elseif ($combatLogEvent instanceof ZoneChange) {
                if ($this->dungeonRoute !== null) {
                    // We already have a dungeon route, so we don't need to create a new one
                    return false;
                }

                try {
                    $dungeon = Dungeon::where('map_id', $combatLogEvent->getZoneId())->firstOrFail();
                } catch (Exception) {
                    throw new DungeonNotSupportedException(
                        sprintf('Dungeon with zone ID %d not found', $combatLogEvent->getZoneId()),
                    );
                }
            }

            $currentMappingVersion = $dungeon->getCurrentMappingVersionOrFail();
            $mostRecentSeason      = $this->seasonService->getMostRecentSeasonForDungeon($dungeon);

            $this->dungeonRoute = $this->dungeonRouteRepository->create([
                'public_key'         => DungeonRoute::generateRandomPublicKey(),
                'author_id'          => 1,
                'dungeon_id'         => $dungeon->id,
                'mapping_version_id' => $currentMappingVersion->id,
                'season_id'          => $mostRecentSeason?->id,
                'faction_id'         => Faction::ALL[Faction::FACTION_UNSPECIFIED],
                'published_state_id' => PublishedState::ALL[PublishedState::WORLD_WITH_LINK],
                'title'              => __($dungeon->name, [], 'en_US'),
                'level_min'          => $keystoneLevel ?? $mostRecentSeason?->key_level_min ?? 2, // @phpstan-ignore nullsafe.neverNull
                'level_max'          => $keystoneLevel ?? $mostRecentSeason?->key_level_max ?? 20, // @phpstan-ignore nullsafe.neverNull
                'expires_at'         => Carbon::now()->addHours(
                    config('keystoneguru.sandbox_dungeon_route_expires_hours'),
                )->toDateTimeString(),
            ]);

            $this->dungeonRoute->setRelation('dungeon', $dungeon);
            $this->dungeonRoute->setRelation('mappingVersion', $currentMappingVersion);

            // Determine the affix group by timestamp — avoids failure when a dungeon only has a partial
            // set of affixes active (e.g. a single Fortified for non-max-level dungeons).
            // The run's region is unknown here; the default region is a best-guess approximation.
            $region                  = GameServerRegion::getDefaultRegion();
            $currentSeasonForDungeon = $this->seasonService->getActiveSeasonForDungeon($dungeon, $region);
            if ($currentSeasonForDungeon !== null && $combatLogEvent instanceof ChallengeModeStart) {
                $affixGroup = $this->seasonAffixGroupService->getAffixGroupAt(
                    $currentSeasonForDungeon,
                    Carbon::instance($combatLogEvent->getTimestamp()),
                    $region,
                );

                if ($affixGroup !== null) {
                    $this->dungeonRouteAffixGroupRepository->create([
                        'dungeon_route_id' => $this->dungeonRoute->id,
                        'affix_group_id'   => $affixGroup->id,
                    ]);
                }
            }

            return true;
        } // Otherwise, we skip all events until we are fully initialized

        return false;
    }

    public function getDungeonRoute(): ?DungeonRoute
    {
        return $this->dungeonRoute;
    }
}
