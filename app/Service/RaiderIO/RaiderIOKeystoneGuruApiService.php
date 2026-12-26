<?php

namespace App\Service\RaiderIO;

use App\Models\Dungeon;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Season;
use App\Models\User;
use App\Models\UserCharacter;
use App\Service\CombatLogEvent\CombatLogEventServiceInterface;
use App\Service\CombatLogEvent\Dtos\CombatLogEventFilter;
use App\Service\RaiderIO\Dtos\CharacterScore;
use App\Service\RaiderIO\Dtos\CharacterTimedRun;
use App\Service\RaiderIO\Dtos\CharacterTimedRunsResult;
use App\Service\RaiderIO\Dtos\CombatLogSegment;
use App\Service\RaiderIO\Dtos\CombatLogSegmentsResponse;
use App\Service\RaiderIO\Dtos\CombatLogSegmentsResult;
use App\Service\RaiderIO\Dtos\HeatmapDataFilter;
use App\Service\RaiderIO\Dtos\HeatmapDataResponse\HeatmapDataResponse;
use App\Service\RaiderIO\Dtos\SearchAdvancedRun;
use App\Service\RaiderIO\Dtos\SearchAdvancedRunsFilter;
use App\Service\RaiderIO\Dtos\SearchAdvancedRunsResponse;
use App\Service\RaiderIO\Enums\CombatLogSegmentsUnavailableReason;
use App\Service\RaiderIO\Enums\RaiderIOFaction;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * This service mocks the RaiderIO API service and returns data from Keystone.guru instead for the interim
 */
class RaiderIOKeystoneGuruApiService implements RaiderIOApiServiceInterface
{
    /** Hardcoded retail spec IDs used to populate fake runs for local testing. */
    private const array FAKE_SPEC_IDS = [66, 70, 105, 250, 269];

    /** Hardcoded challenge mode ID used to populate fake runs (Seat of the Triumvirate). */
    private const int FAKE_CHALLENGE_MODE_ID = 239;

    /** Hardcoded dungeon zone ID matching the challenge mode ID above. */
    private const int FAKE_DUNGEON_ZONE_ID = 8910;

    /** Faction used to populate fake runs that were not asked for a specific one. */
    private const RaiderIOFaction FAKE_FACTION = RaiderIOFaction::Alliance;

    /** Key level of the fake timed run a linked character has of every dungeon in a season. */
    private const int FAKE_TIMED_KEY_LEVEL = 10;

    private const float FAKE_SCORE = 2345.6;

    private const string FAKE_SCORE_COLOR = '#a335ee';

    public function __construct(
        private readonly SeasonServiceInterface         $seasonService,
        private readonly CombatLogEventServiceInterface $combatLogEventService,
    ) {
    }

    public function getHeatmapData(HeatmapDataFilter $heatmapDataFilter, MapFacadeStyle $mapFacadeStyle, ?User $user = null): HeatmapDataResponse
    {
        return HeatmapDataResponse::fromArray(
            ($this->combatLogEventService->getGridAggregation(
                CombatLogEventFilter::fromHeatmapDataFilter($this->seasonService, $heatmapDataFilter),
                $mapFacadeStyle,
            ) ?? throw new RuntimeException('Unable to aggregate the heatmap data'))->toArray(),
        );
    }

    public function searchAdvancedRuns(SearchAdvancedRunsFilter $filter): SearchAdvancedRunsResponse
    {
        $zipFiles = $this->getS3ZipFiles();

        if (empty($zipFiles)) {
            return new SearchAdvancedRunsResponse([], 0);
        }

        $dungeonZoneId   = $filter->dungeon?->zone_id ?? self::FAKE_DUNGEON_ZONE_ID; // @phpstan-ignore nullsafe.neverNull
        $challengeModeId = $filter->dungeon?->challenge_mode_id ?? self::FAKE_CHALLENGE_MODE_ID; // @phpstan-ignore nullsafe.neverNull
        $specBlizzardIds = $filter->specs->pluck('specialization_id')->map('intval')->values()->all();
        $memberSpecIds   = !empty($specBlizzardIds) ? $specBlizzardIds : self::FAKE_SPEC_IDS;
        // Reflected back the same way the dungeon and the specs are: the poller records a fake run
        // against the very criteria it searched with, so a filter this mock ignored would leave that
        // criterion's budget stuck at zero for as long as the mock is enabled.
        $faction = RaiderIOFaction::fromFaction($filter->faction) ?? self::FAKE_FACTION;

        $runs = [];
        foreach ($zipFiles as $index => $filePath) {
            $runs[] = new SearchAdvancedRun(
                id:              $index + 1,
                challengeModeId: $challengeModeId,
                dungeonZoneId:   $dungeonZoneId,
                memberSpecIds:   $memberSpecIds,
                mythicLevel:     $filter->mythicLevelMin,
                affixes:         [],
                faction:         $faction->value,
            );
        }

        return new SearchAdvancedRunsResponse($runs, count($runs));
    }

    public function getCombatLogSegmentsForRun(Season $season, int $runId, ?string $seasonSlug = null): CombatLogSegmentsResult
    {
        $zipFiles = $this->getS3ZipFiles();

        if (empty($zipFiles)) {
            return CombatLogSegmentsResult::unavailable(CombatLogSegmentsUnavailableReason::NotUploadedYet);
        }

        $s3Path = $zipFiles[array_rand($zipFiles)] ?? null;

        if ($s3Path === null) {
            return CombatLogSegmentsResult::unavailable(CombatLogSegmentsUnavailableReason::NotUploadedYet);
        }

        try {
            $downloadUrl = Storage::disk('s3_combat_logs')->temporaryUrl($s3Path, now()->addMinutes(30));
        } catch (RuntimeException) {
            $downloadUrl = Storage::disk('s3_combat_logs')->url($s3Path);
        }

        return CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(
            sourceUserId: 0,
            segments:     [
                new CombatLogSegment(
                    id:          1,
                    type:        'combat_log',
                    downloadUrl: $downloadUrl,
                ),
            ],
        ));
    }

    public function getCharacterTimedRuns(UserCharacter $userCharacter, Season $season, Collection $scoreSeasons): CharacterTimedRunsResult
    {
        return CharacterTimedRunsResult::answered(
            $userCharacter->characterClass->slug,
            $season->dungeons()->whereNotNull('challenge_mode_id')->get()
                ->map(static fn(Dungeon $dungeon): CharacterTimedRun => new CharacterTimedRun(
                    challengeModeId:     (int)$dungeon->challenge_mode_id,
                    keyLevel:            self::FAKE_TIMED_KEY_LEVEL,
                    completedAt:         $season->start($userCharacter->gameServerRegion),
                    isOfRequestedSeason: true,
                ))
                ->toBase(),
            $scoreSeasons->toBase()->keyBy('id')->map(static fn(): CharacterScore => new CharacterScore(self::FAKE_SCORE, self::FAKE_SCORE_COLOR)),
        );
    }

    /**
     * @return string[]
     */
    private function getS3ZipFiles(): array
    {
        try {
            return collect(Storage::disk('s3_combat_logs')->files(''))
                ->filter(fn(string $path): bool => str_ends_with($path, '.zip'))
                ->values()
                ->all();
        } catch (Throwable) {
            return [];
        }
    }
}
