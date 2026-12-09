<?php

namespace Tests\Feature\Jobs;

use App\Jobs\Logging\RegenerateCombatLogRouteLoggingInterface;
use App\Jobs\RegenerateCombatLogRoute;
use App\Models\CombatLog\ChallengeModeRun;
use App\Models\CombatLog\ChallengeModeRunData;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use ArrayObject;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\RequestInterface;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;

#[Group('Jobs')]
#[Group('CombatLog')]
final class RegenerateCombatLogRouteTest extends PublicTestCase
{
    use ProvidesDungeon;

    /**
     * Without this guard Guzzle sends `Basic Og==` - an empty username and password - and the API answers
     * the very same opaque 401 as a wrong password would, which is what made #4186 undiagnosable.
     */
    #[Test]
    public function handle_givenUnconfiguredCredentials_logsCredentialsNotConfiguredWithoutSendingARequest(): void
    {
        // Arrange
        config()->set('keystoneguru.combat_log_route_regeneration.user', null);
        config()->set('keystoneguru.combat_log_route_regeneration.password', null);

        [$dungeon]    = $this->findDungeon(challengeMode: true);
        $dungeonRoute = $this->createDungeonRouteWithChallengeModeRun($dungeon);

        $endResults = [];
        $log        = $this->createMockPublic(RegenerateCombatLogRouteLoggingInterface::class);
        $log->expects($this->once())->method('handleCredentialsNotConfigured');
        $log->expects($this->never())->method('handleRequestError');
        $log->expects($this->never())->method('handleSuccess');
        $log->method('handleEnd')->willReturnCallback(static function (bool $result) use (&$endResults): void {
            $endResults[] = $result;
        });
        app()->instance(RegenerateCombatLogRouteLoggingInterface::class, $log);

        try {
            // Act
            new RegenerateCombatLogRoute($dungeonRoute->id)->handle();

            // Assert - alongside the expectations set on the mock above
            $this->assertSame([false], $endResults);
        } finally {
            $challengeModeRunIds = ChallengeModeRun::query()->where('dungeon_route_id', $dungeonRoute->id)->pluck('id');
            ChallengeModeRunData::query()->whereIn('challenge_mode_run_id', $challengeModeRunIds)->delete();
            ChallengeModeRun::query()->whereIn('id', $challengeModeRunIds)->delete();
            DungeonRoute::query()->where('id', $dungeonRoute->id)->delete();
        }
    }

    #[Test]
    public function handle_givenOnlyAUserConfigured_logsCredentialsNotConfiguredWithoutSendingARequest(): void
    {
        // Arrange
        config()->set('keystoneguru.combat_log_route_regeneration.user', 'regenerator');
        config()->set('keystoneguru.combat_log_route_regeneration.password', '');

        [$dungeon]    = $this->findDungeon(challengeMode: true);
        $dungeonRoute = $this->createDungeonRouteWithChallengeModeRun($dungeon);

        $log = $this->createMockPublic(RegenerateCombatLogRouteLoggingInterface::class);
        $log->expects($this->once())->method('handleCredentialsNotConfigured');
        $log->expects($this->never())->method('handleSuccess');
        app()->instance(RegenerateCombatLogRouteLoggingInterface::class, $log);

        try {
            // Act
            new RegenerateCombatLogRoute($dungeonRoute->id)->handle();

            // Assert - the expectations set on the mock above
        } finally {
            $challengeModeRunIds = ChallengeModeRun::query()->where('dungeon_route_id', $dungeonRoute->id)->pluck('id');
            ChallengeModeRunData::query()->whereIn('challenge_mode_run_id', $challengeModeRunIds)->delete();
            ChallengeModeRun::query()->whereIn('id', $challengeModeRunIds)->delete();
            DungeonRoute::query()->where('id', $dungeonRoute->id)->delete();
        }
    }

