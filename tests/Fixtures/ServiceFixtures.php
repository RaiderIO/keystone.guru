<?php

namespace Tests\Fixtures;

use App\Models\Season;
use App\Repositories\Interfaces\SeasonRepositoryInterface;
use App\Repositories\Interfaces\SpellRepositoryInterface;
use App\Service\AffixGroup\AffixGroupEaseTierService;
use App\Service\AffixGroup\AffixGroupEaseTierServiceInterface;
use App\Service\AffixGroup\Logging\AffixGroupEaseTierServiceLoggingInterface;
use App\Service\Cache\CacheService;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Cache\Logging\CacheServiceLoggingInterface;
use App\Service\Cache\Redis\RedisServiceInterface;
use App\Service\Cloudflare\CloudflareService;
use App\Service\Cloudflare\Logging\CloudflareServiceLoggingInterface;
use App\Service\CombatLog\CombatLogService;
use App\Service\CombatLog\CombatLogServiceInterface;
use App\Service\CombatLog\Logging\CombatLogDungeonRouteServiceLoggingInterface;
use App\Service\CombatLog\Logging\CombatLogServiceLoggingInterface;
use App\Service\CombatLog\ResultEventDungeonRouteService;
use App\Service\CombatLog\ResultEventDungeonRouteServiceInterface;
use App\Service\CombatLogEvent\CombatLogEventService;
use App\Service\CombatLogEvent\Logging\CombatLogEventServiceLoggingInterface;
use App\Service\Coordinates\CoordinatesService;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\DungeonRoute\DungeonRouteSaveService;
use App\Service\DungeonRoute\Logging\DungeonRouteSaveServiceLoggingInterface;
use App\Service\DungeonRoute\ThumbnailServiceInterface;
use App\Service\Expansion\ExpansionService;
use App\Service\Expansion\ExpansionServiceInterface;
use App\Service\Metric\MetricService;
use App\Service\Request\ApiRequestService;
use App\Service\Request\ApiRequestServiceInterface;
use App\Service\Season\SeasonAffixGroupService;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonService;
use App\Service\Season\SeasonServiceInterface;
use App\Service\Spell\Logging\SpellServiceLoggingInterface;
use App\Service\Spell\SpellService;
use App\Service\View\ViewService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use Tests\TestCases\PublicTestCase;

class ServiceFixtures
{
    /**
     * @throws Exception
     */
    /**
     * @param  list<non-empty-string> $methodsToMock
     * @throws Exception
     */
    public static function getAffixGroupEaseTierServiceMock(
        PublicTestCase                             $testCase,
        ?SeasonServiceInterface                    $seasonService = null,
        ?AffixGroupEaseTierServiceLoggingInterface $log = null,
        array                                      $methodsToMock = [],
        ?SeasonAffixGroupServiceInterface          $seasonAffixGroupService = null,
    ): MockObject&AffixGroupEaseTierServiceInterface {
        return $testCase
            ->getMockBuilderPublic(AffixGroupEaseTierService::class)
            ->onlyMethods($methodsToMock)
            ->setConstructorArgs(self::affixGroupEaseTierServiceConstructorArgs($testCase, $seasonService, $log, $seasonAffixGroupService))
            ->getMock();
    }

    /**
     * @param  list<non-empty-string> $methodsToMock
     * @throws Exception
     */
    public static function getAffixGroupEaseTierServiceStub(
        PublicTestCase                             $testCase,
        ?SeasonServiceInterface                    $seasonService = null,
        ?AffixGroupEaseTierServiceLoggingInterface $log = null,
        array                                      $methodsToMock = [],
        ?SeasonAffixGroupServiceInterface          $seasonAffixGroupService = null,
    ): Stub&AffixGroupEaseTierServiceInterface {
        return $testCase
            ->getStubBuilderPublic(AffixGroupEaseTierService::class)
            ->onlyMethods($methodsToMock)
            ->setConstructorArgs(self::affixGroupEaseTierServiceConstructorArgs($testCase, $seasonService, $log, $seasonAffixGroupService))
            ->getStub();
    }

