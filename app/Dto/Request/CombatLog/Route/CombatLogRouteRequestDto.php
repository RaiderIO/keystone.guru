<?php

namespace App\Dto\Request\CombatLog\Route;

use App\Dto\Request\RequestDto;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Faction;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\PublishedState;
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteAffixGroupRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Service\CombatLog\Exceptions\DungeonNotSupportedException;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Exception;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Override;
use UnexpectedValueException;

/**
 * @OA\Schema(schema="CombatLogRouteRequest")
 * @OA\Property(property="metadata",type="object",ref="#/components/schemas/CombatLogRouteMetadata")
 * @OA\Property(property="settings",type="object",ref="#/components/schemas/CombatLogRouteSettings")
 * @OA\Property(property="challengeMode",type="object",ref="#/components/schemas/CombatLogRouteChallengeMode")
 * @OA\Property(property="npcs",type="array",items={"$ref":"#/components/schemas/CombatLogRouteNpc"})
 * @OA\Property(property="spells",type="array",items={"$ref":"#/components/schemas/CombatLogRouteSpell"}, nullable=true)
 * @OA\Property(property="playerDeaths",type="array",items={"$ref":"#/components/schemas/CombatLogRoutePlayerDeath"}, nullable=true)
 *
 * @property Collection<int, CombatLogRouteNpcRequestDto>|null         $npcs
 * @property Collection<int, CombatLogRouteSpellRequestDto>|null       $spells
 * @property Collection<int, CombatLogRoutePlayerDeathRequestDto>|null $playerDeaths
 * @implements Arrayable<string, mixed>
 */
class CombatLogRouteRequestDto extends RequestDto implements Arrayable
{
    //    public const DATE_TIME_FORMAT = 'Y-m-d\TH:i:sP';
    public const DATE_TIME_FORMAT = 'Y-m-d\TH:i:s.vP';

    /**
     * @param Collection<int, CombatLogRouteNpcRequestDto>|null         $npcs
     * @param Collection<int, CombatLogRouteSpellRequestDto>|null       $spells
     * @param Collection<int, CombatLogRoutePlayerDeathRequestDto>|null $playerDeaths
     */
    public function __construct(
        public ?CombatLogRouteMetadataRequestDto      $metadata = null,
        public ?CombatLogRouteSettingsRequestDto      $settings = null,
        public ?CombatLogRouteChallengeModeRequestDto $challengeMode = null,
        public ?CombatLogRouteRosterRequestDto        $roster = null,
        public ?Collection                            $npcs = null,
        public ?Collection                            $spells = null,
        public ?Collection                            $playerDeaths = null,
    ) {
    }

