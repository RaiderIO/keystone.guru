<?php

namespace Tests\Feature\App\Service\View;

use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Service\Expansion\ExpansionServiceInterface;
use App\Service\View\ViewServiceInterface;
use ArrayObject;
use Illuminate\Cache\Events\CacheEvent;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Cache\Events\RetrievingKey;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\ServiceFixtures;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('ViewService')]
#[Group('ViewServiceCachedGlobal')]
#[Group(Tier::FULL)]
final class ViewServiceCachedGlobalTest extends PublicTestCase
{
    /**
     * No next season is revealed for most of the year, so a null that never caches would be recomputed
     * on every page view.
     */
    #[Test]
    public function getNextSeasonForRegion_givenNoNextSeason_computesItOnceAcrossRequests(): void
    {
        // Arrange
        Cache::store('tmp_file')->flush();

        $region           = GameServerRegion::getUserOrDefaultRegion(null);
        $expansionService = $this->createMockPublic(ExpansionServiceInterface::class);
        $expansionService->method('getCurrentExpansion')
            ->willReturn(Expansion::findOrFail(Expansion::ALL[Expansion::EXPANSION_SHADOWLANDS]));
        $expansionService->method('getNextExpansion')->willReturn(null);
        $expansionService->expects($this->once())->method('getNextSeason')->willReturn(null);

        try {
            // Act
            $firstRequest = ServiceFixtures::getViewServiceMock($this, expansionService: $expansionService)
                ->getNextSeasonForRegion($region);
            $secondRequest = ServiceFixtures::getViewServiceMock($this, expansionService: $expansionService)
                ->getNextSeasonForRegion($region);

            // Assert
            $this->assertNull($firstRequest);
            $this->assertNull($secondRequest);
        } finally {
            Cache::store('tmp_file')->flush();
        }
    }

    #[Test]
    public function getCurrentExpansionForRegion_givenACachedExpansion_returnsItInALaterRequest(): void
    {
        // Arrange
        Cache::store('tmp_file')->flush();

        $region           = GameServerRegion::getUserOrDefaultRegion(null);
        $expansion        = Expansion::findOrFail(Expansion::ALL[Expansion::EXPANSION_SHADOWLANDS]);
        $expansionService = $this->createMockPublic(ExpansionServiceInterface::class);
        $expansionService->expects($this->once())->method('getCurrentExpansion')->willReturn($expansion);

        try {
            // Act
            ServiceFixtures::getViewServiceMock($this, expansionService: $expansionService)
                ->getCurrentExpansionForRegion($region);
            $result = ServiceFixtures::getViewServiceMock($this, expansionService: $expansionService)
                ->getCurrentExpansionForRegion($region);

            // Assert
            $this->assertSame($expansion->id, $result->id);
        } finally {
            Cache::store('tmp_file')->flush();
        }
    }

    /**
     * The affix values of a region are all derived from its expansions data, a value of about 2 MB. Reading that back
     * from disk for each of them takes half of the time `keystoneguru:view cache` needs for a region.
     */
    #[Test]
    public function getGameServerRegionViewVariables_givenValuesDerivedFromTheExpansionsData_readsTheExpansionsDataOnce(): void
    {
        // Arrange
        Cache::store('tmp_file')->flush();

        $region = GameServerRegion::getUserOrDefaultRegion(null);
        $reads  = $this->recordCacheKeys(RetrievingKey::class);

        try {
            // Act
            app(ViewServiceInterface::class)->getGameServerRegionViewVariables($region, false);

            // Assert
            $this->assertSame(1, $this->countLocalKey($reads, sprintf('expansions_data:%s', $region->key)));
        } finally {
            Cache::store('tmp_file')->flush();
        }
    }

    #[Test]
    public function getGameServerRegionViewVariables_givenAValueReadBeforeTheRefresh_writesItAgain(): void
    {
        // Arrange
        Cache::store('tmp_file')->flush();

        $region      = GameServerRegion::getUserOrDefaultRegion(null);
        $viewService = app(ViewServiceInterface::class);

        try {
            $viewService->getCurrentExpansionForRegion($region);
            Cache::store('tmp_file')->flush();
            $writes = $this->recordCacheKeys(KeyWritten::class);

            // Act
            $viewService->getGameServerRegionViewVariables($region, false);

            // Assert
            $this->assertSame(1, $this->countLocalKey($writes, sprintf('current_expansion:%s', $region->key)));
        } finally {
            Cache::store('tmp_file')->flush();
        }
    }

    /**
     * @param  class-string<CacheEvent> $event
     * @return ArrayObject<int, string>
     */
    private function recordCacheKeys(string $event): ArrayObject
    {
        $keys = new ArrayObject();
        Event::listen($event, static fn(CacheEvent $cacheEvent) => $keys->append($cacheEvent->key));

        return $keys;
    }

    /**
     * @param ArrayObject<int, string> $keys
     */
    private function countLocalKey(ArrayObject $keys, string $name): int
    {
        return count(array_filter(
            $keys->getArrayCopy(),
            static fn(string $key): bool => str_starts_with($key, 'local:') && str_ends_with($key, sprintf(':%s:boxed', $name)),
        ));
    }
}
