<?php

namespace Tests\Feature\App\Service\BattleNet;

use App\Models\CharacterClass;
use App\Models\CharacterRace;
use App\Models\Faction;
use App\Models\GameServerRegion;
use App\Service\BattleNet\BattleNetProfileServiceInterface;
use App\Service\BattleNet\Dtos\AccountCharacter;
use App\Service\BattleNet\Dtos\AccountCharactersFailure;
use App\Service\BattleNet\Dtos\SkippedCharacter;
use App\Service\BattleNet\Logging\BattleNetProfileServiceLoggingInterface;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\LoggedEvents;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('BattleNet')]
#[Group(Tier::FULL)]
final class BattleNetProfileServiceTest extends PublicTestCase
{
    private const string ACCESS_TOKEN = 'EUtestAccessTokenThatMustStaySecret';

    private const string US_URL = 'https://us.api.blizzard.com/*';
    private const string EU_URL = 'https://eu.api.blizzard.com/*';

    private const int BLIZZARD_CLASS_ID_MAGE = 8;

    private const int BLIZZARD_RACE_ID_HUMAN = 1;
    private const int BLIZZARD_RACE_ID_ORC   = 2;

    private const int UNKNOWN_BLIZZARD_ID = 999999;

    private LoggedEvents $loggedEvents;

    #[Test]
    public function getAccountCharacters_givenCharactersInTwoRegions_returnsBothWithKeystoneGuruIds(): void
    {
        // Arrange
        Http::fake([
            self::US_URL => Http::response($this->accountProfile([
                $this->character(['id' => 101, 'name' => 'Usmage', 'level' => 80]),
            ])),
            // Two WoW accounts on one Battle.net account
            self::EU_URL => Http::response(['wow_accounts' => [
                ['id' => 1, 'characters' => [
                    $this->character([
                        'id'            => 201,
                        'name'          => 'Éumage',
                        'realm'         => ['id' => 1, 'name' => 'Tarren Mill', 'slug' => 'tarren-mill'],
                        'playable_race' => ['id' => self::BLIZZARD_RACE_ID_ORC],
                        'faction'       => ['type' => 'HORDE'],
                    ]),
                ]],
                ['id' => 2, 'characters' => [$this->character(['id' => 202])]],
                ['id' => 3],
            ]]),
        ]);

        // Act
        $result = $this->createService()->getAccountCharacters(self::ACCESS_TOKEN, [GameServerRegion::AMERICAS, GameServerRegion::EUROPE]);

        // Assert
        $this->assertFalse($result->hasFailures());
        $this->assertSame([101, 201, 202], $result->characters->pluck('blizzardCharacterId')->all());

        $mageId = CharacterClass::query()->where('key', CharacterClass::CHARACTER_CLASS_MAGE)->firstOrFail()->id;
        $this->assertEquals(new AccountCharacter(
            region: GameServerRegion::AMERICAS,
            blizzardCharacterId: 101,
            name: 'Usmage',
            realmSlug: 'area-52',
            realmName: 'Area 52',
            characterClassId: $mageId,
            characterRaceId: $this->raceId(CharacterRace::CHARACTER_RACE_HUMAN),
            factionId: Faction::ALL[Faction::FACTION_ALLIANCE],
            level: 80,
        ), $result->characters[0]);
        $this->assertEquals(new AccountCharacter(
            region: GameServerRegion::EUROPE,
            blizzardCharacterId: 201,
            name: 'Éumage',
            realmSlug: 'tarren-mill',
            realmName: 'Tarren Mill',
            characterClassId: $mageId,
            characterRaceId: $this->raceId(CharacterRace::CHARACTER_RACE_ORC),
            factionId: Faction::ALL[Faction::FACTION_HORDE],
            level: 90,
        ), $result->characters[1]);
    }

