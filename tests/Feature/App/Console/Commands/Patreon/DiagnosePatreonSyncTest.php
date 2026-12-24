<?php

namespace Tests\Feature\App\Console\Commands\Patreon;

use App\Console\Commands\Patreon\DiagnosePatreonSync;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCases\PublicTestCase;

#[Group('Patreon')]
#[Group('DiagnosePatreonSync')]
final class DiagnosePatreonSyncTest extends PublicTestCase
{
    private const string BASE_URL = 'https://ksg-test.example';

    private string $credentialsFile;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['keystoneguru.remote_hosts.production.base_url' => self::BASE_URL]);
        Http::preventStrayRequests();
        Sleep::fake();

        $this->credentialsFile = sprintf('%s/diagnose-patreon-sync-%s', sys_get_temp_dir(), uniqid());
        File::put($this->credentialsFile, "agent@example.com:se:cret\n");
    }

    #[\Override]
    protected function tearDown(): void
    {
        File::delete($this->credentialsFile);

        parent::tearDown();
    }

    #[Test]
    public function handle_givenRunsAsJson_printsTheResponse(): void
    {
        // Arrange
        Http::fake([sprintf('%s/api/v1/patreon/sync-runs*', self::BASE_URL) => Http::response(['data' => [['members_fetched' => 1234]]])]);

        // Act
        $this->artisan('patreon:diagnose', ['--runs' => true, '--json' => true, '--limit' => 5, '--credentials-file' => $this->credentialsFile])
            ->expectsOutputToContain('"members_fetched": 1234')
            ->assertExitCode(0)
            ->run();

        // Assert
        Http::assertSent(static fn(Request $request): bool => $request['limit'] === 5 &&
            $request->hasHeader('Authorization', sprintf('Basic %s', base64_encode('agent@example.com:se:cret'))));
    }

    #[Test]
    public function handle_givenRefusedCredentials_failsNamingTheRole(): void
    {
        // Arrange
        Http::fake([sprintf('%s/*', self::BASE_URL) => Http::response(['error' => 'Forbidden'], 403)]);

        // Act & Assert
        $this->artisan('patreon:diagnose', ['--campaign' => true, '--credentials-file' => $this->credentialsFile])
            ->expectsOutputToContain(sprintf('%s/api/v1/patreon/campaign failed: HTTP 403 (Forbidden)', self::BASE_URL))
            ->expectsOutputToContain('needs the admin or ai_agent role')
            ->assertExitCode(1)
            ->run();
    }

    #[Test]
    public function handle_givenUnreachableHost_failsWithTheConnectionError(): void
    {
        // Arrange
        Http::fake(static fn() => throw new ConnectionException('cURL error 6: Could not resolve host'));

        // Act & Assert
        $this->artisan('patreon:diagnose', ['--runs' => true, '--credentials-file' => $this->credentialsFile])
            ->expectsOutputToContain(sprintf('%s/api/v1/patreon/sync-runs: cURL error 6: Could not resolve host', self::BASE_URL))
            ->assertExitCode(1)
            ->run();
    }

    #[Test]
    public function handle_givenCredentialsWithoutColon_failsWithoutRequests(): void
    {
        // Arrange
        File::put($this->credentialsFile, 'just-a-token');
        Http::fake();

        // Act
        $this->artisan('patreon:diagnose', ['--runs' => true, '--credentials-file' => $this->credentialsFile])
            ->expectsOutput('Credentials must be a single "user:password" line')
            ->assertExitCode(1)
            ->run();

        // Assert
        Http::assertNothingSent();
    }

    #[Test]
    public function handle_givenDirectoryAsCredentialsFile_failsWithoutRequests(): void
    {
        // Arrange
        $directory = sys_get_temp_dir();
        Http::fake();

        // Act
        $this->artisan('patreon:diagnose', ['--runs' => true, '--credentials-file' => $directory])
            ->expectsOutput(sprintf('Credentials file %s does not exist or is not readable', $directory))
            ->assertExitCode(1)
            ->run();

        // Assert
        Http::assertNothingSent();
    }

    #[Test]
    public function handle_givenCredentialsOnStdin_sendsThemAsBasicAuth(): void
    {
        // Arrange
        Http::fake([sprintf('%s/api/v1/patreon/sync-runs*', self::BASE_URL) => Http::response(['data' => []])]);
        $stdin = fopen($this->credentialsFile, 'r');
        $this->assertIsResource($stdin);
        $input = new ArrayInput(['--runs' => true, '--json' => true]);
        $input->setStream($stdin);
        $output  = new BufferedOutput();
        $command = $this->app->make(DiagnosePatreonSync::class);
        $command->setLaravel($this->app);

        // Act
        try {
            $exitCode = $command->run($input, $output);
        } finally {
            fclose($stdin);
        }

        // Assert
        $this->assertSame(0, $exitCode, $output->fetch());
        Http::assertSentCount(1);
        Http::assertSent(static fn(Request $request): bool => $request->hasHeader(
            'Authorization',
            sprintf('Basic %s', base64_encode('agent@example.com:se:cret')),
        ));
    }
}
