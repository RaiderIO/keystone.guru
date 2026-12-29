<?php

namespace Tests\Feature\View\Common\DungeonRoute;

use App\Jobs\RefreshEnemyForces;
use App\Models\Affix;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAffixGroup;
use App\Models\DungeonRoute\DungeonRouteChange;
use App\Models\Enemies\EnemySeasonalType;
use App\Models\Enemy;
use App\Models\KillZone\KillZone;
use App\Models\Mapping\MappingVersion;
use App\Service\Cache\Redis\RedisServiceInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\Fixtures\Traits\RendersCachedRouteCards;
use Tests\TestCases\AjaxPublicTestCase;
use Tests\Tier\Tier;

/**
 * A route's card is cached, so every test renders it, edits the route, and renders it again.
 */
#[Group('View')]
#[Group('DungeonRoute')]
#[Group('CardCache')]
#[Group(Tier::FULL)]
final class CardCacheAfterEditTest extends AjaxPublicTestCase
{
    use ProvidesDungeon;
    use RendersCachedRouteCards;

    private DungeonRoute $dungeonRoute;

    /** @var EloquentCollection<int, Enemy> three enemies that each grant enemy forces */
    private EloquentCollection $enemies;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        [$dungeon, $mappingVersion, $this->enemies] = $this->findDungeon(
            facadeEnabled: false,
            challengeMode: true,
            minEnemies: 3,
            resolve: static function (Dungeon $dungeon, MappingVersion $mappingVersion): ?EloquentCollection {
                $enemies = $mappingVersion->enemies()
                    ->whereNull(['seasonal_type', 'dungeon_difficulty', 'mdt_npc_id', 'teeming'])
                    ->whereHas('npc.npcEnemyForces', static fn(Builder $builder) => $builder
                        ->where('mapping_version_id', $mappingVersion->id)
                        ->where('enemy_forces', '>', 0))
                    ->limit(3)
                    ->get();

                return $enemies->count() === 3 ? $enemies : null;
            },
        );

