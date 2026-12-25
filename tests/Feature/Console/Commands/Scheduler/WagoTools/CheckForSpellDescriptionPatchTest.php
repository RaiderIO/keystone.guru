<?php

namespace Tests\Feature\Console\Commands\Scheduler\WagoTools;

use App\Models\GameVersion\GameVersion;
use App\Models\Spell\SpellDescriptionImportState;
use App\Service\Spell\Description\Logging\SpellDescriptionPatchCheckServiceLoggingInterface;
use App\Service\Spell\Description\SpellDescriptionPatchCheckServiceInterface;
use App\Service\WagoTools\WagoToolsServiceInterface;
use Github\Api\Issue;
use Github\Api\Repo;
use Github\Api\Repository\Contents;
use Github\Client;
use GrahamCampbell\GitHub\Facades\GitHub;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use RuntimeException;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;
use Tests\Traits\RestoresSpellDescriptionImportState;

#[Group('SpellDescription')]
#[Group(Tier::FULL)]
final class CheckForSpellDescriptionPatchTest extends PublicTestCase
{
    use RestoresSpellDescriptionImportState;

    private const int GAME_VERSION_ID = GameVersion::ALL[GameVersion::GAME_VERSION_RETAIL];

    private MockInterface $issueApi;

    private MockInterface $contentsApi;

    /** @var list<string|null> */
    private array $requestedConnections = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->captureSpellDescriptionImportState(self::GAME_VERSION_ID);

        config(['github.connections.bot.token' => 'test-bot-token']);

        $this->issueApi    = Mockery::mock(Issue::class);
        $this->contentsApi = Mockery::mock(Contents::class);

        $repoApi = Mockery::mock(Repo::class);
        $repoApi->shouldReceive('contents')->andReturn($this->contentsApi);

        $botClient = Mockery::mock(Client::class);
        $botClient->shouldReceive('issue')->andReturn($this->issueApi);
        $botClient->shouldReceive('repo')->andReturn($repoApi);

        GitHub::shouldReceive('connection')->andReturnUsing(function (?string $name = null) use ($botClient): MockInterface {
            $this->requestedConnections[] = $name;

            return $botClient;
        });
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->restoreSpellDescriptionImportState();

