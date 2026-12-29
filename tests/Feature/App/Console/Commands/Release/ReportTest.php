<?php

namespace Tests\Feature\App\Console\Commands\Release;

use App\Models\Notification\Enums\NotificationAudience;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Models\ReleaseReportLog;
use App\Repositories\Interfaces\ReleaseReportLogRepositoryInterface;
use App\Service\Discord\DiscordApiServiceInterface;
use App\Service\Notification\NotificationServiceInterface;
use GrahamCampbell\GitHub\Facades\GitHub;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use Tests\Fixtures\RepositoryFixtures;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Release')]
#[Group(Tier::FULL)]
final class ReportTest extends PublicTestCase
{
    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenReleaseWithPublicChanges_sendsDiscordEmbedsAndLogsReport(): void
    {
        // Arrange
        $this->mockGithubReleases([
            $this->githubRelease('v15.3.3', '* #1234 Fixed a bug.'),
            $this->githubRelease('v15.3.2', '* #1230 Some other change.'),
        ]);

        $discordApiService = $this->createMockPublic(DiscordApiServiceInterface::class);
        $discordApiService->expects($this->once())->method('sendEmbeds')
            ->willReturnCallback(function (string $webhookUrl, array $embeds): bool {
                $this->assertStringContainsString('* #1234 Fixed a bug.', $embeds[0]['description']);
                // Same major version - no @everyone mention
                $this->assertStringNotContainsString('@everyone', $embeds[0]['description']);
                $this->assertSame('https://github.com/test/test/releases/tag/v15.3.3', $embeds[0]['url']);

                return true;
            });
        app()->instance(DiscordApiServiceInterface::class, $discordApiService);

        $releaseReportLogRepository = RepositoryFixtures::getReleaseReportLogRepositoryMock($this);
        $releaseReportLogRepository->expects($this->once())->method('create')
            ->with(['version' => 'v15.3.3', 'platform' => 'discord']);
        app()->instance(ReleaseReportLogRepositoryInterface::class, $releaseReportLogRepository);

        // Act & Assert
        $this->artisan('release:report', ['version' => 'v15.3.3'])->assertExitCode(0);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenMajorUpgrade_mentionsEveryone(): void
    {
        // Arrange
        $this->mockGithubReleases([
            $this->githubRelease('v16.0.0', '* #1234 Big new feature.'),
            $this->githubRelease('v15.3.3', '* #1230 Some other change.'),
        ]);

        $discordApiService = $this->createMockPublic(DiscordApiServiceInterface::class);
        $discordApiService->expects($this->once())->method('sendEmbeds')
            ->willReturnCallback(function (string $webhookUrl, array $embeds): bool {
                $this->assertStringContainsString('@everyone', $embeds[0]['description']);

                return true;
            });
        app()->instance(DiscordApiServiceInterface::class, $discordApiService);
        app()->instance(NotificationServiceInterface::class, $this->createStubPublic(NotificationServiceInterface::class));

        $releaseReportLogRepository = $this->createStubPublic(ReleaseReportLogRepositoryInterface::class);
        app()->instance(ReleaseReportLogRepositoryInterface::class, $releaseReportLogRepository);

        // Act & Assert
        $this->artisan('release:report')->assertExitCode(0);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenEmptyReleaseBody_doesNotReport(): void
    {
        // Arrange
        $this->mockGithubReleases([
            $this->githubRelease('v15.3.3', ''),
        ]);

        $discordApiService = $this->createMockPublic(DiscordApiServiceInterface::class);
        $discordApiService->expects($this->never())->method('sendEmbeds');
        app()->instance(DiscordApiServiceInterface::class, $discordApiService);

        $releaseReportLogRepository = RepositoryFixtures::getReleaseReportLogRepositoryMock($this);
        $releaseReportLogRepository->expects($this->never())->method('create');
        app()->instance(ReleaseReportLogRepositoryInterface::class, $releaseReportLogRepository);

        // Act & Assert
        $this->artisan('release:report', ['version' => 'v15.3.3'])->assertExitCode(0);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenAlreadyReportedRelease_doesNotReportAgain(): void
    {
        // Arrange
        config()->set('app.type', 'production');

        $this->mockGithubReleases([
            $this->githubRelease('v15.3.3', '* #1234 Fixed a bug.'),
        ]);

        $discordApiService = $this->createMockPublic(DiscordApiServiceInterface::class);
        $discordApiService->expects($this->never())->method('sendEmbeds');
        app()->instance(DiscordApiServiceInterface::class, $discordApiService);

        $releaseReportLogRepository = RepositoryFixtures::getReleaseReportLogRepositoryMock($this);
        $releaseReportLogRepository->expects($this->once())->method('hasReportedVersionOnPlatform')
            ->with('v15.3.3', 'discord')
            ->willReturn(true);
        $releaseReportLogRepository->expects($this->never())->method('create');
        app()->instance(ReleaseReportLogRepositoryInterface::class, $releaseReportLogRepository);

        // Act & Assert
        $this->artisan('release:report', ['version' => 'v15.3.3'])->assertExitCode(0);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenUnknownVersion_returnsFailure(): void
    {
        // Arrange
        $this->mockGithubReleases([
            $this->githubRelease('v15.3.3', '* #1234 Fixed a bug.'),
        ]);

        $discordApiService = $this->createMockPublic(DiscordApiServiceInterface::class);
        $discordApiService->expects($this->never())->method('sendEmbeds');
        app()->instance(DiscordApiServiceInterface::class, $discordApiService);

        $releaseReportLogRepository = $this->createStubPublic(ReleaseReportLogRepositoryInterface::class);
        app()->instance(ReleaseReportLogRepositoryInterface::class, $releaseReportLogRepository);

        // Act & Assert
        $this->artisan('release:report', ['version' => 'v99.99.99'])->assertExitCode(1);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenDraftAndPrerelease_ignoresThemWhenResolvingLatest(): void
    {
        // Arrange
        $this->mockGithubReleases([
            $this->githubRelease('v15.3.5', '* #1240 Not rolled out yet.', draft: true),
            $this->githubRelease('v15.3.4', '* #1236 Testing the waters.', prerelease: true),
            $this->githubRelease('v15.3.3', '* #1234 Fixed a bug.'),
        ]);

        $discordApiService = $this->createMockPublic(DiscordApiServiceInterface::class);
        $discordApiService->expects($this->once())->method('sendEmbeds')
            ->willReturnCallback(function (string $webhookUrl, array $embeds): bool {
                $this->assertStringContainsString('v15.3.3', $embeds[0]['title']);

                return true;
            });
        app()->instance(DiscordApiServiceInterface::class, $discordApiService);

        $releaseReportLogRepository = $this->createStubPublic(ReleaseReportLogRepositoryInterface::class);
        app()->instance(ReleaseReportLogRepositoryInterface::class, $releaseReportLogRepository);

        // Act & Assert
        $this->artisan('release:report')->assertExitCode(0);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenDiscordRejectsTheEmbeds_warnsAndDoesNotLogTheReport(): void
    {
        // Arrange
        $this->mockGithubReleases([
            $this->githubRelease('v15.3.3', '* #1234 Fixed a bug.'),
            $this->githubRelease('v15.3.2', '* #1230 Some other change.'),
        ]);

        $discordApiService = $this->createMockPublic(DiscordApiServiceInterface::class);
        $discordApiService->expects($this->once())->method('sendEmbeds')->willReturn(false);
        app()->instance(DiscordApiServiceInterface::class, $discordApiService);

        $releaseReportLogRepository = RepositoryFixtures::getReleaseReportLogRepositoryMock($this);
        $releaseReportLogRepository->expects($this->never())->method('create');
        app()->instance(ReleaseReportLogRepositoryInterface::class, $releaseReportLogRepository);

        // Act & Assert
        $this->artisan('release:report', ['version' => 'v15.3.3'])
            ->expectsOutputToContain('Discord did not accept the release announcement')
            ->assertExitCode(0);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenDiscordDoesNotAnswer_warnsToCheckTheChannelAndDoesNotLogTheReport(): void
    {
        // Arrange
        $this->mockGithubReleases([
            $this->githubRelease('v15.3.3', '* #1234 Fixed a bug.'),
            $this->githubRelease('v15.3.2', '* #1230 Some other change.'),
        ]);

        $discordApiService = $this->createMockPublic(DiscordApiServiceInterface::class);
        $discordApiService->expects($this->once())->method('sendEmbeds')->willReturn(null);
        app()->instance(DiscordApiServiceInterface::class, $discordApiService);

        $releaseReportLogRepository = RepositoryFixtures::getReleaseReportLogRepositoryMock($this);
        $releaseReportLogRepository->expects($this->never())->method('create');
        app()->instance(ReleaseReportLogRepositoryInterface::class, $releaseReportLogRepository);

        // Act & Assert
        $this->artisan('release:report', ['version' => 'v15.3.3'])
            ->expectsOutputToContain('may have arrived; check the channel before running this command again')
            ->assertExitCode(0);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenVersionWithoutVPrefix_reportsTheMatchingRelease(): void
    {
        // Arrange
        $this->mockGithubReleases([
            $this->githubRelease('v15.3.3', '* #1234 Fixed a bug.'),
            $this->githubRelease('v15.3.2', '* #1230 Some other change.'),
        ]);

        $discordApiService = $this->createMockPublic(DiscordApiServiceInterface::class);
        $discordApiService->expects($this->once())->method('sendEmbeds')
            ->willReturnCallback(function (string $webhookUrl, array $embeds): bool {
                $this->assertStringContainsString('v15.3.2', $embeds[0]['title']);

                return true;
            });
        app()->instance(DiscordApiServiceInterface::class, $discordApiService);

        $releaseReportLogRepository = RepositoryFixtures::getReleaseReportLogRepositoryMock($this);
        $releaseReportLogRepository->expects($this->once())->method('create')
            ->with(['version' => 'v15.3.2', 'platform' => 'discord']);
        app()->instance(ReleaseReportLogRepositoryInterface::class, $releaseReportLogRepository);

        // Act & Assert
        $this->artisan('release:report', ['version' => '15.3.2'])->assertExitCode(0);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenBodyLongerThanTheDiscordLimit_truncatesItAndKeepsTheFooter(): void
    {
        // Arrange
        $this->mockGithubReleases([
            $this->githubRelease('v15.3.3', str_repeat("* #1234 Fixed a bug.\n", 300)),
            $this->githubRelease('v15.3.2', '* #1230 Some other change.'),
        ]);

        $discordApiService = $this->createMockPublic(DiscordApiServiceInterface::class);
        $discordApiService->expects($this->once())->method('sendEmbeds')
            ->willReturnCallback(function (string $webhookUrl, array $embeds): bool {
                $description = $embeds[0]['description'];
                $this->assertLessThanOrEqual(4096, strlen($description));
                $this->assertMatchesRegularExpression('/ \(\d+ more\) /', $description);
                $this->assertStringEndsWith('(https://keystone.guru/new)', $description);

                return true;
            });
        app()->instance(DiscordApiServiceInterface::class, $discordApiService);

        $releaseReportLogRepository = $this->createStubPublic(ReleaseReportLogRepositoryInterface::class);
        app()->instance(ReleaseReportLogRepositoryInterface::class, $releaseReportLogRepository);

        // Act & Assert
        $this->artisan('release:report', ['version' => 'v15.3.3'])->assertExitCode(0);
    }

    /**
     * @param list<string> $expectedImageUrls
     *
     * @throws Exception
     */
    #[Test]
    #[DataProvider('handle_givenImages_attachesThemToTheEmbeds_DataProvider')]
    public function handle_givenImages_attachesThemToTheEmbeds(string $body, string $expectedText, array $expectedImageUrls): void
    {
        // Arrange
        $this->mockGithubReleases([
            $this->githubRelease('v15.3.3', $body),
            $this->githubRelease('v15.3.2', '* #1230 Some other change.'),
        ]);

        $sentEmbeds        = [];
        $discordApiService = $this->createStubPublic(DiscordApiServiceInterface::class);
        $discordApiService->method('sendEmbeds')->willReturnCallback(function (string $webhookUrl, array $embeds) use (&$sentEmbeds): bool {
            $sentEmbeds = $embeds;

            return true;
        });
        app()->instance(DiscordApiServiceInterface::class, $discordApiService);
        app()->instance(ReleaseReportLogRepositoryInterface::class, $this->createStubPublic(ReleaseReportLogRepositoryInterface::class));

        // Act
        $this->artisan('release:report', ['version' => 'v15.3.3'])->assertExitCode(0);

        // Assert
        $this->assertCount(max(1, count($expectedImageUrls)), $sentEmbeds);
        $this->assertStringStartsWith(sprintf("%s\n\n", $expectedText), $sentEmbeds[0]['description']);
        $this->assertSame($expectedImageUrls, array_values(array_filter(array_map(
            static fn(array $embed): ?string => $embed['image']['url'] ?? null,
            $sentEmbeds,
        ))));
        // Discord only shows the images together when every embed has the same URL
        $this->assertSame(['https://github.com/test/test/releases/tag/v15.3.3'], array_values(array_unique(array_column($sentEmbeds, 'url'))));
        $this->assertCount(count($sentEmbeds), array_column($sentEmbeds, 'url'));
    }

    /** @return array<string, array{string, string, list<string>}> */
    public static function handle_givenImages_attachesThemToTheEmbeds_DataProvider(): array
    {
        $image = static fn(int $number): string => sprintf('![Screenshot %1$d](https://example.test/%1$d.png)', $number);

        return [
            'no image' => [
                "Team changes:\n* #1 See the [docs](https://example.test/docs).",
                "Team changes:\n* #1 See the [docs](https://example.test/docs).",
                [],
            ],
            'one image between the lines' => [
                sprintf("Team changes:\r\n* #1 New pages.\r\n\r\n%s\r\n\r\nBugfixes:\r\n* #2 A fix.", $image(1)),
                "Team changes:\r\n* #1 New pages.\r\n\r\nBugfixes:\r\n* #2 A fix.",
                ['https://example.test/1.png'],
            ],
            'image with a title, and one from the GitHub editor' => [
                "* #1 New pages.\n![Overview](https://example.test/1.png \"The overview\")\n<img width=\"900\" alt=\"Lineups\" src=\"https://example.test/2.png\" />",
                '* #1 New pages.',
                ['https://example.test/1.png', 'https://example.test/2.png'],
            ],
            'address that is not https' => [
                "* #1 New pages.\n![Local](http://localhost/1.png)\n![File](/2.png)",
                '* #1 New pages.',
                [],
            ],
            'more images than Discord shows' => [
                sprintf("* #1 New pages.\n%s", implode("\n", array_map($image, range(1, 6)))),
                '* #1 New pages.',
                ['https://example.test/1.png', 'https://example.test/2.png', 'https://example.test/3.png', 'https://example.test/4.png'],
            ],
        ];
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenImagesInALongBody_truncatesTheTextWithoutThem(): void
    {
        // Arrange
        $text = str_repeat('a', 3000);
        $this->mockGithubReleases([
            $this->githubRelease('v15.3.3', sprintf("![Long](https://example.test/%s.png)\n%s", str_repeat('b', 1500), $text)),
            $this->githubRelease('v15.3.2', '* #1230 Some other change.'),
        ]);

        $description       = '';
        $discordApiService = $this->createStubPublic(DiscordApiServiceInterface::class);
        $discordApiService->method('sendEmbeds')->willReturnCallback(function (string $webhookUrl, array $embeds) use (&$description): bool {
            $description = $embeds[0]['description'];

            return true;
        });
        app()->instance(DiscordApiServiceInterface::class, $discordApiService);
        app()->instance(ReleaseReportLogRepositoryInterface::class, $this->createStubPublic(ReleaseReportLogRepositoryInterface::class));

        // Act
        $this->artisan('release:report', ['version' => 'v15.3.3'])->assertExitCode(0);

        // Assert
        $this->assertStringStartsWith(sprintf("%s\n\n", $text), $description);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenLongMultibyteBody_truncatesItOnWholeCharacters(): void
    {
        // Arrange
        $this->mockGithubReleases([
            $this->githubRelease('v15.3.3', str_repeat('€', 5000)),
            $this->githubRelease('v15.3.2', '* #1230 Some other change.'),
        ]);

        $discordApiService = $this->createMockPublic(DiscordApiServiceInterface::class);
        $discordApiService->expects($this->once())->method('sendEmbeds')
            ->willReturnCallback(function (string $webhookUrl, array $embeds): bool {
                $description = $embeds[0]['description'];
                $this->assertTrue(mb_check_encoding($description, 'UTF-8'), 'A character was cut in half.');
                $this->assertLessThanOrEqual(4096, mb_strlen($description));
                $this->assertStringContainsString(sprintf(' (%d more) ', 5000 - mb_substr_count($description, '€')), $description);

                return true;
            });
        app()->instance(DiscordApiServiceInterface::class, $discordApiService);

        $releaseReportLogRepository = $this->createStubPublic(ReleaseReportLogRepositoryInterface::class);
        app()->instance(ReleaseReportLogRepositoryInterface::class, $releaseReportLogRepository);

        // Act & Assert
        $this->artisan('release:report', ['version' => 'v15.3.3'])->assertExitCode(0);
    }

    #[Test]
    public function handle_givenMajorRelease_notifiesEveryoneAndLogsItOnlyOnce(): void
    {
        // Arrange
        config()->set('app.type', 'production');
        [$tag, $previousTag] = $this->uniqueMajorReleaseTags();

        $this->mockGithubReleases([
            $this->githubRelease($tag, '* #1234 Big new feature.'),
            $this->githubRelease($previousTag, '* #1230 Some other change.'),
        ]);
        $this->mockDiscordApiServiceAccepting();

        try {
            // Act
            $this->artisan('release:report', ['version' => $tag])->assertExitCode(0);
            $this->artisan('release:report', ['version' => $tag])->assertExitCode(0);

            // Assert
            $notificationMessages = NotificationMessage::query()->where('dedupe_key', sprintf('major_release:%s', $tag))->get();
            self::assertCount(1, $notificationMessages);
            $notificationMessage = $notificationMessages->first();
            self::assertNotNull($notificationMessage);
            self::assertSame(NotificationType::MajorRelease, $notificationMessage->type);
            self::assertSame(NotificationAudience::Global, $notificationMessage->audience);
            self::assertSame(['version' => $tag], $notificationMessage->params);
            self::assertSame(route('release.view', ['version' => $tag], false), $notificationMessage->url);

            self::assertSame(1, $this->countReleaseReportLogs($tag, 'notification'));
            self::assertSame(1, $this->countReleaseReportLogs($tag, 'discord'));
        } finally {
            $this->cleanUpRelease($tag);
        }
    }

    #[Test]
    public function handle_givenMajorReleaseAlreadyReportedOnDiscord_stillNotifiesEveryone(): void
    {
        // Arrange
        config()->set('app.type', 'production');
        [$tag, $previousTag] = $this->uniqueMajorReleaseTags();

        $this->mockGithubReleases([
            $this->githubRelease($tag, '* #1234 Big new feature.'),
            $this->githubRelease($previousTag, '* #1230 Some other change.'),
        ]);

        $discordApiService = $this->createMockPublic(DiscordApiServiceInterface::class);
        $discordApiService->expects($this->never())->method('sendEmbeds');
        app()->instance(DiscordApiServiceInterface::class, $discordApiService);

        ReleaseReportLog::create(['version' => $tag, 'platform' => 'discord']);

        try {
            // Act
            $this->artisan('release:report', ['version' => $tag])->assertExitCode(0);

            // Assert
            self::assertSame(1, NotificationMessage::query()->where('dedupe_key', sprintf('major_release:%s', $tag))->count());
            self::assertSame(1, $this->countReleaseReportLogs($tag, 'notification'));
            self::assertSame(1, $this->countReleaseReportLogs($tag, 'discord'));
        } finally {
            $this->cleanUpRelease($tag);
        }
    }

    #[Test]
    public function handle_givenMinorRelease_createsNoNotification(): void
    {
        // Arrange
        config()->set('app.type', 'production');
        [$tag]    = $this->uniqueMajorReleaseTags();
        $minorTag = str_replace('.0.0', '.1.0', $tag);

        $this->mockGithubReleases([
            $this->githubRelease($minorTag, '* #1234 Small new feature.'),
            $this->githubRelease($tag, '* #1230 Some other change.'),
        ]);
        $this->mockDiscordApiServiceAccepting();

        try {
            // Act
            $this->artisan('release:report', ['version' => $minorTag])->assertExitCode(0);

            // Assert - the Discord report is the control that the command did run for this version
            self::assertSame(1, $this->countReleaseReportLogs($minorTag, 'discord'));
            self::assertSame(0, NotificationMessage::query()->where('dedupe_key', sprintf('major_release:%s', $minorTag))->count());
            self::assertSame(0, $this->countReleaseReportLogs($minorTag, 'notification'));
        } finally {
            $this->cleanUpRelease($minorTag);
        }
    }

    /**
     * The oldest release on the page has nothing to compare against, so it cannot be told apart from
     * a major one and must not reach every user.
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenReleaseWithoutPreviousRelease_createsNoNotification(): void
    {
        // Arrange
        $this->mockGithubReleases([
            $this->githubRelease('v16.0.0', '* #1234 Big new feature.'),
        ]);
        $this->mockDiscordApiServiceAccepting();

        $notificationService = $this->createMockPublic(NotificationServiceInterface::class);
        $notificationService->expects($this->never())->method('notifyEveryone');
        app()->instance(NotificationServiceInterface::class, $notificationService);

        $releaseReportLogRepository = RepositoryFixtures::getReleaseReportLogRepositoryMock($this);
        $releaseReportLogRepository->expects($this->once())->method('create')
            ->with(['version' => 'v16.0.0', 'platform' => 'discord']);
        app()->instance(ReleaseReportLogRepositoryInterface::class, $releaseReportLogRepository);

        // Act & Assert
        $this->artisan('release:report', ['version' => 'v16.0.0'])->assertExitCode(0);
    }

    /**
     * Local skips the Discord dedupe so a developer can re-post, but a notification reaches every
     * user, so it is deduplicated in every environment.
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenLocalAndAlreadyNotifiedMajorRelease_doesNotNotifyAgain(): void
    {
        // Arrange
        config()->set('app.type', 'local');

        $this->mockGithubReleases([
            $this->githubRelease('v16.0.0', '* #1234 Big new feature.'),
            $this->githubRelease('v15.3.3', '* #1230 Some other change.'),
        ]);
        $this->mockDiscordApiServiceAccepting();

        $notificationService = $this->createMockPublic(NotificationServiceInterface::class);
        $notificationService->expects($this->never())->method('notifyEveryone');
        app()->instance(NotificationServiceInterface::class, $notificationService);

        $releaseReportLogRepository = RepositoryFixtures::getReleaseReportLogRepositoryMock($this);
        $releaseReportLogRepository->expects($this->once())->method('hasReportedVersionOnPlatform')
            ->with('v16.0.0', 'notification')
            ->willReturn(true);
        // Local re-posts on Discord, the control that the run went past the notification step
        $releaseReportLogRepository->expects($this->once())->method('create')
            ->with(['version' => 'v16.0.0', 'platform' => 'discord']);
        app()->instance(ReleaseReportLogRepositoryInterface::class, $releaseReportLogRepository);

        // Act & Assert
        $this->artisan('release:report', ['version' => 'v16.0.0'])->assertExitCode(0);
    }

    /**
     * A major version far beyond any real release, so the dedupe key and log rows are this test's own.
     *
     * @return array{0: string, 1: string}
     */
    private function uniqueMajorReleaseTags(): array
    {
        $major = random_int(100000, 999999);

        return [sprintf('v%d.0.0', $major), sprintf('v%d.4.2', $major - 1)];
    }

    private function mockDiscordApiServiceAccepting(): void
    {
        $discordApiService = $this->createStubPublic(DiscordApiServiceInterface::class);
        $discordApiService->method('sendEmbeds')->willReturn(true);
        app()->instance(DiscordApiServiceInterface::class, $discordApiService);
    }

    private function countReleaseReportLogs(string $version, string $platform): int
    {
        return ReleaseReportLog::query()->where('version', $version)->where('platform', $platform)->count();
    }

    private function cleanUpRelease(string $tag): void
    {
        $notificationService = app(NotificationServiceInterface::class);
        NotificationMessage::query()->where('dedupe_key', sprintf('major_release:%s', $tag))->get()
            ->each(static fn(NotificationMessage $notificationMessage) => $notificationService->retract($notificationMessage));

        ReleaseReportLog::query()->where('version', $tag)->delete();
    }

    /** @param array<int, array<string, mixed>> $githubReleases */
    private function mockGithubReleases(array $githubReleases): void
    {
        GitHub::shouldReceive('repo->releases->all')->andReturn($githubReleases);
    }

    /** @return array<string, mixed> */
    private function githubRelease(string $version, string $body, bool $draft = false, bool $prerelease = false): array
    {
        return [
            'tag_name'     => $version,
            'name'         => $version,
            'body'         => $body,
            'draft'        => $draft,
            'prerelease'   => $prerelease,
            'published_at' => '2026-07-09T12:00:00Z',
            'html_url'     => sprintf('https://github.com/test/test/releases/tag/%s', $version),
        ];
    }
}
