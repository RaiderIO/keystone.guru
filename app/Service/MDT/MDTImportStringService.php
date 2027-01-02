<?php

namespace App\Service\MDT;

use App\Logic\MDT\Conversion;
use App\Logic\MDT\Exception\ImportError;
use App\Logic\MDT\Exception\ImportWarning;
use App\Logic\MDT\Exception\InvalidMDTDungeonException;
use App\Logic\MDT\Exception\InvalidMDTStringException;
use App\Logic\MDT\Exception\MDTStringParseException;
use App\Logic\MDT\Exception\MDTStringPasteDefectException;
use App\Logic\MDT\IO\MDTPasteDefect;
use App\Models\Affix;
use App\Models\AffixGroup\AffixGroup;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAffixGroup;
use App\Models\Faction;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\MDTImport;
use App\Models\PublishedState;
use App\Models\User;
use App\Service\Mapping\MappingServiceInterface;
use App\Service\MDT\Import\ObjectImporter;
use App\Service\MDT\Import\PullImporter;
use App\Service\MDT\Import\RaidMarkerImporter;
use App\Service\MDT\Import\RiftOffsetImporter;
use App\Service\MDT\Logging\MDTImportStringServiceLoggingInterface;
use App\Service\MDT\Models\ImportStringDetails;
use App\Service\MDT\Models\ImportStringObjects;
use App\Service\MDT\Models\ImportStringPulls;
use App\Service\MDT\Models\ImportStringRaidMarkers;
use App\Service\MDT\Models\ImportStringRiftOffsets;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Exception;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Class MDTImportStringService
 *
 * @author Wouter
 *
 * @since 09/11/2022
 */
class MDTImportStringService extends MDTBaseService implements MDTImportStringServiceInterface
{
    /** No keystone gets anywhere near this; a string claiming a higher one is broken or crafted. */
    private const int MAX_KEY_LEVEL = 100;

    /** @var string The MDT encoded string that's currently staged for conversion to a DungeonRoute. */
    private string $encodedString;

    public function __construct(
        /** @var SeasonServiceInterface Used for grabbing info about the current M+ season. */
        private readonly SeasonServiceInterface                 $seasonService,
        private readonly SeasonAffixGroupServiceInterface       $seasonAffixGroupService,
        private readonly MDTImportStringServiceLoggingInterface $log,
        private readonly PullImporter                           $pullImporter,
        private readonly ObjectImporter                         $objectImporter,
        private readonly RiftOffsetImporter                     $riftOffsetImporter,
        private readonly RaidMarkerImporter                     $raidMarkerImporter,
        private readonly MappingServiceInterface                $mappingService,
    ) {
        parent::__construct($log);
    }

    /**
     * @param  Collection<int, ImportWarning> $warnings
     * @param  array<int|string, mixed>       $decoded
     * @throws Exception
     */
    private function parseAffixes(
        Collection       $warnings,
        array            $decoded,
        Dungeon          $dungeon,
        GameServerRegion $region,
        bool             $importAsThisWeek = false,
    ): ?AffixGroup {
        if (!$dungeon->hasBeenInSeason()) {
            return null;
        }

        $affixGroup = Conversion::convertWeekToAffixGroup($this->seasonService, $dungeon, $decoded['week'] ?? null, $region);

        // If affix group not found or
        if ($importAsThisWeek || $affixGroup === null) {
            $activeSeason = $this->seasonService->getActiveSeasonForDungeon($dungeon, $region);
            if ($activeSeason !== null) {
                $affixGroup = $this->seasonAffixGroupService->getDefaultAffixGroup($activeSeason, $region);
            }
        }

        return $affixGroup;
    }

    /**
     * Gets an array that represents the currently set MDT string.
     * @return array<int|string, mixed>|null
     */
    public function getDecoded(): ?array
    {
        return $this->decode($this->encodedString);
    }