    /**
     * @throws Exception
     */
    /**
     * @param  list<non-empty-string> $methodsToMock
     * @throws Exception
     */
    public static function getViewServiceMock(
        PublicTestCase                      $testCase,
        ?CacheServiceInterface              $cacheService = null,
        ?ExpansionServiceInterface          $expansionService = null,
        ?AffixGroupEaseTierServiceInterface $easeTierService = null,
        array                               $methodsToMock = [],
        ?SeasonAffixGroupServiceInterface   $seasonAffixGroupService = null,
        ?ApiRequestServiceInterface         $apiRequestService = null,
        ?SeasonServiceInterface             $seasonService = null,
    ): Stub&ViewService {
        return $testCase
            ->getStubBuilderPublic(ViewService::class)
            ->onlyMethods($methodsToMock)
            ->setConstructorArgs([
                $cacheService ?? self::getCacheServiceStub($testCase),
                $expansionService ?? self::getExpansionServiceMock($testCase),
                $seasonService ?? self::getSeasonServiceMock($testCase),
                $seasonAffixGroupService ?? self::getSeasonAffixGroupServiceMock($testCase),
                $easeTierService ?? self::getAffixGroupEaseTierServiceStub($testCase),
                $apiRequestService ?? new ApiRequestService(),
            ])
            ->getStub();
    }

    /**
     * @param  list<non-empty-string> $methodsToMock
     * @throws Exception
     */
    public static function getCombatLogServiceMock(
        PublicTestCase                   $testCase,
        CombatLogServiceLoggingInterface $log,
        array                            $methodsToMock = [],
    ): MockObject&CombatLogServiceInterface {
        return $testCase
            ->getMockBuilderPublic(CombatLogService::class)
            ->setConstructorArgs([
                $log,
            ])
            ->onlyMethods($methodsToMock)
            ->getMock();
    }

    /**
     * @param  list<non-empty-string> $methodsToMock
     * @throws Exception
     */
    public static function getResultEventDungeonRouteServiceMock(
        PublicTestCase                               $testCase,
        CombatLogService                             $combatLogService,
        CombatLogDungeonRouteServiceLoggingInterface $log,
        array                                        $methodsToMock = [],
    ): MockObject&ResultEventDungeonRouteServiceInterface {
        return $testCase
            ->getMockBuilderPublic(ResultEventDungeonRouteService::class)
            ->setConstructorArgs([
                $combatLogService,
                $log,
            ])
            ->onlyMethods($methodsToMock)
            ->getMock();
    }

    /**
     * @param  list<non-empty-string> $methodsToMock
     * @throws Exception
     */
    public static function getExpansionServiceMock(
        PublicTestCase $testCase,
        array          $methodsToMock = [],
    ): Stub&ExpansionServiceInterface {
        return $testCase->getStubBuilderPublic(ExpansionService::class)
            ->onlyMethods($methodsToMock)
            ->getStub();
    }

    /**
     * @param  list<non-empty-string>       $methodsToMock
     * @param  Collection<int, Season>|null $seasons
     * @throws Exception
     */
    public static function getSeasonServiceMock(
        PublicTestCase             $testCase,
        ?SeasonRepositoryInterface $seasonRepository = null,
        array                      $methodsToMock = [],
        ?Collection                $seasons = null,
    ): Stub&SeasonServiceInterface {
        $methodsToMock[]          = 'getSeasons';
        $seasonServiceMockBuilder = $testCase
            ->getStubBuilderPublic(SeasonService::class)
            ->setConstructorArgs([
                self::getExpansionServiceMock($testCase),
                $seasonRepository ?? $testCase->createStubPublic(SeasonRepositoryInterface::class),
            ])
            ->onlyMethods($methodsToMock);

        $seasonServiceMock = $seasonServiceMockBuilder->getStub();
        $seasonServiceMock->method('getSeasons')
            ->willReturn($seasons ?? collect([
                new Season([
                    'start'             => Carbon::now()->subYear(),
                    'affix_group_count' => 12,
                ]),
            ]));

        return $seasonServiceMock;
    }

    /**
     * @throws Exception
     */
    /**
     * @param  list<non-empty-string> $methodsToMock
     * @throws Exception
     */
    public static function getSeasonAffixGroupServiceMock(
        PublicTestCase          $testCase,
        ?SeasonServiceInterface $seasonService = null,
        array                   $methodsToMock = [],
    ): Stub&SeasonAffixGroupServiceInterface {
        return $testCase
            ->getStubBuilderPublic(SeasonAffixGroupService::class)
            ->setConstructorArgs([
                $seasonService ?? self::getSeasonServiceMock($testCase),
            ])
            ->onlyMethods($methodsToMock)
            ->getStub();
    }

    /**
     * @param  list<non-empty-string> $methodsToMock
     * @throws Exception
     */
    public static function getCoordinatesServiceMock(
        PublicTestCase $testCase,
        array          $methodsToMock = [],
    ): Stub&CoordinatesServiceInterface {
        return $testCase
            ->getStubBuilderPublic(CoordinatesService::class)
            ->onlyMethods($methodsToMock)
            ->getStub();
    }

