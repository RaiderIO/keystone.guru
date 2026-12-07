<?php

namespace Tests\Fixtures;

use App\Logging\EventStructuredLoggingInterface;
use App\Service\AffixGroup\Logging\AffixGroupEaseTierServiceLoggingInterface;
use App\Service\Cache\Logging\CacheServiceLoggingInterface;
use App\Service\Cloudflare\Logging\CloudflareServiceLoggingInterface;
use App\Service\CombatLog\Logging\CombatLogDungeonRouteServiceLoggingInterface;
use App\Service\CombatLog\Logging\CombatLogPollingBandServiceLoggingInterface;
use App\Service\CombatLog\Logging\CombatLogServiceLoggingInterface;
use App\Service\CombatLogEvent\Logging\CombatLogEventServiceLoggingInterface;
use App\Service\DungeonRoute\Logging\DungeonRouteSaveServiceLoggingInterface;
use App\Service\Spell\Logging\SpellServiceLoggingInterface;
use Illuminate\Log\LogManager;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use Tests\TestCases\PublicTestCase;

class LoggingFixtures
{
    /**
     * @throws Exception
     */
    public static function createLogManager(
        PublicTestCase $testCase,
    ): MockObject&LogManager {
        $logManager = $testCase->createMockPublic(LogManager::class);
        $logManager->method('channel')->willReturnSelf();

        return $logManager;
    }

    /**
     * @throws Exception
     */
    public static function createLogManagerStub(
        PublicTestCase $testCase,
    ): Stub&LogManager {
        $logManager = $testCase->createStubPublic(LogManager::class);
        $logManager->method('channel')->willReturnSelf();

        return $logManager;
    }

    /**
     * Records the events logged on a mocked EventStructuredLogging interface; assert on the result after acting.
     */
    public static function recordEvents(Stub&EventStructuredLoggingInterface $log): LoggedEvents
    {
        return new LoggedEvents($log);
    }

    /**
     * @throws Exception
     */
    public static function createAffixGroupEaseTierServiceLogging(
        PublicTestCase $testCase,
    ): Stub&AffixGroupEaseTierServiceLoggingInterface {
        return $testCase->createStubPublic(AffixGroupEaseTierServiceLoggingInterface::class);
    }

    /**
     * @throws Exception
     */
    public static function createCombatLogServiceLogging(
        PublicTestCase $testCase,
    ): MockObject&CombatLogServiceLoggingInterface {
        return $testCase->createMockPublic(CombatLogServiceLoggingInterface::class);
    }

    /**
     * @throws Exception
     */
    public static function createCombatLogDungeonRouteServiceLogging(
        PublicTestCase $testCase,
    ): MockObject&CombatLogDungeonRouteServiceLoggingInterface {
        return $testCase->createMockPublic(CombatLogDungeonRouteServiceLoggingInterface::class);
    }

    /**
     * @throws Exception
     */
    public static function createCombatLogPollingBandServiceLogging(
        PublicTestCase $testCase,
    ): Stub&CombatLogPollingBandServiceLoggingInterface {
        return $testCase->createStubPublic(CombatLogPollingBandServiceLoggingInterface::class);
    }

    /**
     * @throws Exception
     */
    public static function createSpellServiceLogging(
        PublicTestCase $testCase,
    ): Stub&SpellServiceLoggingInterface {
        return $testCase->createStubPublic(SpellServiceLoggingInterface::class);
    }

    /**
     * @throws Exception
     */
    public static function createCombatLogEventServiceLogging(
        PublicTestCase $testCase,
    ): Stub&CombatLogEventServiceLoggingInterface {
        return $testCase->createStubPublic(CombatLogEventServiceLoggingInterface::class);
    }

    /**
     * @throws Exception
     */
    public static function createCloudflareServiceLogging(
        PublicTestCase $testCase,
    ): MockObject&CloudflareServiceLoggingInterface {
        return $testCase->createMockPublic(CloudflareServiceLoggingInterface::class);
    }

    /**
     * @throws Exception
     */
    public static function createCacheServiceLogging(
        PublicTestCase $testCase,
    ): Stub&CacheServiceLoggingInterface {
        return $testCase->createStubPublic(CacheServiceLoggingInterface::class);
    }

    /**
     * @throws Exception
     */
    public static function createDungeonRouteSaveServiceLogging(
        PublicTestCase $testCase,
    ): MockObject&DungeonRouteSaveServiceLoggingInterface {
        return $testCase->createMockPublic(DungeonRouteSaveServiceLoggingInterface::class);
    }
}