        parent::tearDown();
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenBuildUnchanged_filesNoIssue(): void
    {
        // Arrange
        $this->recordImportState('12.1.0.69214');
        $this->mockLatestBuild('12.1.0.69214');

        // GitHub is never touched when nothing changed
        $this->contentsApi->shouldReceive('download')->never();
        $this->issueApi->shouldReceive('all')->never();
        $this->issueApi->shouldReceive('create')->never();

        try {
            // Act & Assert
            $this->artisan('wagotools:checkforspelldescriptionpatch')->assertSuccessful();
        } finally {
            $this->clearImportState();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenNewBuildAndNoOpenIssue_filesAReminderIssue(): void
    {
        // Arrange
        $this->recordImportState('12.1.0.69214');
        $this->mockLatestBuild('12.1.0.69300');
        $this->mockCommittedImportState('12.1.0.69214');

        $this->issueApi->shouldReceive('all')
            ->once()
            ->withArgs(function (string $owner, string $repository, array $params): bool {
                $this->assertSame('RaiderIO', $owner);
                $this->assertSame('Keystone.guru', $repository);
                $this->assertSame('open', $params['state']);

                return true;
            })
            ->andReturn([['number' => 111, 'title' => 'Unrelated open issue']]);

        $this->issueApi->shouldReceive('create')
            ->once()
            ->withArgs(function (string $owner, string $repository, array $params): bool {
                $this->assertSame('RaiderIO', $owner);
                $this->assertSame('Keystone.guru', $repository);
                $this->assertStringContainsString('12.1.0.69300', $params['title']);
                $this->assertStringContainsString('wagotools:importspelldescriptions', $params['body']);
                $this->assertStringContainsString('wagotools:importspellcooldowns', $params['body']);
                $this->assertStringContainsString('its count of out of date spells', $params['body']);

                return true;
            })
            ->andReturn(['number' => 4321]);

        try {
            // Act & Assert
            $this->artisan('wagotools:checkforspelldescriptionpatch')->assertSuccessful();
        } finally {
            $this->clearImportState();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenNewBuildAndAnOpenIssueAlreadyExists_doesNotFileADuplicate(): void
    {
        // Arrange
        $this->recordImportState('12.1.0.69214');
        $this->mockLatestBuild('12.1.0.69300');
        $this->mockCommittedImportState('12.1.0.69214');

        $this->issueApi->shouldReceive('all')
            ->once()
            ->andReturn([['number' => 4321, 'title' => 'Patch 12.1.0.69300 is out - re-run the spell description import']]);

        $this->issueApi->shouldReceive('create')->never();

        try {
            // Act & Assert
            $this->artisan('wagotools:checkforspelldescriptionpatch')->assertSuccessful();
        } finally {
            $this->clearImportState();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenWagoToolsUnreachable_filesNoIssue(): void
    {
        // Arrange
        $this->recordImportState('12.1.0.69214');
        $this->mockLatestBuild(null);

        $this->issueApi->shouldReceive('all')->never();
        $this->issueApi->shouldReceive('create')->never();

        try {
            // Act & Assert
            $this->artisan('wagotools:checkforspelldescriptionpatch')->assertSuccessful();
        } finally {
            $this->clearImportState();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenGithubUnreachable_filesNoIssueAndDoesNotFail(): void
    {
        // Arrange - a transport failure (DNS, connect timeout) does not implement Github's own exception
        // interface, so this guards the catch is broad enough to still fail closed
        $this->recordImportState('12.1.0.69214');
        $this->mockLatestBuild('12.1.0.69300');
        $this->mockCommittedImportState('12.1.0.69214');

        $this->issueApi->shouldReceive('all')->once()->andThrow(new RuntimeException('Could not resolve host'));
        $this->issueApi->shouldReceive('create')->never();

        try {
            // Act & Assert
            $this->artisan('wagotools:checkforspelldescriptionpatch')->assertSuccessful();
        } finally {
            $this->clearImportState();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenNoBuildEverRecorded_filesAReminderIssue(): void
    {
        // Arrange - nothing recorded yet (e.g. before this feature's first real import); the reminder
        // itself is what prompts the human to run the import that establishes a baseline
        $this->clearImportState();
        $this->mockLatestBuild('12.1.0.69300');
        $this->mockCommittedImportState(null);

        $this->issueApi->shouldReceive('all')
            ->once()
            ->andReturn([]);

        $this->issueApi->shouldReceive('create')
            ->once()
            ->andReturn(['number' => 4321]);

        // Act & Assert
        $this->artisan('wagotools:checkforspelldescriptionpatch')->assertSuccessful();
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenLatestBuildAlreadyCommittedOnTheDefaultBranch_filesNoIssue(): void
    {
        // Arrange - the import landed on master but no release has seeded the state table yet, so the
        // table still names the build before it
        $this->recordImportState('12.1.0.69214');
        $this->mockLatestBuild('12.1.0.69300');
        $this->mockCommittedImportState('12.1.0.69300');

        $this->issueApi->shouldReceive('all')->never();
        $this->issueApi->shouldReceive('create')->never();

        try {
            // Act & Assert
            $this->artisan('wagotools:checkforspelldescriptionpatch')->assertSuccessful();
        } finally {
            $this->clearImportState();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenCommittedStateOlderThanTheLatestBuild_filesAReminderIssueNamingTheCommittedBuild(): void
    {
        // Arrange - the committed state is ahead of the table but still behind the game, so the reminder
        // is genuine and reports the committed build as the one to diff against
        $this->recordImportState('12.1.0.69214');
        $this->mockLatestBuild('12.1.0.69300');
        $this->mockCommittedImportState('12.1.0.69280');

        $this->issueApi->shouldReceive('all')->once()->andReturn([]);

        $this->issueApi->shouldReceive('create')
            ->once()
            ->withArgs(function (string $owner, string $repository, array $params): bool {
                $this->assertStringContainsString('12.1.0.69300', $params['title']);
                $this->assertStringContainsString('previously imported: `12.1.0.69280`', $params['body']);

                return true;
            })
            ->andReturn(['number' => 4321]);

        try {
            // Act & Assert
            $this->artisan('wagotools:checkforspelldescriptionpatch')->assertSuccessful();
        } finally {
            $this->clearImportState();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenCommittedStateUnreadable_fallsBackToTheStateTableAndFilesAReminderIssue(): void
    {
        // Arrange - fails open: an unreadable file must not suppress a genuine reminder
        $this->recordImportState('12.1.0.69214');
        $this->mockLatestBuild('12.1.0.69300');

        $this->contentsApi->shouldReceive('download')
            ->once()
            ->andThrow(new RuntimeException('Not Found'));

        $this->issueApi->shouldReceive('all')->once()->andReturn([]);

        $this->issueApi->shouldReceive('create')
            ->once()
            ->withArgs(function (string $owner, string $repository, array $params): bool {
                $this->assertStringContainsString('previously imported: `12.1.0.69214`', $params['body']);

                return true;
            })
            ->andReturn(['number' => 4321]);

        try {
            // Act & Assert
            $this->artisan('wagotools:checkforspelldescriptionpatch')->assertSuccessful();
        } finally {
            $this->clearImportState();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenCommittedStateWithoutThisGameVersion_fallsBackToTheStateTableAndFilesAReminderIssue(): void
    {
        // Arrange
        $this->recordImportState('12.1.0.69214');
        $this->mockLatestBuild('12.1.0.69300');

        $this->contentsApi->shouldReceive('download')
            ->once()
            ->andReturn(json_encode([
                '999' => ['product' => 'wow_classic', 'build' => '12.1.0.69300', 'importedAt' => '2026-01-01 00:00:00'],
            ], JSON_THROW_ON_ERROR));

        $this->issueApi->shouldReceive('all')->once()->andReturn([]);
        $this->issueApi->shouldReceive('create')->once()->andReturn(['number' => 4321]);

        try {
            // Act & Assert
            $this->artisan('wagotools:checkforspelldescriptionpatch')->assertSuccessful();
        } finally {
            $this->clearImportState();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenNewBuild_readsAndFilesThroughTheBotConnectionOnly(): void
    {
        // Arrange
        $this->recordImportState('12.1.0.69214');
        $this->mockLatestBuild('12.1.0.69300');
        $this->mockCommittedImportState('12.1.0.69214');

        $this->issueApi->shouldReceive('all')->once()->andReturn([]);
        $this->issueApi->shouldReceive('create')->once()->andReturn(['number' => 4321]);

        try {
            // Act
            $this->artisan('wagotools:checkforspelldescriptionpatch')->assertSuccessful();

            // Assert
            $this->assertNotEmpty($this->requestedConnections);
            $this->assertSame(['bot'], array_values(array_unique($this->requestedConnections)));
        } finally {
            $this->clearImportState();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenNewBuildAndNoBotToken_filesNothing(): void
    {
        // Arrange
        config(['github.connections.bot.token' => null]);
        $this->recordImportState('12.1.0.69214');
        $this->mockLatestBuild('12.1.0.69300');

        $log    = $this->createStubPublic(SpellDescriptionPatchCheckServiceLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);
        app()->instance(SpellDescriptionPatchCheckServiceLoggingInterface::class, $log);

        GitHub::shouldReceive('issue')->never();
        GitHub::shouldReceive('repo')->never();
        $this->issueApi->shouldReceive('create')->never();

        try {
            // Act
            $this->artisan('wagotools:checkforspelldescriptionpatch')->assertSuccessful();

            // Assert
            $this->assertSame([], $this->requestedConnections);
            $this->assertSame(1, $events->count('checkForPatchBotTokenMissing'));
            $this->assertSame(['build' => '12.1.0.69300', 'connection' => 'bot'], $events->context('checkForPatchBotTokenMissing'));
        } finally {
            $this->clearImportState();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenUnknownGameVersion_failsWithoutCheckingForAPatch(): void
    {
        // Arrange
        $patchCheckService = $this->createMockPublic(SpellDescriptionPatchCheckServiceInterface::class);
        $patchCheckService->expects($this->never())->method('checkForPatch');
        app()->instance(SpellDescriptionPatchCheckServiceInterface::class, $patchCheckService);

        // Act & Assert
        $this->artisan('wagotools:checkforspelldescriptionpatch', ['--gameVersion' => 'not-a-game-version'])
            ->expectsOutputToContain('Unknown game version not-a-game-version')
            ->assertFailed();
    }

    /**
     * @throws Exception
     */
    private function mockLatestBuild(?string $build): void
    {
        $wagoToolsService = $this->createMockPublic(WagoToolsServiceInterface::class);
        $wagoToolsService->expects($this->once())->method('getLatestBuild')->with('wow')->willReturn($build);
        app()->instance(WagoToolsServiceInterface::class, $wagoToolsService);
    }

    /**
     * The committed database/data/spell_description/import_state.json as the GitHub contents API hands it
     * back - $build null for a file that records nothing for the game version under test.
     *
     * @throws \JsonException
     */
    private function mockCommittedImportState(?string $build): void
    {
        $state = $build === null ? [] : [
            (string)self::GAME_VERSION_ID => ['product' => 'wow', 'build' => $build, 'importedAt' => '2026-01-01 00:00:00'],
        ];

        $this->contentsApi->shouldReceive('download')
            ->once()
            ->withArgs(function (string $owner, string $repository, string $path): bool {
                $this->assertSame('RaiderIO', $owner);
                $this->assertSame('Keystone.guru', $repository);
                $this->assertSame('database/data/spell_description/import_state.json', $path);

                return true;
            })
            ->andReturn(json_encode($state, JSON_THROW_ON_ERROR));
    }

    private function recordImportState(string $build): void
    {
        SpellDescriptionImportState::query()->updateOrCreate(
            ['game_version_id' => self::GAME_VERSION_ID],
            ['product' => 'wow', 'build' => $build, 'imported_at' => now()],
        );
    }

    private function clearImportState(): void
    {
        SpellDescriptionImportState::query()->where('game_version_id', self::GAME_VERSION_ID)->delete();
    }
}