    /**
     * @param  Collection<int, ImportWarning> $warnings
     * @param  Collection<int, ImportError>   $errors
     * @throws InvalidMDTDungeonException
     * @throws InvalidMDTStringException
     * @throws MDTStringParseException
     */
    public function getDetails(
        Collection       $warnings,
        Collection       $errors,
        GameServerRegion $region,
        ?GameVersion     $gameVersion = null,
    ): ImportStringDetails {
        try {
            $this->log->getDetailsStart();

            $decoded = $this->decode($this->encodedString);

            if ($decoded === null) {
                throw new MDTStringParseException(__('services.mdt.io.import_string.unable_to_decode_mdt_import_string'));
            }

            // Check if it's valid
            /** @phpstan-ignore argument.type (Lua C extension uses string-based function name calling) */
            $isValid = $this->getLua()->call('ValidateImportPreset', [$decoded]);

            if (!$isValid) {
                throw new InvalidMDTStringException(__('services.mdt.io.import_string.unable_to_validate_mdt_import_string'));
            }

            $warnings = collect();
            $errors   = collect();

            $this->addPastedTwiceWarning($warnings);

            $dungeon = Conversion::convertMDTDungeonIDToDungeon($decoded['value']['currentDungeonIdx']);
            // Preview against the same mapping version the actual import will use, so the stats match (#3380).
            $mappingVersion = $this->mappingService->getMappingVersionForMdtAddonVersion(
                $dungeon,
                isset($decoded['addonVersion']) ? (int)$decoded['addonVersion'] : null,
                $gameVersion,
            ) ?? throw new InvalidMDTStringException(sprintf('No mapping version found for dungeon %s', $dungeon->key));

            /** @var AffixGroup|null $affixGroup */
            $affixGroup = $this->parseAffixes($warnings, $decoded, $dungeon, $region);

            $importStringPulls = $this->pullImporter->parseValuePulls(new ImportStringPulls(
                $warnings,
                $errors,
                $dungeon,
                $mappingVersion,
                $affixGroup?->hasAffix(Affix::AFFIX_TEEMING) ?? false,
                null,
                $decoded['value']['pulls'],
            ));

            $importStringObjects = $this->objectImporter->parseObjects(new ImportStringObjects(
                $warnings,
                $errors,
                $dungeon,
                $mappingVersion,
                $importStringPulls->getKillZoneAttributes(),
                $decoded['objects'],
            ), false);

            $currentSeason               = $this->seasonService->getCurrentSeason($region, $dungeon->expansion);
            $currentAffixGroupForDungeon = $currentSeason !== null ? $this->seasonAffixGroupService->getCurrentAffixGroup($currentSeason, $region) : null;

            return new ImportStringDetails(
                $warnings,
                $errors,
                $dungeon,
                collect([$affixGroup?->getTextAttribute() ?? '']),
                $affixGroup !== null && $currentAffixGroupForDungeon !== null &&
                $affixGroup->id === $currentAffixGroupForDungeon->id,
                $importStringPulls->getKillZoneAttributes()->count(),
                $importStringObjects->getPaths()->count(),
                $importStringObjects->getLines()->count(),
                $importStringObjects->getArrows()->count(),
                $importStringObjects->getMapIcons()->count(),
                $importStringObjects->getMapTexts()->count(),
                $importStringPulls->getEnemyForces(),
                $importStringPulls->isRouteTeeming() ?
                    $importStringPulls->getMappingVersion()->enemy_forces_required_teeming :
                    $importStringPulls->getMappingVersion()->enemy_forces_required,
                $mappingVersion,
            );
        } finally {
            $this->log->getDetailsEnd();
        }
    }

