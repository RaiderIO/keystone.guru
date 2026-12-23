<?php

namespace App\Service\BattleNet;

use App\Models\CharacterClass;
use App\Models\CharacterRace;
use App\Models\Faction;
use App\Models\GameServerRegion;
use App\Models\UserCharacter;
use App\Service\BattleNet\Dtos\AccountCharacter;
use App\Service\BattleNet\Dtos\AccountCharactersFailure;
use App\Service\BattleNet\Dtos\AccountCharactersResult;
use App\Service\BattleNet\Dtos\CharacterRunsFailure;
use App\Service\BattleNet\Dtos\CharacterTimedRun;
use App\Service\BattleNet\Dtos\CharacterTimedRunsResult;
use App\Service\BattleNet\Dtos\SkippedCharacter;
use App\Service\BattleNet\Logging\BattleNetProfileServiceLoggingInterface;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;
use Throwable;

class BattleNetProfileService implements BattleNetProfileServiceInterface
{
    private const string ACCOUNT_PROFILE_URL = 'https://%s.api.blizzard.com/profile/user/wow';

    private const int TIMEOUT_SECONDS = 10;

    /** Region, realm slug, lowercase name and Blizzard's season id */
    private const string CHARACTER_SEASON_URL = 'https://%s.api.blizzard.com/profile/wow/character/%s/%s/mythic-keystone-profile/season/%d';

    /** Short, as a queued job makes many of these requests in a row. */
    private const int CHARACTER_TIMEOUT_SECONDS = 4;

    private const string HTTP_DATE_FORMAT = 'D, d M Y H:i:s \G\M\T';

    /** Without a locale a localized string such as the realm's name can be an object with every locale. */
    private const array LOCALES = [
        GameServerRegion::AMERICAS => 'en_US',
        GameServerRegion::EUROPE   => 'en_GB',
        GameServerRegion::TAIWAN   => 'zh_TW',
        GameServerRegion::KOREA    => 'ko_KR',
    ];

    /** A Pandaren that has not picked a side yet is NEUTRAL, and has no race on Keystone.guru. */
    private const array FACTIONS = [
        'ALLIANCE' => Faction::FACTION_ALLIANCE,
        'HORDE'    => Faction::FACTION_HORDE,
    ];

    public function __construct(
        private readonly BattleNetProfileServiceLoggingInterface $log,
    ) {
    }