        $this->dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'expires_at'         => null,
        ]);
        $this->enableCardCache();
    }

    #[\Override]
    protected function tearDown(): void
    {
        DungeonRoute::dropCaches($this->dungeonRoute->id);
        DungeonRouteAffixGroup::query()->where('dungeon_route_id', $this->dungeonRoute->id)->delete();
        DungeonRouteChange::query()->where('dungeon_route_id', $this->dungeonRoute->id)->delete();
        $this->dungeonRoute->delete();

        parent::tearDown();
    }

    #[Test]
    public function render_givenNoEdit_returnsTheCachedCard(): void
    {
        // Arrange
        $this->createPull(1);
        $before = $this->readCard();
        // Past the model, so nothing tells the cache
        DungeonRoute::query()->whereKey($this->dungeonRoute->id)->update(['enemy_forces' => 9999]);

        // Act
        $after = $this->readCard();

        // Assert
        $this->assertSame($before, $after);
    }

    #[Test]
    public function store_givenACachedCard_showsTheNewPullBeforeTheEnemyForcesAreCounted(): void
    {
        // Arrange
        Queue::fake();
        $this->createPull(1);
        $before = $this->readCard();

        // Act
        $response = $this->postJson(sprintf('/ajax/%s/killzone', $this->dungeonRoute->public_key), [
            'color'   => '#00ff00',
            'index'   => 2,
            'enemies' => [$this->enemy(1)->id],
        ]);

        // Assert
        $response->assertSuccessful();
        Queue::assertPushed(RefreshEnemyForces::class);
        $this->assertSame(['pulls' => 1, 'enemy_forces' => 0], $before);
        $this->assertSame(['pulls' => 2, 'enemy_forces' => 0], $this->readCard());
    }

    #[Test]
    public function refreshEnemyForces_givenACachedCard_showsTheNewEnemyForces(): void
    {
        // Arrange
        $this->createPull(1);
        $before = $this->readCard();

        // Act
        new RefreshEnemyForces($this->dungeonRoute->id)->handle();

        // Assert
        $enemyForces = (int)self::freshModel($this->dungeonRoute)->enemy_forces;
        $this->assertGreaterThan(0, $enemyForces);
        $this->assertSame(['pulls' => 1, 'enemy_forces' => 0], $before);
        $this->assertSame(['pulls' => 1, 'enemy_forces' => $enemyForces], $this->readCard());
    }

    #[Test]
    public function storeAll_givenACachedCard_showsTheNewPullsAndEnemyForces(): void
    {
        // Arrange
        $killZone = $this->createPull(1);
        $before   = $this->readCard();

        // Act
        $response = $this->putJson(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
            'killzones' => [
                ['id' => $killZone->id, 'color' => '#ff0000', 'index' => 1, 'enemies' => [$this->enemy(0)->id]],
                ['color' => '#00ff00', 'index' => 2, 'enemies' => [$this->enemy(1)->id]],
            ],
        ]);

        // Assert
        $response->assertOk();
        $this->assertGreaterThan(0, $response->json('enemy_forces'));
        $this->assertSame(['pulls' => 1, 'enemy_forces' => 0], $before);
        $this->assertSame(['pulls' => 2, 'enemy_forces' => $response->json('enemy_forces')], $this->readCard());
    }

    #[Test]
    public function delete_givenACachedCard_showsTheRemainingPulls(): void
    {
        // Arrange
        $this->createPull(1);
        $killZone = $this->createPull(2);
        $before   = $this->readCard();

        // Act
        $response = $this->deleteJson(sprintf('/ajax/%s/killzone/%d', $this->dungeonRoute->public_key, $killZone->id));

        // Assert
        $response->assertOk();
        $this->assertGreaterThan(0, $response->json('enemy_forces'));
        $this->assertSame(['pulls' => 2, 'enemy_forces' => 0], $before);
        $this->assertSame(['pulls' => 1, 'enemy_forces' => $response->json('enemy_forces')], $this->readCard());
    }

    #[Test]
    public function deleteAll_givenACachedCard_showsNoPulls(): void
    {
        // Arrange
        $this->createPull(1);
        new RefreshEnemyForces($this->dungeonRoute->id)->handle();
        $before = $this->readCard();

        // Act
        $response = $this->deleteJson(sprintf('/ajax/%s/killzone', $this->dungeonRoute->public_key), ['confirm' => 'yes']);

        // Assert
        $response->assertOk();
        $this->assertSame(1, $before['pulls']);
        $this->assertGreaterThan(0, $before['enemy_forces']);
        $this->assertSame(['pulls' => 0, 'enemy_forces' => 0], $this->readCard());
    }

    #[Test]
    public function migrateToSeasonalType_givenACachedCard_showsTheNewSeasonalAffix(): void
    {
        // Arrange - without pulls the enemy forces stay 0, so only the affixes change
        // A card of a route in a The War Within season leaves out the other seasonal affixes
        DungeonRoute::query()->whereKey($this->dungeonRoute->id)->update(['season_id' => null]);
        $tormented = Affix::query()->where('key', Affix::AFFIX_TORMENTED)->firstOrFail();
        $before    = $this->renderCachedCard($this->dungeonRoute, 'common.dungeonroute.cardhorizontal');

        // Act
        $response = $this->postJson(sprintf('/ajax/%s/migrate/%s', $this->dungeonRoute->public_key, EnemySeasonalType::Tormented->value));

        // Assert
        $response->assertNoContent();
        $this->assertStringNotContainsString(url($tormented->image_url), $before);
        $this->assertStringContainsString(
            url($tormented->image_url),
            $this->renderCachedCard($this->dungeonRoute, 'common.dungeonroute.cardhorizontal'),
        );
    }

    #[Test]
    public function dropCaches_givenAnOpenTransaction_dropsTheCardOnceItCommits(): void
    {
        // Arrange
        $this->createPull(1);
        $before = $this->readCard();

        // Act
        $duringTransaction = DB::transaction(function (): array {
            DungeonRoute::query()->whereKey($this->dungeonRoute->id)->update(['enemy_forces' => 7]);
            DungeonRoute::dropCaches($this->dungeonRoute->id);

            return $this->readCard();
        });

        // Assert
        $this->assertSame($before, $duringTransaction);
        $this->assertSame(['pulls' => 1, 'enemy_forces' => 7], $this->readCard());
    }

    #[Test]
    public function rememberInHash_givenASecondVariantOfTheCard_keepsTheTimeLeftOfTheFirst(): void
    {
        // Arrange
        config(['keystoneguru.view.common.dungeonroute.card.cache.ttl' => '1 minute']);
        $this->renderCachedCard($this->dungeonRoute);
        config(['keystoneguru.view.common.dungeonroute.card.cache.ttl' => '1 hour']);

        // Act
        $this->renderCachedCard($this->dungeonRoute, 'common.dungeonroute.cardposter');

        // Assert
        $key = sprintf('%s%s', config('database.redis.options.prefix'), DungeonRoute::getCardCacheKey($this->dungeonRoute->id));
        $this->assertSame(2, $this->redis('HLEN', $key));
        $ttl = $this->redis('TTL', $key);
        $this->assertGreaterThan(0, $ttl);
        $this->assertLessThanOrEqual(60, $ttl);
    }

    private function redis(string $command, string $key): mixed
    {
        return app(RedisServiceInterface::class)->rawCommand(Redis::connection('default'), $command, $key);
    }

    private function createPull(int $index): KillZone
    {
        return KillZone::factory()->withEnemies($this->enemy($index - 1))->create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'floor_id'         => null,
            'lat'              => null,
            'lng'              => null,
            'index'            => $index,
        ]);
    }

    private function enemy(int $index): Enemy
    {
        return $this->enemies->get($index) ?? throw new RuntimeException(sprintf('No enemy %d', $index));
    }

    /**
     * @return array{pulls: int, enemy_forces: int} as the card shows them
     */
    private function readCard(): array
    {
        $html = $this->renderCachedCard($this->dungeonRoute, 'common.dungeonroute.cardrow');
        preg_match('/title="(\d+) pulls?"/', $html, $pulls);

        $html = $this->renderCachedCard($this->dungeonRoute, 'common.dungeonroute.cardhorizontal');
        if (preg_match('/(\d+)\/\d+ \(\d+(?:\.\d+)?%\)/', $html, $enemyForces) !== 1) {
            self::fail('The card shows no enemy forces');
        }

        return ['pulls' => (int)($pulls[1] ?? 0), 'enemy_forces' => (int)$enemyForces[1]];
    }
}