    /**
     * Gets the dungeon route based on the currently encoded string.
     *
     * @param                                 $warnings         Collection Collection that is passed by reference in which any warnings are stored.
     * @param  Collection<int, ImportWarning> $warnings
     * @param  Collection<int, ImportError>   $errors
     * @param                                 $sandbox          boolean True to mark the dungeon as a sandbox route which will be automatically deleted at a later stage.
     * @param                                 $save             bool True to save the route and all associated models, false to not save & couple.
     * @param                                 $importAsThisWeek bool True to replace the imported affixes with this week's affixes instead
     * @return DungeonRoute                   DungeonRoute if the route could be constructed
     *
     * @throws InvalidMDTStringException
     * @throws MDTStringParseException
     * @throws Exception
     */
    public function getDungeonRoute(
        Collection       $warnings,
        Collection       $errors,
        GameServerRegion $region,
        bool             $sandbox = false,
        bool             $save = false,
        bool             $assignNotesToPulls = true,
        bool             $importAsThisWeek = false,
        ?User            $user = null,
        ?GameVersion     $gameVersion = null,
    ): DungeonRoute {
        $error = null;

        // Keep track of the import
        $mdtImport = MDTImport::create([
            'dungeon_route_id' => null,
            'import_string'    => $this->encodedString,
        ]);

        try {
            $this->log->getDungeonRouteStart(sandbox: $sandbox, save: $save, importAsThisWeek: $importAsThisWeek);

            try {
                $decoded = $this->decode($this->encodedString);
            } catch (MDTStringPasteDefectException $mdtStringPasteDefectException) {
                $error = $mdtStringPasteDefectException->getMessage();

                throw $mdtStringPasteDefectException;
            }

            if ($decoded === null) {
                $error = __('services.mdt.io.import_string.unable_to_decode_mdt_import_string');

                throw new MDTStringParseException($error);
            }

            $this->addPastedTwiceWarning($warnings);

            // Check if it's valid
            /** @phpstan-ignore argument.type (Lua C extension uses string-based function name calling) */
            $isValid = $this->getLua()->call('ValidateImportPreset', [$decoded]);

            if (!$isValid) {
                $error = __('services.mdt.io.import_string.unable_to_validate_mdt_import_string');

                throw new InvalidMDTStringException($error);
            }

            $dungeon = Conversion::convertMDTDungeonIDToDungeon($decoded['value']['currentDungeonIdx']);
            // Attach the route to the mapping version matching the MDT version the string was built with,
            // so routes imported from older strings are flagged as outdated and offered an upgrade (#3380).
            $currentMappingVersion = $this->mappingService->getMappingVersionForMdtAddonVersion(
                $dungeon,
                isset($decoded['addonVersion']) ? (int)$decoded['addonVersion'] : null,
                $gameVersion,
            ) ?? throw new InvalidMDTStringException(sprintf('No mapping version found for dungeon %s', $dungeon->key));

            $affixGroup = $this->parseAffixes($warnings, $decoded, $dungeon, $region, $importAsThisWeek);

            // Create a dungeon route
            $titleSlug   = Str::slug($decoded['text']);
            $season      = $affixGroup?->loadMissing('season')->season ?? $this->seasonService->getMostRecentSeasonForDungeon($dungeon);
            $mdtKeyLevel = filter_var($decoded['difficulty'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => self::MAX_KEY_LEVEL],
            ]);
            $keyLevelMin = $keyLevelMax = null;
            if ($dungeon->hasBeenInSeason()) {
                $keyLevelMin = $mdtKeyLevel !== false ? $mdtKeyLevel : ($season?->key_level_min ?? 2); // @phpstan-ignore nullsafe.neverNull
                $keyLevelMax = $mdtKeyLevel !== false ? $mdtKeyLevel : ($season?->key_level_max ?? 2); // @phpstan-ignore nullsafe.neverNull
            }

            $dungeonRoute = DungeonRoute::create([
                'author_id'          => $sandbox || $user === null ? -1 : $user->id,
                'dungeon_id'         => $dungeon->id,
                'mapping_version_id' => $currentMappingVersion->id,
                'season_id'          => $season?->id,
                // Undefined if not defined, otherwise 1 = horde, 2 = alliance (and default if out of range)
                'faction_id' => isset($decoded['faction']) ?
                    ((int)$decoded['faction'] === 1 ? Faction::ALL[Faction::FACTION_HORDE] : Faction::ALL[Faction::FACTION_ALLIANCE])
                    : Faction::ALL[Faction::FACTION_UNSPECIFIED],
                'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
                // Needs to be explicit otherwise redirect to edit will not have this value
                'public_key' => DungeonRoute::generateRandomPublicKey(),
                'teeming'    => boolval($decoded['value']['teeming'] ?? false),
                'title'      => empty($titleSlug) ? __($dungeon->name, [], 'en_US') : mb_substr((string)$decoded['text'], 0, DungeonRoute::TITLE_MAX_LENGTH),
                'level_min'  => $keyLevelMin,
                'level_max'  => $keyLevelMax,
                'expires_at' => $sandbox ? Carbon::now()->addHours(config('keystoneguru.sandbox_dungeon_route_expires_hours'))->toDateTimeString() : null,
            ]);

            // Set some relations here so we can reference them later
            $dungeonRoute->setRelation('dungeon', $dungeon);
            $dungeonRoute->setRelation('mappingVersion', $currentMappingVersion);

            // Set the affix for this route
            $this->applyAffixGroupToDungeonRoute($affixGroup, $dungeonRoute);

            // Create a path and map icons for MDT rift offsets
            if (isset($decoded['value']['riftOffsets'])) {
                $importStringRiftOffsets = $this->riftOffsetImporter->parseRiftOffsets(new ImportStringRiftOffsets(
                    $warnings,
                    $dungeon,
                    $currentMappingVersion,
                    $dungeonRoute->seasonal_index,
                    $decoded['value']['riftOffsets'],
                    $decoded['week'] ?? null,
                ), $user);

                $this->riftOffsetImporter->applyRiftOffsetsToDungeonRoute($importStringRiftOffsets, $dungeonRoute);
            }

            // Create killzones and attach enemies
            $importStringPulls = $this->pullImporter->parseValuePulls(new ImportStringPulls(
                $warnings,
                $errors,
                $dungeonRoute->dungeon,
                $dungeonRoute->getMappingVersionOrFail(),
                $dungeonRoute->teeming,
                $dungeonRoute->seasonal_index,
                $decoded['value']['pulls'],
            ));

            // For each object the user created
            $importStringObjects = $this->objectImporter->parseObjects(new ImportStringObjects(
                $warnings,
                $errors,
                $dungeonRoute->dungeon,
                $dungeonRoute->getMappingVersionOrFail(),
                $importStringPulls->getKillZoneAttributes(),
                $decoded['objects'],
            ), $assignNotesToPulls);

            // Raid target icons assigned to enemies (MDT's "enemyAssignments")
            $importStringRaidMarkers = null;
            if (!empty($decoded['value']['enemyAssignments'])) {
                $importStringRaidMarkers = $this->raidMarkerImporter->parseEnemyAssignments(new ImportStringRaidMarkers(
                    $warnings,
                    $dungeonRoute->dungeon,
                    $dungeonRoute->getMappingVersionOrFail(),
                    $decoded['value']['enemyAssignments'],
                ));
            }

            if ($errors->isNotEmpty()) {
                // Get rid of it again!
                $dungeonRoute->delete();

                throw new InvalidMDTStringException('Unable to MDT import string - there have been errors converting your string to a route');
            } else {
                // Only after parsing objects too since they may adjust the pulls before inserting
                $this->pullImporter->applyPullsToDungeonRoute($importStringPulls, $dungeonRoute);

                $this->objectImporter->applyObjectsToDungeonRoute($importStringObjects, $dungeonRoute);

                if ($importStringRaidMarkers !== null) {
                    $this->raidMarkerImporter->applyRaidMarkersToDungeonRoute($importStringRaidMarkers, $dungeonRoute);
                }

                // Successfully imported!
                $mdtImport->update(['dungeon_route_id' => $dungeonRoute->id]);
            }

            return $dungeonRoute;
        } finally {
            if ($error !== null) {
                $mdtImport->update(['error' => $error]);
            }

            $this->log->getDungeonRouteEnd();
        }
    }

    /**
     * MDT2Codec decodes a string holding a second export by importing only the first one.
     *
     * @param Collection<int, ImportWarning> $warnings
     */
    private function addPastedTwiceWarning(Collection $warnings): void
    {
        if (!MDTPasteDefect::containsMultipleExports($this->encodedString)) {
            return;
        }

        $warnings->push(new ImportWarning(
            __('services.mdt.io.import_string.category.mdt_string'),
            __('services.mdt.io.import_string.mdt_string_pasted_twice'),
            ['details' => __('services.mdt.io.import_string.mdt_string_pasted_twice_details')],
        ));
    }

    private function applyAffixGroupToDungeonRoute(?AffixGroup $affixGroup, DungeonRoute $dungeonRoute): void
    {
        if ($affixGroup === null) {
            return;
        }

        // Something we can save to the database
        DungeonRouteAffixGroup::create([
            'affix_group_id'   => $affixGroup->id,
            'dungeon_route_id' => $dungeonRoute->id,
        ]);

        // Apply the seasonal index to the route
        $dungeonRoute->update(['seasonal_index' => $affixGroup->seasonal_index ?? 0]);
    }

    /**
     * Sets the encoded string to be staged for translation to a DungeonRoute.
     *
     * @param $encodedString string The MDT encoded string.
     */
    public function setEncodedString(string $encodedString): self
    {
        $this->encodedString = $encodedString;

        $this->log->setEncodedStringEncodedString(encodedString: $encodedString);

        return $this;
    }
}
