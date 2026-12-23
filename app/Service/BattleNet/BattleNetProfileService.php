<?php

namespace App\Service\BattleNet;

use App\Models\CharacterClass;
use App\Models\CharacterRace;
use App\Models\Faction;
use App\Models\GameServerRegion;
use App\Service\BattleNet\Dtos\AccountCharacter;
use App\Service\BattleNet\Dtos\AccountCharactersFailure;
use App\Service\BattleNet\Dtos\AccountCharactersResult;
use App\Service\BattleNet\Dtos\SkippedCharacter;
use App\Service\BattleNet\Logging\BattleNetProfileServiceLoggingInterface;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;
use Throwable;

class BattleNetProfileService implements BattleNetProfileServiceInterface
{
    private const string ACCOUNT_PROFILE_URL = 'https://%s.api.blizzard.com/profile/user/wow';

    private const int TIMEOUT_SECONDS = 10;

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
}
