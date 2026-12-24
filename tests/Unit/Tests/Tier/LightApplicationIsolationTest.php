<?php

namespace Tests\Unit\Tests\Tier;

use App\Service\GameVersion\GameVersionServiceInterface;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionProperty;
use stdClass;
use Tests\TestCase;
use Tests\Tier\LightApplication;
use Tests\Tier\Tier;

/**
 * Every data set first checks that nothing of another one is there and then leaves everything behind it can, so
 * whichever order they run in, each but the first proves the isolation.
 */
#[Group('TestTier')]
#[Group(Tier::LIGHT)]
final class LightApplicationIsolationTest extends TestCase
{
    /** @var array<int, Dispatcher> The event dispatcher each earlier data set resolved */
    private static array $dispatchers = [];

    #[Test]
    #[DataProvider('runProvider')]
    public function forTest_givenATestThatLeftStateBehind_startsTheNextOneClean(int $run): void
    {
        // Assert
        $this->assertInstanceOf(LightApplication::class, $this->app);
        $this->assertSame($this->app, app());
        $this->assertFalse($this->app->bound('tier.binding'));
        $this->assertFalse($this->app->bound('tier.instance'));
        $this->assertNotInstanceOf(Stub::class, $this->app->make(GameVersionServiceInterface::class));
        $this->assertNull(config('tier.key'));
        $this->assertSame('testing', config('app.env'));
        $this->assertSame('en_US', app()->getLocale());
        $this->assertNull(Cache::get('tier.key'));
        $this->assertFalse(Event::hasListeners('tier.event'));
        $this->assertNotContains($this->app->make('events'), self::$dispatchers);

        // Arrange, for the data sets that follow
        $this->app->bind('tier.binding', static fn(): int => $run);
        $this->app->instance('tier.instance', new stdClass());
        $this->app->instance(GameVersionServiceInterface::class, $this->createStub(GameVersionServiceInterface::class));
        config(['tier.key' => $run, 'app.env' => 'production']);
        app()->setLocale('de_DE');
        Cache::put('tier.key', $run);
        Event::listen('tier.event', static fn(): int => $run);
        self::$dispatchers[] = $this->app->make('events');
    }

    /**
     * @return array<string, array{int}>
     */
    public static function runProvider(): array
    {
        return ['first' => [1], 'second' => [2], 'third' => [3]];
    }

    #[Test]
    public function forTest_givenTheProvidersOfThePrototype_pointsThemAtTheTestsApplication(): void
    {
        // Arrange
        $providers   = $this->app->getProviders(ServiceProvider::class);
        $providerApp = new ReflectionProperty(ServiceProvider::class, 'app');

        // Act
        $apps = array_map(static fn(ServiceProvider $provider): mixed => $providerApp->getValue($provider), array_values($providers));

        // Assert
        $this->assertNotEmpty($apps);
        $this->assertSame([], array_filter($apps, fn(mixed $app): bool => $app !== $this->app));
    }
}