    /**
     * @throws DungeonNotSupportedException
     */
    public function createDungeonRoute(
        SeasonServiceInterface                    $seasonService,
        SeasonAffixGroupServiceInterface          $seasonAffixGroupService,
        DungeonRouteRepositoryInterface           $dungeonRouteRepository,
        DungeonRouteAffixGroupRepositoryInterface $dungeonRouteAffixGroupRepository,
        DungeonRepositoryInterface                $dungeonRepository,
        ?int                                      $userId = null,
    ): DungeonRoute {
        // Combat-log-derived route creation (the Auto Route Creator) only ever runs on retail - the
        // combat log payload carries no game version of its own, and `version` is only unique per
        // game_version_id (see #3720/#3754), so retail is used explicitly rather than left ambiguous.
        $retailGameVersion = GameVersion::where('key', GameVersion::GAME_VERSION_RETAIL)->first()
            ?? throw new UnexpectedValueException('The retail game version does not exist');

        try {
            $dungeon = $dungeonRepository->getByMappingVersion($this->getChallengeMode()->getChallengeModeId(), $retailGameVersion, $this->getSettings()->mappingVersion) ??
                $dungeonRepository->getByChallengeModeIdOrFail($this->getChallengeMode()->getChallengeModeId());
        } catch (Exception) {
            throw new DungeonNotSupportedException(
                sprintf('Dungeon with challengeModeId %d not found', $this->getChallengeMode()->challengeModeId),
            );
        }

        // The builders that consume this DungeonRoute's dungeon relation (e.g. CombatLogRouteCorrectionBuilder)
        // access ->floors - eager-load it here to avoid a lazy-loading violation.
        $dungeon->loadMissing('floors');

        // In case there was a mapping version override, we need to find the correct mapping version
        if ($this->getSettings()->mappingVersion !== null) {
            $mappingVersion = $dungeonRepository->getMappingVersionByVersion(
                $dungeon,
                $retailGameVersion,
                $this->getSettings()->mappingVersion,
            );
        }

        // Fallback if not set or not found
        $mappingVersion ??= $dungeon->getCurrentMappingVersionOrFail($retailGameVersion);

        // The run's region is unknown here; the default region is a best-guess approximation.
        $region                  = GameServerRegion::getDefaultRegion();
        $currentSeasonForDungeon = $seasonService->getActiveSeasonForDungeon($dungeon, $region);

        // When regenerating (settings->publicKey set) this route never becomes the public one: it is turned into an
        // upgrade draft of the route being regenerated, and CombatLogRouteDungeonRouteService applies its content
        // onto that original once the build is complete (#4297). The original therefore never stops owning the
        // public key Raider.IO stores, nor its ChallengeModeRun, and the key below stays this draft's own - it is
        // discarded along with the draft. Deleting the old route here, before the build, is what orphaned routes on
        // any mid-build failure and let the run lookup steal another route's run (#4194).
        $dungeonRoute = $dungeonRouteRepository->create([
            'public_key'         => $dungeonRouteRepository->generateRandomPublicKey(),
            'author_id'          => $userId,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'season_id'          => $currentSeasonForDungeon?->id,
            'faction_id'         => Faction::ALL[Faction::FACTION_UNSPECIFIED],
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD_WITH_LINK],
            'title'              => __($dungeon->name),
            'level_min'          => $this->getChallengeMode()->level,
            'level_max'          => $this->getChallengeMode()->level,
            'expires_at'         => $this->getSettings()->temporary ? Carbon::now()->addHours(
                config('keystoneguru.sandbox_dungeon_route_expires_hours'),
            )->toDateTimeString() : null,
        ]);

        $dungeonRoute->setRelation('dungeon', $dungeon);
        $dungeonRoute->setRelation('mappingVersion', $mappingVersion);
        // Initially set the relation so we don't go fetching it from the database initially
        $dungeonRoute->setRelation('killZones', collect());

        // Determine the affix group by timestamp — avoids failure when a dungeon only has a partial
        // set of affixes active (e.g. a single Fortified for non-max-level dungeons).
        if ($currentSeasonForDungeon !== null && $this->getChallengeMode()->start !== null) {
            $affixGroup = $seasonAffixGroupService->getAffixGroupAt(
                $currentSeasonForDungeon,
                Carbon::parse($this->getChallengeMode()->start),
                $region,
            );

            if ($affixGroup !== null) {
                $dungeonRouteAffixGroupRepository->create([
                    'dungeon_route_id' => $dungeonRoute->id,
                    'affix_group_id'   => $affixGroup->id,
                ]);
            }
        }

        return $dungeonRoute;
    }

    public function getMetadata(): CombatLogRouteMetadataRequestDto
    {
        return $this->requireValue($this->metadata, 'metadata');
    }

    public function getSettings(): CombatLogRouteSettingsRequestDto
    {
        return $this->requireValue($this->settings, 'settings');
    }

    public function getChallengeMode(): CombatLogRouteChallengeModeRequestDto
    {
        return $this->requireValue($this->challengeMode, 'challengeMode');
    }

    /**
     * @return Collection<int, CombatLogRouteNpcRequestDto>
     */
    public function getNpcs(): Collection
    {
        return $this->npcs ?? collect();
    }

    /**
     * @return Collection<int, CombatLogRouteSpellRequestDto>
     */
    public function getSpells(): Collection
    {
        return $this->spells ?? collect();
    }

    /**
     * @return Collection<int, CombatLogRoutePlayerDeathRequestDto>
     */
    public function getPlayerDeaths(): Collection
    {
        return $this->playerDeaths ?? collect();
    }

    #[Override]
    public static function getCollectionItemType(string $key): ?string
    {
        return match ($key) {
            'npcs'         => CombatLogRouteNpcRequestDto::class,
            'spells'       => CombatLogRouteSpellRequestDto::class,
            'playerDeaths' => CombatLogRoutePlayerDeathRequestDto::class,
            default        => null,
        };
    }
}
