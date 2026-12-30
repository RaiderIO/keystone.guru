<?php

namespace App\Service\DungeonRoute;

use App\Models\CharacterClass;
use App\Models\CharacterClassSpecialization;
use App\Models\CharacterRace;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAffixGroup;
use App\Models\DungeonRoute\DungeonRouteAttribute;
use App\Models\DungeonRoute\DungeonRoutePlayerClass;
use App\Models\DungeonRoute\DungeonRoutePlayerRace;
use App\Models\DungeonRoute\DungeonRoutePlayerSpecialization;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\KillZone\KillZone;
use App\Models\Laratrust\Role;
use App\Models\MapIcon;
use App\Models\Path;
use App\Models\PublishedState;
use App\Models\RouteAttribute;
use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use App\Repositories\Interfaces\DungeonStartRepositoryInterface;
use App\Service\DungeonRoute\Logging\DungeonRouteSaveServiceLoggingInterface;
use App\Service\Season\SeasonServiceInterface;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Random\RandomException;

readonly class DungeonRouteSaveService implements DungeonRouteSaveServiceInterface
{
    public function __construct(
        private SeasonServiceInterface                  $seasonService,
        private ThumbnailServiceInterface               $thumbnailService,
        private DungeonRouteSaveServiceLoggingInterface $log,
        private DungeonStartRepositoryInterface         $dungeonStartRepository,
    ) {
    }

    /**
     * @param array<string, mixed> $validated
     *
     * @throws Exception
     */
    public function save(DungeonRoute $dungeonRoute, array $validated, User $user): bool
    {
        $result = false;
        $new    = !$dungeonRoute->exists;

        $dungeonId = (int)($validated['dungeon_id'] ?? $dungeonRoute->dungeon_id);
        $this->log->saveStart(dungeonRouteId: $dungeonRoute->id ?? null, isNew: $new, dungeonId: $dungeonId);

        try {
            $result = (bool)DB::transaction(fn(): bool => $this->persist($dungeonRoute, $validated, $dungeonId, $new, $user));
        } finally {
            $this->log->saveEnd(dungeonRouteId: $dungeonRoute->id ?? null, result: $result);
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $validated
     *
     * @throws Exception
     */
    public function saveTemporary(DungeonRoute $dungeonRoute, array $validated, ?User $user, GameVersion $gameVersion): bool
    {
        $dungeonId = (int)($validated['dungeon_id'] ?? $dungeonRoute->dungeon_id);

        $this->log->saveTemporaryStart(dungeonId: $dungeonId);

        $saveResult = false;

        try {
            $saveResult = (bool)DB::transaction(fn(): bool => $this->persistTemporary($dungeonRoute, $validated, $dungeonId, $user, $gameVersion));
        } finally {
            $this->log->saveTemporaryEnd(publicKey: $dungeonRoute->public_key ?? '', result: $saveResult);
        }

        return $saveResult;
    }

    public function cloneRoute(DungeonRoute $source, User $author, bool $unpublished = true): DungeonRoute
    {
        $this->log->cloneRouteStart(sourceDungeonRouteId: $source->id, unpublished: $unpublished);

        $thumbnailsCopied = false;

        $clone = DB::transaction(function () use ($source, $author, $unpublished, &$thumbnailsCopied): DungeonRoute {
            $clone = DungeonRoute::create([
                'public_key'         => DungeonRoute::generateRandomPublicKey(),
                'clone_of'           => $source->public_key,
                'ai_client_name'     => $source->ai_client_name,
                'ai_provider'        => $source->ai_provider,
                'ai_model'           => $source->ai_model,
                'author_id'          => $author->id,
                'dungeon_id'         => $source->dungeon_id,
                'mapping_version_id' => $source->mapping_version_id,
                'season_id'          => $source->season_id,
                'faction_id'         => $source->faction_id,
                'published_state_id' => PublishedState::ALL[$this->resolveClonePublishedState($source, $unpublished)],
                // Clone keeps the source's mapping version, so the start id stays valid
                'dungeon_start_id' => $source->dungeon_start_id,

                // Do not clone team_id, user assigns the team himself
                'team_id'                    => null,
                'title'                      => __('models.dungeonroute.title_clone', ['routeTitle' => $source->title]),
                'description'                => $source->description,
                'seasonal_index'             => $source->seasonal_index,
                'teeming'                    => $source->teeming,
                'enemy_forces'               => $source->enemy_forces,
                'level_min'                  => $source->level_min,
                'level_max'                  => $source->level_max,
                'dungeon_difficulty'         => $source->dungeon_difficulty,
                'pull_gradient'              => $source->pull_gradient,
                'pull_gradient_apply_always' => $source->pull_gradient_apply_always,
            ]);

            $this->cloneRelationsInto($clone, [
                $source->playerRaces,
                $source->playerClasses,
                $source->playerSpecializations,
                $source->affixGroups,
                $source->paths,
                $source->brushLines,
                $source->arrows,
                $source->polygons,
                $source->mapTexts,
                $source->killZones,
                $source->enemyRaidMarkers,
                $source->routeMapIcons,
                $source->routeAttributesRaw,
            ]);

            $thumbnailsCopied = $this->thumbnailService->copyThumbnails($source, $clone)?->isNotEmpty() ?? false;
            if ($thumbnailsCopied) {
                $clone->update([
                    'thumbnail_refresh_queued_at' => $source->thumbnail_refresh_queued_at,
                    'thumbnail_updated_at'        => $source->thumbnail_updated_at,
                ]);
            }

            return $clone;
        });

        $this->log->cloneRouteEnd(newDungeonRouteId: $clone->id, thumbnailsCopied: $thumbnailsCopied);

        return $clone;
    }

    public function cloneRelationsInto(DungeonRoute $dungeonRoute, array $relations): void
    {
        // Link all relations to their new dungeon route
        foreach ($relations as $relation) {
            foreach ($relation as $model) {
                // Loaded before the ID is re-assigned: afterwards the relations would look for the rows of the copy
                if ($model instanceof KillZone) {
                    $model->load([
                        'killZoneEnemies',
                        'killZoneSpells',
                    ]);
                }

                $model->setAttribute($model->getKeyName(), 0);
                $model->exists = false;
                $model->setAttribute('dungeon_route_id', $dungeonRoute->id);
                $model->save();

                if ($model instanceof MapIcon || $model instanceof Path) {
                    foreach ($model->linkedAwakenedObelisks as $linkedAwakenedObelisk) {
                        $linkedAwakenedObelisk->id                   = 0;
                        $linkedAwakenedObelisk->exists               = false;
                        $linkedAwakenedObelisk->source_map_object_id = $model->id;
                        $linkedAwakenedObelisk->save();
                    }
                }

                // KillZone, save the enemies that were attached to them
                if ($model instanceof KillZone) {
                    foreach ($model->killZoneEnemies as $killZoneEnemy) {
                        $killZoneEnemy->id           = 0;
                        $killZoneEnemy->exists       = false;
                        $killZoneEnemy->kill_zone_id = $model->id;
                        $killZoneEnemy->save();
                    }

                    foreach ($model->killZoneSpells as $killZoneSpell) {
                        $killZoneSpell->id           = 0;
                        $killZoneSpell->exists       = false;
                        $killZoneSpell->kill_zone_id = $model->id;
                        $killZoneSpell->save();
                    }
                } // MapIcon, save the map icons WITHOUT A TEAM, otherwise you duplicate icons in other people's teams
                elseif ($model instanceof MapIcon) {
                    $model->update(['team_id' => null]);
                } // Make sure all polylines are copied over
                elseif (isset($model->polyline_id)) {
                    // It's not technically a brushline, but all other polyline using structs have the same auto complete
                    // Save a new polyline
                    /** @var \App\Models\Brushline $model */
                    $polyline = $model->polyline;
                    if ($polyline !== null) {
                        $polyline->id       = 0;
                        $polyline->exists   = false;
                        $polyline->model_id = $model->id;
                        $polyline->save();

                        // Write the polyline back to the model
                        $model->polyline_id = $polyline->id;
                        $model->save();
                    }
                }
            }
        }
    }

    private function resolveClonePublishedState(DungeonRoute $source, bool $unpublished): string
    {
        if ($unpublished) {
            return PublishedState::UNPUBLISHED;
        }

        return PublishedState::isMoreVisibleThan($source->published, PublishedState::TEAM) ? PublishedState::TEAM : $source->published;
    }

    /**
     * Hydrates and persists a (new or existing) route from a validated request, including all
     * of its child relations, affix groups and new-route side effects.
     *
     * @param  array<string, mixed> $validated
     * @throws RandomException
     */
    private function persist(DungeonRoute $dungeonRoute, array $validated, int $dungeonId, bool $new, User $user): bool
    {
        $dungeon = Dungeon::findOrFail($dungeonId);

        $userGameVersion = GameVersion::getUserOrDefaultGameVersion($user);
        $hasBeenInSeason = $dungeon->hasBeenInSeason();
        $activeSeason    = $userGameVersion->has_seasons && $hasBeenInSeason ? $this->resolveSeasonForEdit($dungeonRoute, $dungeon) : null;

        $teamId    = $this->resolveTeamId($dungeonRoute, $validated, $user);
        $factionId = (int)($validated['faction_id'] ?? $dungeonRoute->faction_id);

        // Fetch the title if the user set anything
        $title = $validated['dungeon_route_title'] ?? $dungeonRoute->title;
        // Title slug CAN resolve to empty if they're just using special characters only
        if (empty($title) || empty(Str::slug((string)$title))) {
            $title = __($dungeon->name);
        }

        // New routes get the dungeon's current mapping version; existing routes keep their own
        $mappingVersionId = $new ? $dungeon->getCurrentMappingVersionOrFail(null, $user)->id : $dungeonRoute->mapping_version_id;

        $attributes = [
            'dungeon_id' => $dungeonId,
            'team_id'    => $teamId,
            // If it was empty just set Unspecified instead
            'faction_id'     => $factionId ?: 1,
            'seasonal_index' => (int)($validated['seasonal_index'] ?? [$dungeonRoute->seasonal_index])[0],
            'title'          => $title,
            'description'    => $validated['dungeon_route_description'] ?? ($dungeonRoute->description ?? ''),
        ] + ($hasBeenInSeason
            ? $this->levelRangeAttributes($validated['dungeon_route_level'] ?? null, $activeSeason?->key_level_max)
            : ['level_min' => null, 'level_max' => null, 'season_id' => null]);

        // Named after their request fields: an existing route keeps the value of every field the request leaves out
        $requestAttributes = [
            'teeming'                    => false,
            'pull_gradient'              => $validated['pull_gradient'] ?? '',
            'pull_gradient_apply_always' => (bool)($validated['pull_gradient_apply_always'] ?? false),
            'dungeon_difficulty'         => $this->resolveDungeonDifficulty($dungeon, isset($validated['dungeon_difficulty']) ? (int)$validated['dungeon_difficulty'] : null),
            'dungeon_start_id'           => $this->resolveDungeonStartId($mappingVersionId, $validated['dungeon_start_id'] ?? null),
        ];

        if ($user->hasRole(Role::ROLE_ADMIN)) {
            $requestAttributes['demo'] = intval($validated['demo'] ?? 0) > 0;
        }

        $attributes += $new ? $requestAttributes : array_intersect_key($requestAttributes, $validated);

        // Absent whenever the form did not offer the field, which leaves the route's current key alone
        if (array_key_exists('dungeon_route_vanity_key', $validated)) {
            $attributes['vanity_key'] = $validated['dungeon_route_vanity_key'];
        }

        if ($new) {
            $attributes['author_id']          = $user->id;
            $attributes['public_key']         = DungeonRoute::generateRandomPublicKey();
            $attributes['mapping_version_id'] = $dungeon->getCurrentMappingVersionOrFail(null, $user)->id;
        }

        if ($userGameVersion->has_seasons && $hasBeenInSeason) {
            // Can still be null if there are no seasons for this dungeon, like in Classic
            $attributes['season_id'] = $this->resolveSeasonIdForSave($dungeonRoute, $dungeon, $new, $activeSeason);
        }

        // Remove all loaded relations - we have changed some IDs so the values should be re-fetched
        $dungeonRoute->unsetRelations();

        // Update or insert it
        if (!$dungeonRoute->forceFill($attributes)->save()) {
            $this->log->saveFailed(dungeonRouteId: $dungeonRoute->id ?? null);

            return false;
        }

        $this->syncRequestRelations($dungeonRoute, $validated, $new);
        if ($hasBeenInSeason) {
            $this->applySelectedAffixGroups(
                $dungeonRoute,
                $validated['route_select_affixes'] ?? [],
                $activeSeason,
                GameServerRegion::getUserOrDefaultRegion($user),
            );
        } elseif (!$new) {
            $dungeonRoute->affixgroups()->delete();
        }

        // Instantly generate a placeholder thumbnail for new routes.
        if ($new) {
            $this->thumbnailService->queueThumbnailRefresh($dungeonRoute);
        }

        // Refresh the cards for this route
        DungeonRoute::dropCaches($dungeonRoute->id);

        return true;
    }

    /**
     * Hydrates and persists a temporary (sandbox) route, which uses hardcoded defaults and expires.
     *
     * @param  array<string, mixed> $validated
     * @throws Exception
     */
    private function persistTemporary(DungeonRoute $dungeonRoute, array $validated, int $dungeonId, ?User $user, GameVersion $gameVersion): bool
    {
        $dungeon = Dungeon::findOrFail($dungeonId);

        $userOrDefaultRegion = GameServerRegion::getUserOrDefaultRegion($user);
        // Can still be null if there are no seasons for this dungeon, like in Classic
        $hasBeenInSeason = $dungeon->hasBeenInSeason();
        $activeSeason    = $gameVersion->has_seasons && $hasBeenInSeason ? $this->resolveSeasonForTemporary($gameVersion, $dungeon, $userOrDefaultRegion) : null;

        $mappingVersionId = $dungeon->getCurrentMappingVersionOrFail($gameVersion, $user)->id;

        $attributes = [
            'author_id'                  => $user->id ?? -1,
            'public_key'                 => DungeonRoute::generateRandomPublicKey(),
            'dungeon_id'                 => $dungeonId,
            'mapping_version_id'         => $mappingVersionId,
            'season_id'                  => $activeSeason?->id,
            'faction_id'                 => 1,
            'seasonal_index'             => 0,
            'teeming'                    => false,
            'pull_gradient'              => '',
            'pull_gradient_apply_always' => false,
            'dungeon_difficulty'         => $this->resolveDungeonDifficulty($dungeon, isset($validated['dungeon_difficulty']) ? (int)$validated['dungeon_difficulty'] : null),
            'dungeon_start_id'           => $this->resolveDungeonStartId($mappingVersionId, $validated['dungeon_start_id'] ?? null),
            'title'                      => __('models.dungeonroute.title_temporary_route', ['dungeonName' => __($dungeon->name)]),
            'expires_at'                 => Carbon::now()->addHours(config('keystoneguru.sandbox_dungeon_route_expires_hours')),
        ] + ($hasBeenInSeason ? $this->levelRangeAttributes($validated['dungeon_route_level'] ?? null, $activeSeason?->key_level_max) : []);

        if (!$dungeonRoute->forceFill($attributes)->save()) {
            $this->log->saveTemporarySaveFailed(dungeonId: $dungeonId);

            return false;
        }

        if ($activeSeason !== null) {
            $dungeonRoute->ensureAffixGroup($activeSeason, $userOrDefaultRegion);
        }

        return true;
    }

    /**
     * Resolves which team the route ends up on. Which team holds a route is the author's call, not
     * every editor's: a team collaborator may edit a teammate's route, but moving it into a team of
     * their own would take it away from the team that granted them that edit right in the first
     * place. Putting it on a team then takes the same right as TeamAddRouteFormRequest: the
     * author must be a collaborator or higher of the target team, whoever makes the change.
     *
     * A request that leaves team_id where it already is always passes, so an ordinary collaborator
     * save is unaffected, as is an author who has since left the team the route sits on.
     *
     * @param array<string, mixed> $validated
     */
    private function resolveTeamId(DungeonRoute $dungeonRoute, array $validated, User $user): ?int
    {
        $currentTeamId = $dungeonRoute->team_id;

        if (!array_key_exists('team_id', $validated)) {
            return $currentTeamId;
        }

        $requestedTeamId = (int)$validated['team_id'];
        $requestedTeamId = $requestedTeamId > 0 ? $requestedTeamId : null;

        if ($requestedTeamId === $currentTeamId) {
            return $currentTeamId;
        }

        // For a route with no author of its own - one being created, or a sandbox route whose
        // author_id is the -1 placeholder until someone claims it - the caller is the author, so
        // this collapses to "a team I may add routes to". A site admin editing someone else's route
        // may only move it to a team its author could have added it to themselves
        $author = $dungeonRoute->exists && !$dungeonRoute->isSandbox() ? $dungeonRoute->author : $user;

        $mayAssign = ($author?->is($user) || $user->hasRole(Role::ROLE_ADMIN)) &&
            ($requestedTeamId === null || ($author !== null && (Team::find($requestedTeamId)?->canAddRoute($author) ?? false)));

        if (!$mayAssign) {
            $this->log->saveTeamAssignmentDenied(dungeonRouteId: $dungeonRoute->id ?? null, currentTeamId: $currentTeamId, requestedTeamId: $requestedTeamId, userId: $user->id);

            return $currentTeamId;
        }

        return $requestedTeamId;
    }

    /**
     * Syncs the route's user-selected child collections (attributes and party) from the request.
     *
     * @param array<string, mixed> $validated
     */
    private function syncRequestRelations(DungeonRoute $dungeonRoute, array $validated, bool $new): void
    {
        $newAttributes = $validated['attributes'] ?? [];
        if (!empty($newAttributes)) {
            $this->syncChildModels(
                $dungeonRoute,
                $new,
                DungeonRouteAttribute::class,
                RouteAttribute::whereIn('id', $newAttributes)->pluck('id')->map(static fn($id): array => ['route_attribute_id' => (int)$id])->all(),
            );
        }

        $this->syncParty($dungeonRoute, $validated, $new);
    }

    /**
     * Replaces the parts of the route's party that the request carries. Every value is stored with the slot of its party
     * member. An unset select submits "0", so clearing the party is a list of zeros and not an empty one.
     *
     * @param array<string, mixed> $validated
     */
    private function syncParty(DungeonRoute $dungeonRoute, array $validated, bool $new): void
    {
        $submittedClasses         = (array)($validated['class'] ?? []);
        $submittedSpecializations = (array)($validated['specialization'] ?? []);
        $submittedRaces           = (array)($validated['race'] ?? []);

        $knownClassIds           = CharacterClass::whereIn('id', $submittedClasses)->pluck('id', 'id');
        $classIdBySpecialization = CharacterClassSpecialization::whereIn('id', $submittedSpecializations)->pluck('character_class_id', 'id');
        $knownRaceIds            = CharacterRace::whereIn('id', $submittedRaces)->pluck('id', 'id');

        $classRows          = [];
        $specializationRows = [];
        $raceRows           = [];
        for ($slot = 0; $slot < (int)config('keystoneguru.party_size'); $slot++) {
            $specializationId = (int)($submittedSpecializations[$slot] ?? 0);
            // A specialization belongs to one class, and the form selects that class with it
            $classId = $classIdBySpecialization->get($specializationId) ?? $knownClassIds->get((int)($submittedClasses[$slot] ?? 0));
            $raceId  = $knownRaceIds->get((int)($submittedRaces[$slot] ?? 0));

            if ($classId !== null) {
                $classRows[] = ['character_class_id' => (int)$classId, 'slot' => $slot];
            }
            if ($classIdBySpecialization->has($specializationId)) {
                $specializationRows[] = ['character_class_specialization_id' => $specializationId, 'slot' => $slot];
            }
            if ($raceId !== null) {
                $raceRows[] = ['character_race_id' => (int)$raceId, 'slot' => $slot];
            }
        }

        if ($submittedClasses !== []) {
            $this->syncChildModels($dungeonRoute, $new, DungeonRoutePlayerClass::class, $classRows);
        }
        if ($submittedSpecializations !== []) {
            $this->syncChildModels($dungeonRoute, $new, DungeonRoutePlayerSpecialization::class, $specializationRows);
        }
        if ($submittedRaces !== []) {
            $this->syncChildModels($dungeonRoute, $new, DungeonRoutePlayerRace::class, $raceRows);
        }
    }

    /**
     * Replaces all of a route's rows in a child table with the given ones.
     *
     * @param class-string<Model>       $childModel
     * @param array<array<string, int>> $rows       Without the dungeon_route_id
     */
    private function syncChildModels(DungeonRoute $dungeonRoute, bool $new, string $childModel, array $rows): void
    {
        // A new route has no child rows, and deleting by its id only takes gap locks that deadlock
        // against concurrent route creations
        if (!$new) {
            $childModel::where('dungeon_route_id', $dungeonRoute->id)->delete();
        }

        if ($rows !== []) {
            $childModel::insert(array_map(static fn(array $row): array => ['dungeon_route_id' => $dungeonRoute->id] + $row, $rows));
        }
    }

    /**
     * Replaces the route's affix groups with the selected ones it may have. When none of them is valid, or
     * nothing was selected, the route keeps the groups it has, and a route without any gets the season's default.
     *
     * @param array<int, mixed> $newAffixes
     */
    private function applySelectedAffixGroups(
        DungeonRoute     $dungeonRoute,
        array            $newAffixes,
        ?Season          $activeSeason,
        GameServerRegion $region,
    ): void {
        if ($activeSeason === null) {
            return;
        }

        $affixGroupIds = $dungeonRoute->getSelectableAffixGroups($activeSeason)
            ->pluck('id')
            ->intersect(array_map(intval(...), $newAffixes));

        if ($affixGroupIds->isEmpty()) {
            $dungeonRoute->ensureAffixGroup($activeSeason, $region);

            return;
        }

        $dungeonRoute->affixgroups()->delete();
        foreach ($affixGroupIds as $affixGroupId) {
            DungeonRouteAffixGroup::create([
                'dungeon_route_id' => $dungeonRoute->id,
                'affix_group_id'   => $affixGroupId,
            ]);
        }

        // Reload the affixes relation
        $dungeonRoute->load('affixes');
    }

    /**
     * Resolves the dungeon difficulty for speedrun-enabled dungeons: keeps the chosen difficulty when it is one of the
     * dungeon's enabled speedrun difficulties, otherwise falls back to the first enabled difficulty. Non-speedrun
     * dungeons never have a difficulty, so a submitted value is discarded (defense in depth: see GitHub issue #3535,
     * where a stale value from a previously-selected speedrun dungeon could otherwise survive a dungeon switch).
     */
    private function resolveDungeonDifficulty(Dungeon $dungeon, ?int $difficulty): ?int
    {
        if (!$dungeon->speedrun_enabled) {
            return null;
        }

        if ($difficulty === null) {
            return null;
        }

        $enabledDifficulties = $dungeon->getEnabledSpeedrunDifficulties();

        if (in_array($difficulty, $enabledDifficulties, true)) {
            return $difficulty;
        }

        return $enabledDifficulties[0] ?? $difficulty;
    }

    /**
     * Resolves the chosen dungeon start, returning the id only when it belongs to the given mapping version.
     * Anything else (another dungeon's start, a stale mapping version) resolves to null, which later falls back
     * to the first start.
     */
    private function resolveDungeonStartId(?int $mappingVersionId, mixed $id): ?int
    {
        if ($id === null || $mappingVersionId === null) {
            return null;
        }

        return $this->dungeonStartRepository->isDungeonStartOfMappingVersion((int)$id, $mappingVersionId) ? (int)$id : null;
    }

    /**
     * Builds the level_min/level_max attributes from a "min;max" range, or none when nothing was provided.
     *
     * @return array{level_min?: int, level_max?: int|null}
     */
    private function levelRangeAttributes(mixed $rawLevel, ?int $seasonKeyLevelMax): array
    {
        [$levelMin, $levelMax] = $this->parseLevelRange($rawLevel, $seasonKeyLevelMax);
        if ($levelMin === null) {
            return [];
        }

        return ['level_min' => $levelMin, 'level_max' => $levelMax];
    }

    /**
     * A route's season is decided when it is created and stays fixed for its lifetime; it is only
     * resolved again when the route has no season at all, or when the save moved it to another dungeon.
     */
    private function resolveSeasonIdForSave(DungeonRoute $dungeonRoute, Dungeon $dungeon, bool $new, ?Season $editSeason): ?int
    {
        if ($new || $dungeonRoute->season_id === null || $dungeonRoute->dungeon_id !== $dungeon->id) {
            return $editSeason?->id;
        }

        return $dungeonRoute->season_id;
    }

    /**
     * The season whose affix groups the route may have: that of the route, or the dungeon's newest for a route that has
     * neither a season nor affix groups, or that this save moves to another dungeon.
     */
    private function resolveSeasonForEdit(DungeonRoute $dungeonRoute, Dungeon $dungeon): ?Season
    {
        $ownSeason = $dungeonRoute->exists && $dungeonRoute->dungeon_id === $dungeon->id ? $dungeonRoute->getSeasonWithAffixGroups() : null;

        return $ownSeason
            ?? $this->seasonService->getUpcomingSeasonForDungeon($dungeon)
            ?? $this->seasonService->getMostRecentSeasonForDungeon($dungeon);
    }

    private function resolveSeasonForTemporary(GameVersion $gameVersion, Dungeon $dungeon, GameServerRegion $region): ?Season
    {
        return $this->seasonService->getCurrentSeason($region, $gameVersion->expansion)
            ?? $this->seasonService->getMostRecentSeasonForDungeon($dungeon);
    }

    /**
     * Parses a "min;max" level range string.
     *
     * @return array{0: int|null, 1: int|null}
     */
    private function parseLevelRange(mixed $rawLevel, int|null $seasonKeyLevelMax): array
    {
        if ($rawLevel === null) {
            return [null, null];
        }

        $parts  = explode(';', (string)$rawLevel);
        $min    = (int)$parts[0];
        $maxRaw = isset($parts[1]) ? (int)$parts[1] : $seasonKeyLevelMax;
        $max    = $maxRaw !== null ? (int)$maxRaw : null;

        return [$min, $max];
    }
}
