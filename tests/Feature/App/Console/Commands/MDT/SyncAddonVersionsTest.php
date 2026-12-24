<?php

namespace Tests\Feature\App\Console\Commands\MDT;

use App\Models\MDTAddonVersion;
use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Guards that mdt:syncaddonversions --refresh authenticates its GitHub calls when a token is configured.
 * Unauthenticated requests are rate limited per IP, so a shared dev/CI egress address makes the refresh
 * fail with a HTTP 403 that reads like a permissions problem instead of a rate limit.
 */
#[Group('MDT')]
#[Group('MDTAddonVersion')]
#[Group(Tier::FULL)]
final class SyncAddonVersionsTest extends PublicTestCase
{
    private const DATA_PATH = 'data/mdt/addon_versions.json';

    #[Test]
    public function refresh_givenConfiguredToken_sendsAuthorizationHeader(): void
    {
        // Arrange
        config(['github.connections.main.token' => 'test-token']);
        $this->fakeSingleReleasePage();

        $this->runRefreshWithoutSideEffects();

        // Assert
        Http::assertSent(static fn(Request $request) => $request->hasHeader('Authorization', 'Bearer test-token'));
    }

    #[Test]
    public function refresh_givenNoConfiguredToken_sendsNoAuthorizationHeader(): void
    {
        // Arrange
        config(['github.connections.main.token' => null]);
        $this->fakeSingleReleasePage();

        $this->runRefreshWithoutSideEffects();

        // Assert
        Http::assertSent(static fn(Request $request) => !$request->hasHeader('Authorization'));
    }

    #[Test]
    public function refresh_givenTwoTagsOfTheSameAddonVersion_writesTheEarliestReleaseDate(): void
    {
        // Arrange - both tags collapse to addonVersion 622
        $this->fakeReleasePages([
            ['tag_name' => 'v6.2.2', 'published_at' => '2026-08-10T12:00:00Z'],
            ['tag_name' => '6.2.2', 'published_at' => '2026-08-14T00:01:50Z'],
            ['tag_name' => '6.2.3', 'published_at' => null],
        ]);

        $this->runRefreshWithoutSideEffects(function (): void {
            // Assert
            $this->assertSame(
                ['622' => '2026-08-10T12:00:00Z'],
                json_decode(File::get(database_path(self::DATA_PATH)), true),
            );
            $this->assertSame(
                '2026-08-10 12:00:00',
                MDTAddonVersion::query()->where('addon_version', 622)->firstOrFail()->getRawOriginal('released_at'),
            );
        });
    }

    #[Test]
    public function refresh_givenAFailingGitHubRequest_leavesTheMapUntouched(): void
    {
        // Arrange
        $originalJson = File::get(database_path(self::DATA_PATH));
        Http::fake([
            'api.github.com/repos/nnoggie/MythicDungeonTools/releases*' => Http::response(['message' => 'rate limited'], 403),
        ]);

        $this->runRefreshWithoutSideEffects(function () use ($originalJson): void {
            // Assert
            $this->assertSame($originalJson, File::get(database_path(self::DATA_PATH)));
        }, 'GitHub request failed (page 1): HTTP 403');
    }

    /**
     * Fakes the GitHub releases endpoint with a single release, so the command has something to write.
     */
    private function fakeSingleReleasePage(): void
    {
        $this->fakeReleasePages([['tag_name' => '6.2.2', 'published_at' => '2026-08-14T00:01:50Z']]);
    }

    /**
     * Fakes the GitHub releases endpoint with one page holding $releases, followed by an empty page.
     *
     * @param array<int, array{tag_name: string, published_at: ?string}> $releases
     */
    private function fakeReleasePages(array $releases): void
    {
        $page = 0;

        Http::fake([
            'api.github.com/repos/nnoggie/MythicDungeonTools/releases*' => static function () use (&$page, $releases) {
                return Http::response(++$page === 1 ? $releases : []);
            },
        ]);
    }

    /**
     * Runs the refresh and undoes everything it wrote. --refresh rewrites the committed JSON, upserts
     * mdt_addon_versions and then sweeps every mapping_versions row with a NULL mdt_addon_version - all
     * against the persistent seeded database this suite shares, so none of it may survive the test.
     */
    private function runRefreshWithoutSideEffects(?Closure $assertBeforeUndoing = null, ?string $expectedOutput = null): void
    {
        $originalJson = File::get(database_path(self::DATA_PATH));
        DB::beginTransaction();

        try {
            // Act
            $pendingCommand = $this->artisan('mdt:syncaddonversions', ['--refresh' => true]);
            if ($expectedOutput !== null) {
                $pendingCommand->expectsOutputToContain($expectedOutput);
            }

            $pendingCommand->assertSuccessful()->run();

            if ($assertBeforeUndoing !== null) {
                $assertBeforeUndoing();
            }
        } finally {
            DB::rollBack();
            File::put(database_path(self::DATA_PATH), $originalJson);
        }
    }
}