    #[Test]
    public function handle_givenRouteWithoutChallengeModeRun_logsChallengeModeRunNotSet(): void
    {
        // Arrange
        config()->set('keystoneguru.combat_log_route_regeneration.user', null);
        config()->set('keystoneguru.combat_log_route_regeneration.password', null);

        [$dungeon]    = $this->findDungeon(challengeMode: true);
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => self::currentMappingVersion($dungeon)->id,
        ]);

        $endResults = [];
        $log        = $this->createMockPublic(RegenerateCombatLogRouteLoggingInterface::class);
        $log->expects($this->once())->method('handleChallengeModeRunNotSet');
        $log->expects($this->never())->method('handleCredentialsNotConfigured');
        $log->method('handleEnd')->willReturnCallback(static function (bool $result) use (&$endResults): void {
            $endResults[] = $result;
        });
        app()->instance(RegenerateCombatLogRouteLoggingInterface::class, $log);

        try {
            // Act
            new RegenerateCombatLogRoute($dungeonRoute->id)->handle();

            // Assert - alongside the expectations set on the mock above
            $this->assertSame([false], $endResults);
        } finally {
            DungeonRoute::query()->where('id', $dungeonRoute->id)->delete();
        }
    }

    #[Test]
    public function handle_givenUnknownDungeonRoute_logsDungeonRouteNotFound(): void
    {
        // Arrange
        $endResults = [];
        $log        = $this->createMockPublic(RegenerateCombatLogRouteLoggingInterface::class);
        $log->expects($this->once())->method('handleDungeonRouteNotFound');
        $log->expects($this->never())->method('handleCredentialsNotConfigured');
        $log->method('handleEnd')->willReturnCallback(static function (bool $result) use (&$endResults): void {
            $endResults[] = $result;
        });
        app()->instance(RegenerateCombatLogRouteLoggingInterface::class, $log);

        // Act
        new RegenerateCombatLogRoute(PHP_INT_MAX)->handle();

        // Assert - alongside the expectations set on the mock above
        $this->assertSame([false], $endResults);
    }

    #[Test]
    public function handle_givenConfiguredCredentials_returnsRoutePostedWithItsOwnPublicKey(): void
    {
        // Arrange
        config()->set('keystoneguru.combat_log_route_regeneration.user', 'regenerator');
        config()->set('keystoneguru.combat_log_route_regeneration.password', 'secret');

        [$dungeon]    = $this->findDungeon(challengeMode: true);
        $dungeonRoute = $this->createDungeonRouteWithChallengeModeRun($dungeon, '{"settings":{"publicKey":"someOtherRoute"},"challengeMode":{"level":10}}');
        $history      = $this->bindGuzzleClient([new Response(200, [], '{}')]);

        $endResults = [];
        $log        = $this->createMockPublic(RegenerateCombatLogRouteLoggingInterface::class);
        $log->expects($this->once())->method('handleSuccess');
        $log->expects($this->never())->method('handleRequestError');
        $log->method('handleEnd')->willReturnCallback(static function (bool $result) use (&$endResults): void {
            $endResults[] = $result;
        });
        app()->instance(RegenerateCombatLogRouteLoggingInterface::class, $log);

        try {
            // Act
            new RegenerateCombatLogRoute($dungeonRoute->id)->handle();

            // Assert
            $this->assertCount(1, $history);
            $request = $history[0]['request'];
            $this->assertInstanceOf(RequestInterface::class, $request);
            $this->assertSame('POST', $request->getMethod());
            $this->assertSame(route('api.v1.combatlog.route.store'), (string)$request->getUri());
            $this->assertSame(sprintf('Basic %s', base64_encode('regenerator:secret')), $request->getHeaderLine('Authorization'));
            $this->assertSame(
                ['settings' => ['publicKey' => $dungeonRoute->public_key], 'challengeMode' => ['level' => 10]],
                json_decode((string)$request->getBody(), true),
            );
            $this->assertSame([true], $endResults);
        } finally {
            $this->deleteDungeonRouteWithChallengeModeRun($dungeonRoute);
        }
    }

    #[Test]
    public function handle_givenApiAnswersServerError_returnsRequestErrorLoggedWithoutThrowing(): void
    {
        // Arrange
        config()->set('keystoneguru.combat_log_route_regeneration.user', 'regenerator');
        config()->set('keystoneguru.combat_log_route_regeneration.password', 'secret');

        [$dungeon]    = $this->findDungeon(challengeMode: true);
        $dungeonRoute = $this->createDungeonRouteWithChallengeModeRun($dungeon);
        $history      = $this->bindGuzzleClient([new Response(500, [], 'Internal Server Error')]);

        $endResults = [];
        $log        = $this->createMockPublic(RegenerateCombatLogRouteLoggingInterface::class);
        $log->expects($this->once())->method('handleRequestError')->with($this->stringContains('500'));
        $log->expects($this->never())->method('handleSuccess');
        $log->method('handleEnd')->willReturnCallback(static function (bool $result) use (&$endResults): void {
            $endResults[] = $result;
        });
        app()->instance(RegenerateCombatLogRouteLoggingInterface::class, $log);

        try {
            // Act
            new RegenerateCombatLogRoute($dungeonRoute->id)->handle();

            // Assert - alongside the expectations set on the mock above
            $this->assertCount(1, $history);
            $this->assertSame([false], $endResults);
        } finally {
            $this->deleteDungeonRouteWithChallengeModeRun($dungeonRoute);
        }
    }

    /**
     * @param  array<int, Response>    $responses
     * @return ArrayObject<int, mixed>
     */
    private function bindGuzzleClient(array $responses): ArrayObject
    {
        $history = new ArrayObject();
        // PHPStan widens a by-reference argument to array|ArrayAccess, so history() gets an alias of the same object
        $container    = $history;
        $handlerStack = HandlerStack::create(new MockHandler($responses));
        $handlerStack->push(Middleware::history($container));

        app()->instance(Client::class, new Client(['handler' => $handlerStack]));

        return $history;
    }

    private function deleteDungeonRouteWithChallengeModeRun(DungeonRoute $dungeonRoute): void
    {
        $challengeModeRunIds = ChallengeModeRun::query()->where('dungeon_route_id', $dungeonRoute->id)->pluck('id');
        ChallengeModeRunData::query()->whereIn('challenge_mode_run_id', $challengeModeRunIds)->delete();
        ChallengeModeRun::query()->whereIn('id', $challengeModeRunIds)->delete();
        DungeonRoute::query()->where('id', $dungeonRoute->id)->delete();
    }

    private function createDungeonRouteWithChallengeModeRun(Dungeon $dungeon, string $postBody = '{"settings":{}}'): DungeonRoute
    {
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => self::currentMappingVersion($dungeon)->id,
        ]);

        $challengeModeRun = ChallengeModeRun::create([
            'dungeon_id'       => $dungeon->id,
            'dungeon_route_id' => $dungeonRoute->id,
            'level'            => 10,
            'success'          => 1,
            'total_time_ms'    => 1000,
            'duplicate'        => 0,
        ]);

        ChallengeModeRunData::create([
            'challenge_mode_run_id' => $challengeModeRun->id,
            'run_id'                => 'test - regenerate combat log route',
            'correlation_id'        => 'test-regenerate',
            'post_body'             => $postBody,
            'processed'             => 0,
        ]);

        return $dungeonRoute;
    }
}