    /**
     * @throws Exception
     */
    /**
     * @param  list<non-empty-string> $methodsToMock
     * @throws Exception
     */
    public static function getMetricServiceMock(
        PublicTestCase         $testCase,
        array                  $methodsToMock = [],
        ?CacheServiceInterface $cacheService = null,
    ): Stub&MetricService {
        return $testCase
            ->getStubBuilderPublic(MetricService::class)
            ->onlyMethods($methodsToMock)
            ->setConstructorArgs([
                $cacheService ?? self::getCacheServiceStub($testCase),
            ])
            ->getStub();
    }

    /**
     * @throws Exception
     */
    /**
     * @param  list<non-empty-string> $methodsToMock
     * @throws Exception
     */
    public static function getSpellServiceMock(
        PublicTestCase                $testCase,
        array                         $methodsToMock = [],
        ?SpellRepositoryInterface     $spellRepository = null,
        ?SpellServiceLoggingInterface $log = null,
    ): MockObject&SpellService {
        return $testCase
            ->getMockBuilderPublic(SpellService::class)
            ->onlyMethods($methodsToMock)
            ->setConstructorArgs(self::spellServiceConstructorArgs($testCase, $spellRepository, $log))
            ->getMock();
    }

    /**
     * @param  list<non-empty-string> $methodsToMock
     * @throws Exception
     */
    public static function getSpellServiceStub(
        PublicTestCase                $testCase,
        array                         $methodsToMock = [],
        ?SpellRepositoryInterface     $spellRepository = null,
        ?SpellServiceLoggingInterface $log = null,
    ): Stub&SpellService {
        return $testCase
            ->getStubBuilderPublic(SpellService::class)
            ->onlyMethods($methodsToMock)
            ->setConstructorArgs(self::spellServiceConstructorArgs($testCase, $spellRepository, $log))
            ->getStub();
    }

    /**
     * @throws Exception
     */
    /**
     * @param  list<non-empty-string> $methodsToMock
     * @throws Exception
     */
    public static function getCombatLogEventServiceMock(
        PublicTestCase                         $testCase,
        array                                  $methodsToMock = [],
        ?CoordinatesServiceInterface           $coordinatesService = null,
        ?CombatLogEventServiceLoggingInterface $log = null,
        ?SeasonServiceInterface                $seasonService = null,
    ): Stub&CombatLogEventService {
        return $testCase
            ->getStubBuilderPublic(CombatLogEventService::class)
            ->onlyMethods($methodsToMock)
            ->setConstructorArgs([
                $coordinatesService ?? ServiceFixtures::getCoordinatesServiceMock($testCase),
                $log ?? LoggingFixtures::createCombatLogEventServiceLogging($testCase),
                $seasonService ?? self::getSeasonServiceMock($testCase),
            ])
            ->getStub();
    }

    /**
     * @param  list<non-empty-string> $methodsToMock
     * @throws Exception
     */
    public static function createRedisService(
        PublicTestCase $testCase,
        array          $methodsToMock = [],
    ): Stub&RedisServiceInterface {
        return $testCase
            ->getStubBuilderPublic(RedisServiceInterface::class)
            ->onlyMethods($methodsToMock)
            ->setConstructorArgs([
            ])
            ->getStub();
    }

    /**
     * @throws Exception
     */
    /**
     * @param  list<non-empty-string> $methodsToMock
     * @throws Exception
     */
    public static function getCacheServiceMock(
        PublicTestCase                $testCase,
        array                         $methodsToMock = [],
        ?RedisServiceInterface        $redisService = null,
        ?CacheServiceLoggingInterface $log = null,
    ): MockObject&CacheService {
        return $testCase
            ->getMockBuilderPublic(CacheService::class)
            ->onlyMethods($methodsToMock)
            ->setConstructorArgs(self::cacheServiceConstructorArgs($testCase, $redisService, $log))
            ->getMock();
    }

    /**
     * @param  list<non-empty-string> $methodsToMock
     * @throws Exception
     */
    public static function getCacheServiceStub(
        PublicTestCase                $testCase,
        array                         $methodsToMock = [],
        ?RedisServiceInterface        $redisService = null,
        ?CacheServiceLoggingInterface $log = null,
    ): Stub&CacheService {
        return $testCase
            ->getStubBuilderPublic(CacheService::class)
            ->onlyMethods($methodsToMock)
            ->setConstructorArgs(self::cacheServiceConstructorArgs($testCase, $redisService, $log))
            ->getStub();
    }

