<?php

namespace Tests\Feature\Environment;

use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Attributes\NeedsFullApplication;
use Tests\TestCase;
use Tests\Tier\Tier;

/**
 * Guards that phpunit.xml's <php> block actually reaches the application.
 *
 * Those entries only apply when the variable is not already set in the process environment: PHPUnit leaves an
 * existing one alone, and Laravel's Env reads $_SERVER - where a container's environment lands - before $_ENV,
 * where PHPUnit writes. Anything injecting these into the container therefore wins silently.
 *
 * When that happened the suite ran against the live dev schema on live redis, every page-rendering test 500'd
 * because no view composers registered, and every API test 401'd because ApiAuthentication stopped skipping
 * itself - while CI stayed green, having no such injection. Nothing else in the suite fails when this block
 * stops taking effect, so this test is the only thing that turns it from silent into loud.
 */
#[Group('Environment')]
#[Group(Tier::FULL)]
#[NeedsFullApplication('It checks the application that the full tests run on')]
final class TestEnvironmentTest extends TestCase
{
    #[Test]
    public function environment_givenTestRun_isTesting(): void
    {
        // Arrange

        // Act
        $environment = app()->environment();

        // Assert
        $this->assertSame('testing', $environment);
    }

    #[Test]
    public function runningUnitTests_givenTestRun_returnsTrue(): void
    {
        // Arrange - KeystoneGuruServiceProvider::boot() returns early without this, registering no view
        // composers, which makes every page-rendering test fail on an undefined view variable

        // Act
        $runningUnitTests = app()->runningUnitTests();

        // Assert
        $this->assertTrue($runningUnitTests);
    }

    #[Test]
    public function databaseConnection_givenTestRun_isTheDedicatedPhpunitConnection(): void
    {
        // Arrange - #4346 exists so tests cannot write-lock or pollute the shared dev schema

        // Act
        $connection = config('database.default');

        // Assert
        $this->assertSame('phpunit', $connection);
    }

    #[Test]
    public function sentryDsn_givenTestRun_isEmpty(): void
    {
        // Arrange - phpunit.xml empties both DSN variables with force="true", but PHPUnit writes only
        // putenv() and $_ENV while Laravel reads $_SERVER first, so a DSN in the process environment
        // silently wins and the suite reports its own deliberate report() calls to production (#4525)

        // Act
        $dsn = config('sentry.dsn');

        // Assert
        $this->assertEmpty($dsn, 'No test may reach the real error tracker - a DSN resolved here means events are being sent');
    }

    #[Test]
    public function discordLogWebhook_givenTestRun_isEmpty(): void
    {
        // Arrange - pinned empty the same way as the Sentry DSN above, and bypassed the same way by a webhook in
        // the process environment

        // Act
        $discordConfig = config('logging.channels.discord');

        // Assert
        $this->assertArrayNotHasKey('url', $discordConfig, 'No test may post to the real Discord log channel - a webhook resolved here means log lines are being sent');
    }

    #[Test]
    public function mailFromAddress_givenTestRun_isSet(): void
    {
        // Arrange - a notification sent through the sync queue renders the mail in the request itself

        // Act
        $fromAddress = config('mail.from.address');

        // Assert
        $this->assertSame('phpunit@keystone.guru', $fromAddress, 'A mail without a From address throws in the log transport');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function isolatedDriverProvider(): array
    {
        return [
            'cache'   => ['cache.default', 'array'],
            'session' => ['session.driver', 'array'],
            'queue'   => ['queue.default', 'sync'],
            // #4483 - a developer's local .env can carry a real Mailgun secret; the suite must never send real mail
            'mail' => ['mail.driver', 'log'],
        ];
    }

    #[Test]
    #[DataProvider('isolatedDriverProvider')]
    public function driver_givenTestRun_isIsolatedFromTheDevStack(string $configKey, string $expectedDriver): void
    {
        // Arrange - a redis driver, or a real third-party service, here is reachable from the dev stack

        // Act
        $driver = config($configKey);

        // Assert
        $this->assertSame($expectedDriver, $driver, sprintf('%s must not reach the dev stack during tests', $configKey));
    }

    #[Test]
    public function migrationStatus_givenTestRun_hasNoPendingMigrationsOnThePhpunitConnection(): void
    {
        // Arrange - the phpunit schema is persistent and pre-seeded (#4346), not recreated per run, so a
        // migration merged after it was last provisioned leaves it stale until Tests\Bootstrap migrates it
        // before the first test runs (#4419)

        // Act
        Artisan::call('migrate:status', ['--database' => 'phpunit']);
        $output = Artisan::output();

        // Assert
        $this->assertStringNotContainsString('Pending', $output, $output);
    }

    #[Test]
    public function migrationStatus_givenTestRunWithDedicatedCombatlogSchema_hasNoPendingMigrations(): void
    {
        // Arrange - only meaningful when a dedicated combatlog_phpunit schema is configured; without one
        // tests fall back to the live combatlog schema, which carries no such staleness risk (#4419)
        $combatlogPhpunitDatabase = config('database.connections.combatlog_phpunit.database');
        if (empty($combatlogPhpunitDatabase)) {
            $this->markTestSkipped('DB_PHPUNIT_COMBATLOG_DATABASE is not configured');
        }

        // Act
        Artisan::call('migrate:status', [
            '--database' => 'combatlog_phpunit',
            '--path'     => 'database/migrations_combatlog',
        ]);
        $output = Artisan::output();

        // Assert
        $this->assertStringNotContainsString('Pending', $output, $output);
    }
}