    #[Test]
    #[DataProvider('getAccountCharacters_givenARegion_requestsItsOwnHost_DataProvider')]
    public function getAccountCharacters_givenARegion_requestsItsOwnHost(string $region, string $url): void
    {
        // Arrange
        Http::fake(['*' => Http::response($this->accountProfile([]))]);

        // Act
        $result = $this->createService()->getAccountCharacters(self::ACCESS_TOKEN, [$region]);

        // Assert
        $this->assertFalse($result->hasFailures());
        Http::assertSentCount(1);
        Http::assertSent(static fn(Request $request): bool => $request->method() === 'GET' &&
            $request->url() === $url &&
            $request->hasHeader('Authorization', sprintf('Bearer %s', self::ACCESS_TOKEN)));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function getAccountCharacters_givenARegion_requestsItsOwnHost_DataProvider(): array
    {
        return [
            'us' => [GameServerRegion::AMERICAS, 'https://us.api.blizzard.com/profile/user/wow?namespace=profile-us&locale=en_US'],
            'eu' => [GameServerRegion::EUROPE, 'https://eu.api.blizzard.com/profile/user/wow?namespace=profile-eu&locale=en_GB'],
            'tw' => [GameServerRegion::TAIWAN, 'https://tw.api.blizzard.com/profile/user/wow?namespace=profile-tw&locale=zh_TW'],
            'kr' => [GameServerRegion::KOREA, 'https://kr.api.blizzard.com/profile/user/wow?namespace=profile-kr&locale=ko_KR'],
        ];
    }

    #[Test]
    public function getAccountCharacters_givenEveryBattleNetRegion_reportsOnlyChinaAsNotSupported(): void
    {
        // Arrange
        Http::fake(['*' => Http::response($this->accountProfile([]))]);

        // Act
        $result = $this->createService()->getAccountCharacters(self::ACCESS_TOKEN, GameServerRegion::BATTLE_NET_REGIONS);

        // Assert
        $this->assertSame([GameServerRegion::CHINA => AccountCharactersFailure::RegionNotSupported], $result->failures->all());
        Http::assertSentCount(count(GameServerRegion::BATTLE_NET_REGIONS) - 1);
        Http::assertNotSent(static fn(Request $request): bool => !str_contains($request->url(), '.api.blizzard.com/'));
    }

    #[Test]
    public function getAccountCharacters_givenARegionWithoutCharacters_returnsNoFailure(): void
    {
        // Arrange
        Http::fake([
            self::US_URL => Http::response(['code' => 404, 'type' => 'BLZWEBAPI00000404', 'detail' => 'Not Found'], 404),
            self::EU_URL => Http::response($this->accountProfile([$this->character(['id' => 201])])),
        ]);

        // Act
        $result = $this->createService()->getAccountCharacters(self::ACCESS_TOKEN, [GameServerRegion::AMERICAS, GameServerRegion::EUROPE]);

        // Assert
        $this->assertFalse($result->hasFailures());
        $this->assertSame([201], $result->characters->pluck('blizzardCharacterId')->all());
    }

    /**
     * @param Closure(): (PromiseInterface|Closure) $response
     */
    #[Test]
    #[DataProvider('getAccountCharacters_givenAFailingRegion_DataProvider')]
    public function getAccountCharacters_givenAFailingRegion_returnsItsFailureAndTheOtherRegionsCharacters(
        Closure                  $response,
        AccountCharactersFailure $expectedFailure,
        string                   $expectedEvent,
    ): void {
        // Arrange
        Http::fake([
            self::US_URL => $response(),
            self::EU_URL => Http::response($this->accountProfile([$this->character(['id' => 201])])),
        ]);

        // Act
        $result = $this->createService()->getAccountCharacters(self::ACCESS_TOKEN, [GameServerRegion::AMERICAS, GameServerRegion::EUROPE]);

        // Assert
        $this->assertSame([GameServerRegion::AMERICAS => $expectedFailure], $result->failures->all());
        $this->assertSame([201], $result->characters->pluck('blizzardCharacterId')->all());
        $this->assertSame(1, $this->loggedEvents->count($expectedEvent));
        $this->assertSame(GameServerRegion::AMERICAS, $this->loggedEvents->context($expectedEvent)['region']);

        $logged = array_map(fn(string $event): array => $this->loggedEvents->context($event), $this->loggedEvents->names());
        $this->assertStringNotContainsString(self::ACCESS_TOKEN, print_r($logged, true), 'The access token must not be logged');
        $this->assertStringNotContainsString(self::ACCESS_TOKEN, print_r($result, true), 'The access token must not be in the result');
    }

    /**
     * @return array<string, array{Closure(): (PromiseInterface|Closure), AccountCharactersFailure, string}>
     */
    public static function getAccountCharacters_givenAFailingRegion_DataProvider(): array
    {
        $status = static fn(int $status): Closure => static fn(): PromiseInterface => Http::response(['code' => $status], $status);

        return [
            '401 token rejected' => [$status(401), AccountCharactersFailure::TokenRejected, 'getAccountCharactersErrorStatus'],
            '403 needs relog'    => [$status(403), AccountCharactersFailure::NeedsRelog, 'getAccountCharactersErrorStatus'],
            '429 rate limited'   => [$status(429), AccountCharactersFailure::RateLimited, 'getAccountCharactersErrorStatus'],
            '500 server error'   => [$status(500), AccountCharactersFailure::ServerError, 'getAccountCharactersErrorStatus'],
            '503 server error'   => [$status(503), AccountCharactersFailure::ServerError, 'getAccountCharactersErrorStatus'],
            '400 other status'   => [$status(400), AccountCharactersFailure::UnexpectedResponse, 'getAccountCharactersErrorStatus'],
            'timeout'            => [
                static fn(): Closure => Http::failedConnection('cURL error 28: Operation timed out after 10001 milliseconds'),
                AccountCharactersFailure::ConnectionFailed,
                'getAccountCharactersRequestFailed',
            ],
            'body that is not JSON' => [
                static fn(): PromiseInterface => Http::response('<html>Down for maintenance</html>'),
                AccountCharactersFailure::UnexpectedResponse,
                'getAccountCharactersInvalidBody',
            ],
            'body without WoW accounts' => [
                static fn(): PromiseInterface => Http::response(['id' => 1]),
                AccountCharactersFailure::UnexpectedResponse,
                'getAccountCharactersInvalidBody',
            ],
        ];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[Test]
    #[DataProvider('getAccountCharacters_givenAnIncompleteCharacter_DataProvider')]
    public function getAccountCharacters_givenAnIncompleteCharacter_skipsOnlyThatCharacter(array $attributes, bool $isIdentified = true): void
    {
        // Arrange
        Http::fake([
            self::US_URL => Http::response($this->accountProfile([
                $this->character(['id' => 101, ...$attributes]),
                $this->character(['id' => 102]),
            ])),
        ]);

        // Act
        $result = $this->createService()->getAccountCharacters(self::ACCESS_TOKEN, [GameServerRegion::AMERICAS]);

        // Assert
        $this->assertFalse($result->hasFailures());
        $this->assertSame([102], $result->characters->pluck('blizzardCharacterId')->all());
        $this->assertCount(1, $result->skippedCharacters);
        $this->assertSame(GameServerRegion::AMERICAS, $result->skippedCharacters[0]->region);
        $this->assertSame($isIdentified, $result->skippedCharacters[0]->isIdentified());
        $this->assertSame(
            ['region' => GameServerRegion::AMERICAS, 'count' => 1],
            $this->loggedEvents->context('getAccountCharactersIncompleteCharactersSkipped'),
        );
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function getAccountCharacters_givenAnIncompleteCharacter_DataProvider(): array
    {
        return [
            'no class'                  => [['playable_class' => null]],
            'no race'                   => [['playable_race' => null]],
            'no faction'                => [['faction' => null]],
            'neutral faction'           => [['faction' => ['type' => 'NEUTRAL']]],
            'no realm'                  => [['realm' => null], false],
            'no id'                     => [['id' => null], false],
            'an id that is text'        => [['id' => '101'], false],
            'realm name in all locales' => [['realm' => ['slug' => 'area-52', 'name' => ['en_US' => 'Area 52']]]],
            'no name'                   => [['name' => null]],
            'no level'                  => [['level' => null]],
        ];
    }

    /**
     * @param array<string, mixed> $wowAccount
     */
    #[Test]
    #[DataProvider('getAccountCharacters_givenAnAccountWithoutAListOfCharacters_DataProvider')]
    public function getAccountCharacters_givenAnAccountWithoutAListOfCharacters_reportsItAsSkipped(array $wowAccount): void
    {
        // Arrange
        Http::fake([self::US_URL => Http::response(['wow_accounts' => [
            $wowAccount,
            ['id' => 2, 'characters' => []],
            ['id' => 3, 'characters' => [$this->character(['id' => 101])]],
        ]])]);

        // Act
        $result = $this->createService()->getAccountCharacters(self::ACCESS_TOKEN, [GameServerRegion::AMERICAS]);

        // Assert
        $this->assertSame([101], $result->characters->pluck('blizzardCharacterId')->all());
        $this->assertEquals([new SkippedCharacter(GameServerRegion::AMERICAS)], $result->skippedCharacters->all());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function getAccountCharacters_givenAnAccountWithoutAListOfCharacters_DataProvider(): array
    {
        return [
            'left out' => [['id' => 1]],
            'null'     => [['id' => 1, 'characters' => null]],
            'text'     => [['id' => 1, 'characters' => 'none']],
        ];
    }

    #[Test]
    public function getAccountCharacters_givenAnUnknownClass_skipsTheCharactersAndLogsTheClassOnce(): void
    {
        // Arrange
        Http::fake([
            self::US_URL => Http::response($this->accountProfile([
                $this->character(['id' => 101, 'playable_class' => ['id' => self::UNKNOWN_BLIZZARD_ID]]),
                $this->character(['id' => 102, 'playable_class' => ['id' => self::UNKNOWN_BLIZZARD_ID]]),
                $this->character(['id' => 103]),
            ])),
        ]);

        // Act
        $result = $this->createService()->getAccountCharacters(self::ACCESS_TOKEN, [GameServerRegion::AMERICAS]);

        // Assert
        $this->assertEquals([
            new SkippedCharacter(GameServerRegion::AMERICAS, 'area-52', 101),
            new SkippedCharacter(GameServerRegion::AMERICAS, 'area-52', 102),
        ], $result->skippedCharacters->all());
        $this->assertFalse($result->hasFailures());
        $this->assertSame([103], $result->characters->pluck('blizzardCharacterId')->all());
        $this->assertSame(1, $this->loggedEvents->count('getAccountCharactersUnknownClass'));
        $this->assertSame(
            ['region' => GameServerRegion::AMERICAS, 'classId' => self::UNKNOWN_BLIZZARD_ID],
            $this->loggedEvents->context('getAccountCharactersUnknownClass'),
        );
    }

    #[Test]
    public function getAccountCharacters_givenAnUnknownRace_skipsTheCharactersAndLogsTheRaceOnce(): void
    {
        // Arrange
        Http::fake([
            self::US_URL => Http::response($this->accountProfile([
                $this->character(['id' => 101, 'playable_race' => ['id' => self::UNKNOWN_BLIZZARD_ID]]),
                $this->character(['id' => 102, 'playable_race' => ['id' => self::UNKNOWN_BLIZZARD_ID]]),
                $this->character(['id' => 103]),
            ])),
        ]);

        // Act
        $result = $this->createService()->getAccountCharacters(self::ACCESS_TOKEN, [GameServerRegion::AMERICAS]);

        // Assert
        $this->assertFalse($result->hasFailures());
        $this->assertSame([103], $result->characters->pluck('blizzardCharacterId')->all());
        $this->assertSame(1, $this->loggedEvents->count('getAccountCharactersUnknownRace'));
        $this->assertSame(
            ['region' => GameServerRegion::AMERICAS, 'raceId' => self::UNKNOWN_BLIZZARD_ID],
            $this->loggedEvents->context('getAccountCharactersUnknownRace'),
        );
    }

    /**
     * Blizzard has a race id per faction for the races both factions can play.
     */
    #[Test]
    #[DataProvider('getAccountCharacters_givenARaceOfBothFactions_DataProvider')]
    public function getAccountCharacters_givenARaceOfBothFactions_returnsTheRaceOfTheCharactersFaction(
        int    $blizzardRaceId,
        string $factionType,
        string $expectedRaceKey,
    ): void {
        // Arrange
        Http::fake([
            self::US_URL => Http::response($this->accountProfile([
                $this->character(['playable_race' => ['id' => $blizzardRaceId], 'faction' => ['type' => $factionType]]),
            ])),
        ]);

        // Act
        $result = $this->createService()->getAccountCharacters(self::ACCESS_TOKEN, [GameServerRegion::AMERICAS]);

        // Assert
        $this->assertSame([$this->raceId($expectedRaceKey)], $result->characters->pluck('characterRaceId')->all());
    }

    /**
     * @return array<string, array{int, string, string}>
     */
    public static function getAccountCharacters_givenARaceOfBothFactions_DataProvider(): array
    {
        return [
            'alliance pandaren' => [25, 'ALLIANCE', CharacterRace::CHARACTER_RACE_PANDAREN_ALLIANCE],
            'horde pandaren'    => [26, 'HORDE', CharacterRace::CHARACTER_RACE_PANDAREN_HORDE],
            'alliance dracthyr' => [52, 'ALLIANCE', CharacterRace::CHARACTER_RACE_DRACTHYR_ALLIANCE],
            'horde dracthyr'    => [70, 'HORDE', CharacterRace::CHARACTER_RACE_DRACTHYR_HORDE],
            'alliance earthen'  => [85, 'ALLIANCE', CharacterRace::CHARACTER_RACE_EARTHEN_ALLIANCE],
            'horde earthen'     => [84, 'HORDE', CharacterRace::CHARACTER_RACE_EARTHEN_HORDE],
            'alliance haranir'  => [86, 'ALLIANCE', CharacterRace::CHARACTER_RACE_HARANIR_ALLIANCE],
            'horde haranir'     => [91, 'HORDE', CharacterRace::CHARACTER_RACE_HARANIR_HORDE],
        ];
    }

    private function createService(): BattleNetProfileServiceInterface
    {
        $log                = $this->createStub(BattleNetProfileServiceLoggingInterface::class);
        $this->loggedEvents = LoggingFixtures::recordEvents($log);

        app()->instance(BattleNetProfileServiceLoggingInterface::class, $log);

        return app(BattleNetProfileServiceInterface::class);
    }

    private function raceId(string $key): int
    {
        return CharacterRace::query()->where('key', $key)->firstOrFail()->id;
    }

    /**
     * @param list<array<string, mixed>> $characters
     *
     * @return array<string, mixed>
     */
    private function accountProfile(array $characters): array
    {
        return ['id' => 1, 'wow_accounts' => [['id' => 1, 'characters' => $characters]]];
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    private function character(array $attributes = []): array
    {
        return [
            'id'             => 100,
            'name'           => 'Testmage',
            'realm'          => ['id' => 3676, 'name' => 'Area 52', 'slug' => 'area-52'],
            'playable_class' => ['id' => self::BLIZZARD_CLASS_ID_MAGE, 'name' => 'Mage'],
            'playable_race'  => ['id' => self::BLIZZARD_RACE_ID_HUMAN, 'name' => 'Human'],
            'gender'         => ['type' => 'MALE', 'name' => 'Male'],
            'faction'        => ['type' => 'ALLIANCE', 'name' => 'Alliance'],
            'level'          => 90,
            ...$attributes,
        ];
    }
}