    /**
     * @param  list<non-empty-string> $methodsToMock
     * @throws Exception
     */
    public static function getDungeonRouteSaveService(
        PublicTestCase                           $testCase,
        ?SeasonServiceInterface                  $seasonService = null,
        ?ThumbnailServiceInterface               $thumbnailService = null,
        ?DungeonRouteSaveServiceLoggingInterface $log = null,
        array                                    $methodsToMock = [],
    ): MockObject&DungeonRouteSaveService {
        return $testCase
            ->getMockBuilderPublic(DungeonRouteSaveService::class)
            ->setConstructorArgs([
                $seasonService ?? $testCase->createMockPublic(SeasonServiceInterface::class),
                $thumbnailService ?? $testCase->createMockPublic(ThumbnailServiceInterface::class),
                $log ?? LoggingFixtures::createDungeonRouteSaveServiceLogging($testCase),
            ])
            ->onlyMethods($methodsToMock)
            ->getMock();
    }

    /**
     * @throws Exception
     */
    /**
     * @param  list<non-empty-string> $methodsToMock
     * @throws Exception
     */
    public static function getCloudflareServiceMock(
        PublicTestCase                     $testCase,
        array                              $methodsToMock = [],
        ?CacheServiceInterface             $cacheService = null,
        ?CloudflareServiceLoggingInterface $log = null,
    ): MockObject&CloudflareService {
        return $testCase
            ->getMockBuilderPublic(CloudflareService::class)
            ->onlyMethods($methodsToMock)
            ->setConstructorArgs(self::cloudflareServiceConstructorArgs($testCase, $cacheService, $log))
            ->getMock();
    }

    /**
     * @param  list<non-empty-string> $methodsToMock
     * @throws Exception
     */
    public static function getCloudflareServiceStub(
        PublicTestCase                     $testCase,
        array                              $methodsToMock = [],
        ?CacheServiceInterface             $cacheService = null,
        ?CloudflareServiceLoggingInterface $log = null,
    ): Stub&CloudflareService {
        return $testCase
            ->getStubBuilderPublic(CloudflareService::class)
            ->onlyMethods($methodsToMock)
            ->setConstructorArgs(self::cloudflareServiceConstructorArgs($testCase, $cacheService, $log))
            ->getStub();
    }

    /**
     * @return list<mixed>
     * @throws Exception
     */
    private static function affixGroupEaseTierServiceConstructorArgs(
        PublicTestCase                             $testCase,
        ?SeasonServiceInterface                    $seasonService,
        ?AffixGroupEaseTierServiceLoggingInterface $log,
        ?SeasonAffixGroupServiceInterface          $seasonAffixGroupService,
    ): array {
        return [
            $seasonService ?? self::getSeasonServiceMock($testCase),
            $seasonAffixGroupService ?? self::getSeasonAffixGroupServiceMock($testCase),
            $log ?? LoggingFixtures::createAffixGroupEaseTierServiceLogging($testCase),
        ];
    }

    /**
     * @return list<mixed>
     * @throws Exception
     */
    private static function spellServiceConstructorArgs(
        PublicTestCase                $testCase,
        ?SpellRepositoryInterface     $spellRepository,
        ?SpellServiceLoggingInterface $log,
    ): array {
        return [
            $spellRepository ?? RepositoryFixtures::getSpellRepositoryMock($testCase),
            $log ?? LoggingFixtures::createSpellServiceLogging($testCase),
        ];
    }

    /**
     * @return list<mixed>
     * @throws Exception
     */
    private static function cacheServiceConstructorArgs(
        PublicTestCase                $testCase,
        ?RedisServiceInterface        $redisService,
        ?CacheServiceLoggingInterface $log,
    ): array {
        return [
            $redisService ?? ServiceFixtures::createRedisService($testCase),
            $log ?? LoggingFixtures::createCacheServiceLogging($testCase),
        ];
    }

    /**
     * @return list<mixed>
     * @throws Exception
     */
    private static function cloudflareServiceConstructorArgs(
        PublicTestCase                     $testCase,
        ?CacheServiceInterface             $cacheService,
        ?CloudflareServiceLoggingInterface $log,
    ): array {
        return [
            $cacheService ?? ServiceFixtures::getCacheServiceStub($testCase),
            $log ?? $testCase->createStubPublic(CloudflareServiceLoggingInterface::class),
        ];
    }
}
