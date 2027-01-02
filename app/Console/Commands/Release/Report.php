<?php

namespace App\Console\Commands\Release;

use App\Models\Notification\Enums\NotificationType;
use App\Repositories\Interfaces\ReleaseReportLogRepositoryInterface;
use App\Service\Discord\DiscordApiServiceInterface;
use App\Service\Notification\NotificationServiceInterface;
use App\Vendor\SemVer\Version;
use Exception;
use Github\Api\Repo;
use GrahamCampbell\GitHub\Facades\GitHub;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class Report extends Command
{
    /**
     * @var int https://discord.com/developers/docs/resources/channel#embed-object-embed-limits
     */
    private const int DISCORD_EMBED_DESCRIPTION_LIMIT = 4096;

    /**
     * @var int Discord shows the images of up to four embeds with the same URL together, as one embed
     */
    private const int DISCORD_EMBED_IMAGE_LIMIT = 4;

    /**
     * @var string An image in Markdown, or as the tag that GitHub's editor makes of an upload, with the space before it
     */
    private const string IMAGE_PATTERN = '/\s*(?|!\[[^\]]*\]\(\s*<?([^\s<>)]+)>?[^)]*\)|<img\b[^>]*?\bsrc="([^"]+)"[^>]*>)/i';

    private const string PLATFORM_DISCORD = 'discord';

    private const string PLATFORM_NOTIFICATION = 'notification';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'release:report {version=latest}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Announces a GitHub Release of Keystone.guru on Discord, and a major one in every user\'s notifications';

    /**
     * Execute the console command.
     *
     * @throws Exception
     */
    public function handle(
        DiscordApiServiceInterface          $discordApiService,
        ReleaseReportLogRepositoryInterface $releaseReportLogRepository,
        NotificationServiceInterface        $notificationService,
    ): int {
        $version = $this->argument('version');
        if ($version !== 'latest' && !str_starts_with($version, 'v')) {
            $version = sprintf('v%s', $version);
        }

        $githubReleases = $this->getGithubReleases();

        $releaseIndex = $version === 'latest' ? 0 : null;
        if ($releaseIndex === null) {
            foreach ($githubReleases as $index => $githubRelease) {
                if ($githubRelease['tag_name'] === $version) {
                    $releaseIndex = $index;
                    break;
                }
            }
        }

        $githubRelease = $releaseIndex !== null ? ($githubReleases[$releaseIndex] ?? null) : null;
        if ($githubRelease === null) {
            $this->error(sprintf('Unable to find GitHub release %s', $version));

            return self::FAILURE;
        }

        // A release without public changes has an empty GitHub Release body - nothing to announce
        $body = trim((string)($githubRelease['body'] ?? ''));
        if ($body === '') {
            $this->info('Not reporting release; it has no public changes (empty GitHub Release body)!');

            return self::SUCCESS;
        }

        $previousGithubRelease = $githubReleases[$releaseIndex + 1] ?? null;

        $this->notifyEveryoneOfMajorRelease(
            $notificationService,
            $releaseReportLogRepository,
            $githubRelease,
            $previousGithubRelease,
        );

        $this->reportOnDiscord(
            $discordApiService,
            $releaseReportLogRepository,
            $githubRelease,
            $previousGithubRelease,
        );

        return self::SUCCESS;
    }

    /**
     * Posts the release to the Discord release channel, once per version outside of local.
     *
     * A post Discord did not accept does not fail the command: the production deploy chains further commands after
     * this one, and those would be skipped.
     *
     * @param array<string, mixed>      $githubRelease
     * @param array<string, mixed>|null $previousGithubRelease
     */
    private function reportOnDiscord(
        DiscordApiServiceInterface          $discordApiService,
        ReleaseReportLogRepositoryInterface $releaseReportLogRepository,
        array                               $githubRelease,
        ?array                              $previousGithubRelease,
    ): void {
        if (config('app.type') !== 'local' &&
            $releaseReportLogRepository->hasReportedVersionOnPlatform($githubRelease['tag_name'], self::PLATFORM_DISCORD)) {
            $this->info('Not reporting release on Discord; it was already reported there!');

            return;
        }

        $result = $discordApiService->sendEmbeds(
            (string)config('keystoneguru.webhook.discord.new_release.url'),
            $this->getDiscordEmbeds($githubRelease, $previousGithubRelease),
        );

        if ($result === null) {
            $this->warn('Discord did not answer, so the release announcement may have arrived; check the channel before running this command again!');

            return;
        }

        if (!$result) {
            $this->warn('Discord did not accept the release announcement; run this command again to retry!');

            return;
        }

        // Log this release so that we don't mention things multiple times
        $releaseReportLogRepository->create([
            'version'  => $githubRelease['tag_name'],
            'platform' => self::PLATFORM_DISCORD,
        ]);
    }

    /**
     * Puts a major release in every registered user's notifications, once per version in every
     * environment, local included: the message reaches every user, so a repeated run must never
     * repeat it.
     *
     * @param array<string, mixed>      $githubRelease
     * @param array<string, mixed>|null $previousGithubRelease
     */
    private function notifyEveryoneOfMajorRelease(
        NotificationServiceInterface        $notificationService,
        ReleaseReportLogRepositoryInterface $releaseReportLogRepository,
        array                               $githubRelease,
        ?array                              $previousGithubRelease,
    ): void {
        // Without a previous release to compare against there is no telling whether this one is
        // major, and a wrong guess reaches every user
        if ($previousGithubRelease === null || !$this->isMajorUpgrade($githubRelease, $previousGithubRelease)) {
            return;
        }

        $tag = $githubRelease['tag_name'];

        if ($releaseReportLogRepository->hasReportedVersionOnPlatform($tag, self::PLATFORM_NOTIFICATION)) {
            $this->info('Not notifying users of the release; they were already notified!');

            return;
        }

        $notificationService->notifyEveryone(
            NotificationType::MajorRelease,
            ['version' => $tag],
            url: route('release.view', ['version' => $tag], false),
            dedupeKey: sprintf('major_release:%s', $tag),
        );

        $releaseReportLogRepository->create([
            'version'  => $tag,
            'platform' => self::PLATFORM_NOTIFICATION,
        ]);
    }

    /**
     * Published (non-draft, non-prerelease) GitHub Releases, newest first. Only the first page - good enough.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getGithubReleases(): array
    {
        /** @var Repo $githubRepoClient */
        // @phpstan-ignore staticMethod.notFound
        $githubRepoClient = GitHub::repo();

        $githubReleases = $githubRepoClient->releases()->all(
            config('keystoneguru.github_repository_owner'),
            config('keystoneguru.github_repository'),
        );

        return array_values(array_filter(
            $githubReleases,
            static fn(array $githubRelease) => !$githubRelease['draft'] && !$githubRelease['prerelease'],
        ));
    }

    /**
     * @param array<string, mixed>      $githubRelease
     * @param array<string, mixed>|null $previousGithubRelease
     *
     * @return array<int, array<string, mixed>>
     */
    private function getDiscordEmbeds(array $githubRelease, ?array $previousGithubRelease): array
    {
        // Discord shows an image in a description as its Markdown
        $body      = trim((string)preg_replace(self::IMAGE_PATTERN, '', (string)$githubRelease['body']));
        $imageUrls = $this->getImageUrls((string)$githubRelease['body']);
        // Only mention everyone for major upgrades
        if ($this->isMajorUpgrade($githubRelease, $previousGithubRelease)) {
            $body = sprintf("@everyone\n%s", $body);
        }

        $footer = trim(view('app.release.discord_footer', [
            'homeUrl'      => $this->publicRoute('home'),
            'changelogUrl' => sprintf(
                'https://github.com/%s/%s/releases',
                config('keystoneguru.github_repository_owner'),
                config('keystoneguru.github_repository'),
            ),
            'affixesUrl'  => $this->publicRoute('misc.affixes'),
            'newRouteUrl' => $this->publicRoute('dungeonroute.new'),
            'patreonUrl'  => 'https://www.patreon.com/keystoneguru',
        ])->render());
        $footerLength = mb_strlen($footer);

        // Subtract additional characters to account for the strings added below, to make sure the footer doesn't get cut into
        $bodyLength          = mb_strlen($body);
        $truncatedBody       = mb_substr($body, 0, self::DISCORD_EMBED_DESCRIPTION_LIMIT - 50 - $footerLength);
        $truncatedBodyLength = mb_strlen($truncatedBody);

        if ($bodyLength !== $truncatedBodyLength) {
            $description = sprintf("%s (%d more) \n\n %s", $truncatedBody, $bodyLength - $truncatedBodyLength, $footer);
        } else {
            $description = sprintf("%s\n\n%s", $truncatedBody, $footer);
        }

        $embeds = [
            [
                'color' => 14641434,
                // '#DF691A'
                'title'       => $this->getFormattedTitle($githubRelease),
                'description' => $description,
                'url'         => $githubRelease['html_url'],
                'timestamp'   => Carbon::now()->toIso8601String(),
                'footer'      => [
                    'icon_url' => ksgAssetImage('external/discord/footer_image.png'),
                    'text'     => 'Keystone.guru Discord Bot',
                ],
            ],
        ];

        foreach ($imageUrls as $index => $imageUrl) {
            $embeds[$index] = [
                ...($embeds[$index] ?? ['url' => $githubRelease['html_url']]),
                'image' => ['url' => $imageUrl],
            ];
        }

        return $embeds;
    }

    /**
     * @return list<string> The images that Discord can show, in the order of the text
     */
    private function getImageUrls(string $body): array
    {
        preg_match_all(self::IMAGE_PATTERN, $body, $matches);

        return array_slice(
            array_values(array_filter($matches[1], static fn(string $imageUrl): bool => str_starts_with($imageUrl, 'https://'))),
            0,
            self::DISCORD_EMBED_IMAGE_LIMIT,
        );
    }

    /** @param array<string, mixed> $githubRelease */
    private function getFormattedTitle(array $githubRelease): string
    {
        return sprintf(
            'Release %s (%s)',
            $githubRelease['tag_name'],
            Carbon::parse($githubRelease['published_at'])->format('Y/m/d'),
        );
    }

    /**
     * Checks if the release is a major upgrade over the previous version.
     *
     * @param array<string, mixed>      $githubRelease
     * @param array<string, mixed>|null $previousGithubRelease
     */
    private function isMajorUpgrade(array $githubRelease, ?array $previousGithubRelease): bool
    {
        if ($previousGithubRelease === null) {
            return true;
        }

        try {
            return Version::parse($previousGithubRelease['tag_name'])->getMajor() <
                Version::parse($githubRelease['tag_name'])->getMajor();
        } catch (Exception) {
            return false;
        }
    }

    /** @param array<string, mixed> $params */
    private function publicRoute(string $name, array $params = [], string $host = 'https://keystone.guru'): string
    {
        return rtrim($host, '/') . route($name, $params, false);
    }
}