    public function getAccountCharacters(#[SensitiveParameter] string $accessToken, array $regions): AccountCharactersResult
    {
        $this->log->getAccountCharactersStart(regions: $regions);

        try {
            /** @var Collection<int, AccountCharacter> $characters */
            $characters = collect();
            /** @var Collection<string, AccountCharactersFailure> $failures */
            $failures = collect();
            /** @var Collection<int, SkippedCharacter> $skippedCharacters */
            $skippedCharacters = collect();

            foreach (array_diff($regions, self::ACCOUNT_PROFILE_REGIONS) as $region) {
                $this->log->getAccountCharactersRegionNotSupported(region: $region);
                $failures->put($region, AccountCharactersFailure::RegionNotSupported);
            }

            $responses = $this->requestAccountProfiles($accessToken, array_intersect($regions, self::ACCOUNT_PROFILE_REGIONS));
            if ($responses === []) {
                return new AccountCharactersResult($characters, $failures, $skippedCharacters);
            }

            /** @var array<int, int> $classIds */
            $classIds = CharacterClass::query()->pluck('id', 'class_id')->all();
            /** @var array<int, int> $raceIds */
            $raceIds = CharacterRace::query()->pluck('id', 'race_id')->all();

            foreach ($responses as $region => $response) {
                $regionResult = $this->readResponse($region, $response, $classIds, $raceIds);

                if ($regionResult instanceof AccountCharactersFailure) {
                    $failures->put($region, $regionResult);
                    continue;
                }

                foreach ($regionResult as $character) {
                    $character instanceof SkippedCharacter ? $skippedCharacters->push($character) : $characters->push($character);
                }
            }

            return new AccountCharactersResult($characters, $failures, $skippedCharacters);
        } finally {
            $this->log->getAccountCharactersEnd();
        }
    }

    public function getCharacterTimedRuns(
        UserCharacter $userCharacter,
        int           $blizzardSeasonId,
        #[SensitiveParameter]
        string        $accessToken,
    ): CharacterTimedRunsResult {
        $region = $userCharacter->gameServerRegion->key;

        try {
            $response = Http::withToken($accessToken)
                ->withoutRedirecting()
                ->timeout(self::CHARACTER_TIMEOUT_SECONDS)
                ->acceptJson()
                ->get(sprintf(
                    self::CHARACTER_SEASON_URL,
                    $region,
                    rawurlencode($userCharacter->realm_slug),
                    rawurlencode(mb_strtolower($userCharacter->name)),
                    $blizzardSeasonId,
                ), [
                    'namespace' => sprintf('profile-%s', $region),
                    'locale'    => self::LOCALES[$region],
                ]);
        } catch (Throwable $throwable) {
            $this->log->getCharacterTimedRunsRequestFailed(userCharacterId: $userCharacter->id, exceptionClass: $throwable::class);

            return CharacterTimedRunsResult::failed(CharacterRunsFailure::ConnectionFailed);
        }

        if (!$response->successful()) {
            $this->log->getCharacterTimedRunsErrorStatus(userCharacterId: $userCharacter->id, status: $response->status());

            return CharacterTimedRunsResult::failed(match (true) {
                $response->notFound()        => CharacterRunsFailure::NotFound,
                $response->unauthorized()    => CharacterRunsFailure::TokenRejected,
                $response->tooManyRequests() => CharacterRunsFailure::RateLimited,
                $response->serverError()     => CharacterRunsFailure::ServerError,
                default                      => CharacterRunsFailure::UnexpectedStatus,
            }, $this->parseRetryAfter($response));
        }

        return $this->readTimedRuns($userCharacter, $response->json('best_runs'));
    }

    /**
     * @param array<string> $regions
     *
     * @return array<string, Response|Throwable> Keyed by region
     */
    private function requestAccountProfiles(#[SensitiveParameter] string $accessToken, array $regions): array
    {
        if ($regions === []) {
            return [];
        }

        /** @var array<string, Response|Throwable> $responses */
        $responses = Http::pool(static function (Pool $pool) use ($accessToken, $regions): void {
            foreach ($regions as $region) {
                $pool->as($region)
                    ->withToken($accessToken)
                    ->withoutRedirecting()
                    ->timeout(self::TIMEOUT_SECONDS)
                    ->acceptJson()
                    ->get(sprintf(self::ACCOUNT_PROFILE_URL, $region), [
                        'namespace' => sprintf('profile-%s', $region),
                        'locale'    => self::LOCALES[$region],
                    ]);
            }
        });

        return $responses;
    }

    /**
     * @param array<int, int> $classIds CharacterClass::$id by Blizzard class id
     * @param array<int, int> $raceIds  CharacterRace::$id by Blizzard race id
     *
     * @return list<AccountCharacter|SkippedCharacter>|AccountCharactersFailure
     */
    private function readResponse(
        string             $region,
        Response|Throwable $response,
        array              $classIds,
        array              $raceIds,
    ): array|AccountCharactersFailure {
        if ($response instanceof Throwable) {
            $this->log->getAccountCharactersRequestFailed(region: $region, message: $response->getMessage());

            return AccountCharactersFailure::ConnectionFailed;
        }

        if ($response->notFound()) {
            $this->log->getAccountCharactersNoCharacters(region: $region);

            return [];
        }

        if (!$response->successful()) {
            $this->log->getAccountCharactersErrorStatus(region: $region, status: $response->status());

            return match (true) {
                $response->unauthorized()    => AccountCharactersFailure::TokenRejected,
                $response->forbidden()       => AccountCharactersFailure::NeedsRelog,
                $response->tooManyRequests() => AccountCharactersFailure::RateLimited,
                $response->serverError()     => AccountCharactersFailure::ServerError,
                default                      => AccountCharactersFailure::UnexpectedResponse,
            };
        }

        $wowAccounts = $response->json('wow_accounts');
        if (!is_array($wowAccounts)) {
            $this->log->getAccountCharactersInvalidBody(region: $region);

            return AccountCharactersFailure::UnexpectedResponse;
        }

        return $this->readCharacters($region, $wowAccounts, $classIds, $raceIds);
    }

    /**
     * @param array<mixed>    $wowAccounts
     * @param array<int, int> $classIds
     * @param array<int, int> $raceIds
     *
     * @return list<AccountCharacter|SkippedCharacter>
     */
    private function readCharacters(string $region, array $wowAccounts, array $classIds, array $raceIds): array
    {
        $characters      = [];
        $characterCount  = 0;
        $incompleteCount = 0;
        $unknownClassIds = [];
        $unknownRaceIds  = [];

        foreach ($wowAccounts as $wowAccount) {
            $entries = data_get($wowAccount, 'characters');
            if (!is_array($entries)) {
                $incompleteCount++;
                $characters[] = new SkippedCharacter($region);

                continue;
            }

            foreach ($entries as $entry) {
                $blizzardCharacterId = data_get($entry, 'id');
                $name                = data_get($entry, 'name');
                $realmSlug           = data_get($entry, 'realm.slug');
                $realmName           = data_get($entry, 'realm.name');
                $classId             = data_get($entry, 'playable_class.id');
                $raceId              = data_get($entry, 'playable_race.id');
                $factionType         = data_get($entry, 'faction.type');
                $level               = data_get($entry, 'level');
                $skippedCharacter    = new SkippedCharacter(
                    $region,
                    is_string($realmSlug) && $realmSlug !== '' ? $realmSlug : null,
                    is_int($blizzardCharacterId) && $blizzardCharacterId > 0 ? $blizzardCharacterId : null,
                );

                if (
                    !is_int($blizzardCharacterId) || !is_string($name) || !is_string($realmSlug) || !is_string($realmName)
                    || !is_int($classId) || !is_int($raceId) || !is_int($level)
                    || !is_string($factionType) || !isset(self::FACTIONS[$factionType])
                ) {
                    $incompleteCount++;
                    $characters[] = $skippedCharacter;

                    continue;
                }

                if (!isset($classIds[$classId])) {
                    $unknownClassIds[$classId] = $classId;
                }
                if (!isset($raceIds[$raceId])) {
                    $unknownRaceIds[$raceId] = $raceId;
                }
                if (!isset($classIds[$classId], $raceIds[$raceId])) {
                    $characters[] = $skippedCharacter;

                    continue;
                }

                $characterCount++;
                $characters[] = new AccountCharacter(
                    region: $region,
                    blizzardCharacterId: $blizzardCharacterId,
                    name: $name,
                    realmSlug: $realmSlug,
                    realmName: $realmName,
                    characterClassId: $classIds[$classId],
                    characterRaceId: $raceIds[$raceId],
                    factionId: Faction::ALL[self::FACTIONS[$factionType]],
                    level: $level,
                );
            }
        }

        foreach ($unknownClassIds as $unknownClassId) {
            $this->log->getAccountCharactersUnknownClass(region: $region, classId: $unknownClassId);
        }
        foreach ($unknownRaceIds as $unknownRaceId) {
            $this->log->getAccountCharactersUnknownRace(region: $region, raceId: $unknownRaceId);
        }
        if ($incompleteCount > 0) {
            $this->log->getAccountCharactersIncompleteCharactersSkipped(region: $region, count: $incompleteCount);
        }
        $this->log->getAccountCharactersRegionRead(region: $region, characterCount: $characterCount);

        return $characters;
    }

    /**
     * Blizzard lists the best timed and the best untimed run of a dungeon next to each other.
     */
    private function readTimedRuns(UserCharacter $userCharacter, mixed $entries): CharacterTimedRunsResult
    {
        $timedRuns       = [];
        $readCount       = 0;
        $otherCount      = 0;
        $incompleteCount = 0;

        foreach (is_array($entries) ? $entries : [null] as $entry) {
            $challengeModeId = data_get($entry, 'dungeon.id');
            $keyLevel        = data_get($entry, 'keystone_level');
            $completedAt     = data_get($entry, 'completed_timestamp');
            $isTimed         = data_get($entry, 'is_completed_within_time');
            $members         = data_get($entry, 'members');

            if (!is_int($challengeModeId) || !is_int($keyLevel) || $keyLevel < 1 || !is_int($completedAt) || !is_bool($isTimed) || !is_array($members)) {
                $incompleteCount++;

                continue;
            }

            if (!in_array($userCharacter->blizzard_character_id, data_get($members, '*.character.id'), true)) {
                $otherCount++;

                continue;
            }

            $readCount++;
            if ($isTimed && $keyLevel > ($timedRuns[$challengeModeId]->keyLevel ?? 0)) {
                $timedRuns[$challengeModeId] = new CharacterTimedRun($challengeModeId, $keyLevel, Carbon::createFromTimestampMs($completedAt));
            }
        }

        if ($incompleteCount > 0 || $otherCount > 0) {
            $this->log->getCharacterTimedRunsLeftOut(
                userCharacterId: $userCharacter->id,
                incompleteCount: $incompleteCount,
                otherCharacterCount: $otherCount,
            );
        }

        return match (true) {
            $readCount > 0       => new CharacterTimedRunsResult(collect(array_values($timedRuns))),
            $incompleteCount > 0 => CharacterTimedRunsResult::failed(CharacterRunsFailure::UnreadableAnswer),
            $otherCount > 0      => CharacterTimedRunsResult::failed(CharacterRunsFailure::OtherCharacter),
            default              => new CharacterTimedRunsResult(collect()),
        };
    }

    /**
     * @return int|null Seconds; null when the header is missing or is neither a number nor an HTTP date
     */
    private function parseRetryAfter(Response $response): ?int
    {
        $retryAfter = trim($response->header('Retry-After'));
        if (ctype_digit($retryAfter)) {
            return (int)$retryAfter;
        }

        $date = DateTimeImmutable::createFromFormat(self::HTTP_DATE_FORMAT, $retryAfter, new DateTimeZone('UTC'));

        return $date === false ? null : max(0, $date->getTimestamp() - now()->getTimestamp());
    }
}
