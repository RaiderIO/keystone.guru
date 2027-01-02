<?php

namespace Tests\Unit\App\Service\Wowhead;

use App\Models\GameVersion\GameVersion;
use App\Service\Wowhead\WowheadTranslationService;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCases\PublicTestCase;

#[Group('Wowhead')]
final class WowheadTranslationServiceTest extends PublicTestCase
{
    #[Test]
    public function getNpcNames_givenRetail_returnsNamesPerLocaleAndAllowsMoreTimeThanTheDefault(): void
    {
        // Arrange
        $sentOptions = [];
        Http::fake(function (Request $request, array $options) use (&$sentOptions): PromiseInterface {
            $sentOptions[$request->url()] = [$options['connect_timeout'], $options['timeout']];

            return Http::response('[{"id":448,"name_enus":"Hogger","name_dede":"Hogger (DE)"}]');
        });

        // Act
        $names = app(WowheadTranslationService::class)->getNpcNames($this->retail());

        // Assert
        $this->assertSame(['en_US' => [448 => 'Hogger'], 'de_DE' => [448 => 'Hogger (DE)']], $names->toArray());
        $this->assertSame(['https://nether.wowhead.com/data/npc-names?dataEnv=1' => [3, 120]], $sentOptions);
    }

    #[Test]
    public function getSpellNames_givenRetail_allowsMoreTimeThanTheDefault(): void
    {
        // Arrange
        $sentTimeouts = [];
        Http::fake(function (Request $request, array $options) use (&$sentTimeouts): PromiseInterface {
            $sentTimeouts[] = $options['timeout'];

            return Http::response('[{"id":133,"name":"Fireball"}]');
        });

        // Act
        $names = app(WowheadTranslationService::class)->getSpellNames($this->retail());

        // Assert
        $this->assertSame([133 => 'Fireball'], $names->get('en_US')?->toArray());
        $this->assertSame([120], array_values(array_unique($sentTimeouts)));
    }

    #[Test]
    public function getZoneNames_givenRetail_requestsTheZonePagesWithTheUserAgentWowheadAccepts(): void
    {
        // Arrange
        Http::fake(['*' => Http::response('<script type="application/json" id="data.page.listPage.listviews">[{"data":[{"id":12,"name":"Elwynn Forest"}]}]</script>')]);

        // Act
        $names = app(WowheadTranslationService::class)->getZoneNames($this->retail());

        // Assert
        $this->assertSame([12 => 'Elwynn Forest'], $names->get('en_US'));
        Http::assertSent(static fn(Request $request): bool => $request->url() === 'https://www.wowhead.com/zones'
            && $request->header('User-Agent') === ['Mozilla/5.0']);
    }

    /**
     * @param Closure(WowheadTranslationService, GameVersion): Collection<array-key, mixed> $call
     */
    #[Test]
    #[DataProvider('callProvider')]
    public function get_givenTimedOutRequest_throwsRuntimeException(Closure $call, string $expectedUrl): void
    {
        // Arrange
        config(['language.all' => [['long' => 'en_US']]]);
        Http::fake(['*' => Http::failedConnection('cURL error 28: Operation timed out')]);

        // Assert
        $this->expectExceptionObject(new RuntimeException(sprintf('Unable to fetch %s', $expectedUrl)));

        // Act
        $call(app(WowheadTranslationService::class), $this->retail());
    }

    /**
     * @return array<string, array{Closure, string}>
     */
    public static function callProvider(): array
    {
        return [
            'npc names'       => [static fn(WowheadTranslationService $service, GameVersion $gameVersion): Collection => $service->getNpcNames($gameVersion), 'https://nether.wowhead.com/data/npc-names?dataEnv=1'],
            'spell names'     => [static fn(WowheadTranslationService $service, GameVersion $gameVersion): Collection => $service->getSpellNames($gameVersion), 'https://nether.wowhead.com/data/spell-names?dataEnv=1&locale=0'],
            'dungeon names'   => [static fn(WowheadTranslationService $service): Collection => $service->getDungeonNames(), 'https://wowhead.com/zones/instances'],
            'floor names'     => [static fn(WowheadTranslationService $service): Collection => $service->getFloorNames(), 'https://nether.wowhead.com/data/zones'],
            'zone names'      => [static fn(WowheadTranslationService $service, GameVersion $gameVersion): Collection => $service->getZoneNames($gameVersion), 'https://www.wowhead.com/zones'],
            'continent names' => [static fn(WowheadTranslationService $service): Collection => $service->getContinentNames(), 'https://nether.wowhead.com/data/zones'],
        ];
    }

    private function retail(): GameVersion
    {
        return new GameVersion()->forceFill([
            'id'  => GameVersion::ALL[GameVersion::GAME_VERSION_RETAIL],
            'key' => GameVersion::GAME_VERSION_RETAIL,
        ]);
    }
}
