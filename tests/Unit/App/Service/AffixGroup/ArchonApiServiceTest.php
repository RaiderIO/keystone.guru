<?php

namespace Tests\Unit\App\Service\AffixGroup;

use App\Service\AffixGroup\ArchonApiService;
use App\Service\AffixGroup\Exceptions\InvalidResponseException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCases\PublicTestCase;

#[Group('AffixGroupEaseTier')]
final class ArchonApiServiceTest extends PublicTestCase
{
    private const string URL = 'https://www.archon.gg/wow/tier-list/dps-rankings/mythic-plus/10/all-dungeons/this-week/data.json';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    #[Test]
    public function getDungeonEaseTierListOverall_givenTierList_returnsItDecoded(): void
    {
        // Arrange
        Http::fake([self::URL => Http::response('{"encounterTierList":{"label":"Overall"}}')]);

        // Act
        $tierList = new ArchonApiService()->getDungeonEaseTierListOverall();

        // Assert
        $this->assertSame(['encounterTierList' => ['label' => 'Overall']], $tierList);
    }

    #[Test]
    public function getDungeonEaseTierListOverall_givenErrorPage_throwsInvalidResponseException(): void
    {
        // Arrange
        Http::fake([self::URL => Http::response('<html>Forbidden</html>', 403)]);

        // Assert
        $this->expectExceptionObject(new InvalidResponseException('<html>Forbidden</html>'));

        // Act
        new ArchonApiService()->getDungeonEaseTierListOverall();
    }

    #[Test]
    public function getDungeonEaseTierListOverall_givenTimedOutRequest_throwsRuntimeException(): void
    {
        // Arrange
        Http::fake([self::URL => Http::failedConnection('cURL error 28: Operation timed out')]);

        // Assert
        $this->expectExceptionObject(new RuntimeException(sprintf('Unable to fetch %s', self::URL)));

        // Act
        new ArchonApiService()->getDungeonEaseTierListOverall();
    }
}
