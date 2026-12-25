<?php

namespace Tests\Unit\Tests\Tier;

use App\Models\Npc\Npc;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Tier\NeedsFullApplicationException;
use Throwable;

#[Group('TestTier')]
final class LightRuntimeGuardTest extends TestCase
{
    /**
     * @param Closure(self): mixed $use
     */
    #[Test]
    #[DataProvider('refusedProvider')]
    public function lightTest_givenSomethingOnlyTheFullApplicationHas_isRefusedWithTheDeclarationToAdd(Closure $use, string $expectedSubject): void
    {
        // Act
        $thrown = $this->thrownBy(fn(): mixed => $use($this));
        $raised = NeedsFullApplicationException::takeRaised();

        // Assert
        $this->assertInstanceOf(NeedsFullApplicationException::class, $thrown);
        $this->assertStringContainsString($expectedSubject, $thrown->getMessage());
        $this->assertStringContainsString('#[Group(Tier::FULL)]', $thrown->getMessage());
        $this->assertStringContainsString('inject a double', $thrown->getMessage());
        $this->assertContains($thrown, $raised, 'A refusal has to be recorded, or code that catches it hides it');
    }

    /**
     * @return array<string, array{Closure(self): mixed, string}>
     */
    public static function refusedProvider(): array
    {
        return [
            'model read'          => [static fn() => Npc::query()->first(), 'the database (connection "phpunit", query: select * from `npcs`'],
            'model write'         => [static fn() => new Npc()->forceFill(['id' => 1])->save(), 'query: insert into `npcs`'],
            'DB facade'           => [static fn() => DB::connection('combatlog')->select('select 1'), 'the database (connection "combatlog", query: select 1'],
            'DB transaction'      => [static fn() => DB::transaction(static fn(): int => 1), 'the database'],
            'raw PDO'             => [static fn() => DB::connection()->getPdo(), 'the database'],
            'schema'              => [static fn() => Schema::hasTable('npcs'), 'the database'],
            'HTTP kernel'         => [static fn(self $test) => $test->get('/'), 'an HTTP request'],
            'artisan()'           => [static fn(self $test) => $test->artisan('about')->run(), 'an Artisan command (about)'],
            'Artisan facade'      => [static fn() => Artisan::call('about'), 'an Artisan command'],
            'Redis facade'        => [static fn() => Redis::get('key'), 'Redis'],
            'Redis cache store'   => [static fn() => cache()->store('redis')->get('key'), 'Redis'],
            'actingAs'            => [static fn(self $test) => $test->actingAs(new User()), 'the session'],
            'router'              => [static fn() => Route::has('home'), 'the router'],
            'view'                => [static fn() => view('common.general.alert'), 'a view'],
            'network'             => [static fn() => Http::get('http://127.0.0.1:9/ping'), 'the network (http://127.0.0.1:9/ping'],
            'network past a fake' => [
                static function (): void {
                    Http::fake(['example.com/*' => Http::response('ok')]);
                    Http::get('http://127.0.0.1:9/ping');
                },
                'the network (http://127.0.0.1:9/ping',
            ],
            'network from a pool' => [
                static function (): void {
                    $result = Http::pool(static fn(Pool $pool): array => [$pool->get('http://127.0.0.1:9/ping')])[0];
                    if ($result instanceof Throwable) {
                        throw $result;
                    }
                },
                'the network (http://127.0.0.1:9/ping',
            ],
        ];
    }

    #[Test]
    public function make_givenAPackageServiceNoLightProviderBinds_namesTheDeclarationToAdd(): void
    {
        // Act
        $thrown = $this->thrownBy(fn() => $this->app->make('github'));
        $raised = NeedsFullApplicationException::takeRaised();

        // Assert
        $this->assertInstanceOf(BindingResolutionException::class, $thrown);
        $this->assertStringContainsString('#[Group(Tier::FULL)]', $thrown->getMessage());
        $this->assertSame([$thrown], $raised);
    }

    #[Test]
    public function make_givenADoubleForARefusedService_returnsTheDouble(): void
    {
        // Arrange
        $double = new class () {
        };
        $this->app->instance('redis', $double);

        // Act
        $result = $this->app->make('redis');

        // Assert
        $this->assertSame($double, $result);
    }

    #[Test]
    public function get_givenAFakedResponse_returnsIt(): void
    {
        // Arrange
        Http::fake(['example.com/*' => Http::response('pong')]);

        // Act
        $result = Http::get('https://example.com/ping')->body();

        // Assert
        $this->assertSame('pong', $result);
    }

    #[Test]
    public function get_givenTheTestPreventsStrayRequests_keepsLaravelsException(): void
    {
        // Arrange
        Http::preventStrayRequests();

        // Assert
        $this->expectException(StrayRequestException::class);

        // Act
        Http::get('http://127.0.0.1:9/ping');
    }

    #[Test]
    public function toSql_givenAQueryThatIsNotSent_buildsIt(): void
    {
        // Act
        $result = Npc::query()->where('id', 1)->toSql();

        // Assert
        $this->assertSame('select * from `npcs` where `id` = ?', $result);
    }

    #[Test]
    public function make_givenAnOptionalServiceNothingBinds_refusesNothing(): void
    {
        // Arrange
        $class = new class () {
            public function __construct(public readonly ?ExceptionHandler $exceptionHandler = null)
            {
            }
        };

        // Act
        $isBound = $this->app->bound(ExceptionHandler::class);
        $result  = $this->app->make($class::class);

        // Assert
        $this->assertFalse($isBound);
        $this->assertNull($result->exceptionHandler);
        $this->assertSame([], NeedsFullApplicationException::takeRaised());
    }

    /**
     * @param Closure(): mixed $use
     */
    #[Test]
    #[DataProvider('swallowedProvider')]
    public function tearDown_givenCodeThatSwallowedTheRefusal_failsTheTest(Closure $use, string $expectedMessage): void
    {
        // Arrange
        rescue($use, report: false);

        // Act
        $thrown = $this->thrownBy(fn() => $this->tearDown());
        // PHPUnit tears this test down once more
        $this->setUp();

        // Assert
        $this->assertNotNull($thrown);
        $this->assertStringContainsString($expectedMessage, $thrown->getMessage());
        $this->assertStringContainsString('#[Group(Tier::FULL)]', $thrown->getMessage());
    }

    /**
     * @return array<string, array{Closure(): mixed, string}>
     */
    public static function swallowedProvider(): array
    {
        return [
            'query'             => [static fn() => Npc::query()->first(), 'the database'],
            'gate'              => [static fn() => Gate::allows('tier-ability'), 'Access\Gate'],
            'exception handler' => [static fn() => report(new LogicException('tier')), 'ExceptionHandler'],
            'package service'   => [static fn() => app('github'), '[github]'],
        ];
    }

    /**
     * @param Closure(): mixed $act
     */
    private function thrownBy(Closure $act): ?Throwable
    {
        try {
            $act();
        } catch (Throwable $e) {
            return $e;
        }

        return null;
    }
}
