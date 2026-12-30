<?php

namespace Tests\Fixtures;

use App\Repositories\Database\AffixGroup\AffixGroupEaseTierPullRepository;
use App\Repositories\Database\AffixGroup\AffixGroupEaseTierRepository;
use App\Repositories\Database\AffixRepository;
use App\Repositories\Database\Metrics\MetricAggregationRepository;
use App\Repositories\Database\Metrics\MetricRepository;
use App\Repositories\Interfaces\ReleaseReportLogRepositoryInterface;
use App\Repositories\Interfaces\SeasonRepositoryInterface;
use PHPUnit\Framework\MockObject\MockObject;
use Tests\TestCases\PublicTestCase;

class RepositoryFixtures
{
    /**
     * @param list<non-empty-string> $methodsToMock
     */
    public static function getReleaseReportLogRepositoryMock(
        PublicTestCase $testCase,
        array          $methodsToMock = [],
    ): MockObject&ReleaseReportLogRepositoryInterface {
        $mockBuilder = $testCase->getMockBuilderPublic(ReleaseReportLogRepositoryInterface::class);

        if (!empty($methodsToMock)) {
            $mockBuilder->onlyMethods($methodsToMock);
        }

        return $mockBuilder->getMock();
    }

    /**
     * @param list<non-empty-string> $methodsToMock
     */
    public static function getSeasonRepositoryMock(
        PublicTestCase $testCase,
        array          $methodsToMock = [],
    ): MockObject&SeasonRepositoryInterface {
        $mockBuilder = $testCase->getMockBuilderPublic(SeasonRepositoryInterface::class);

        if (!empty($methodsToMock)) {
            $mockBuilder->onlyMethods($methodsToMock);
        }

        return $mockBuilder->getMock();
    }

    /**
     * In the order of AffixGroupEaseTierService's constructor.
     *
     * @return array{AffixRepository, AffixGroupEaseTierRepository, AffixGroupEaseTierPullRepository}
     */
    public static function createAffixGroupEaseTierServiceRepositories(): array
    {
        return [new AffixRepository(), new AffixGroupEaseTierRepository(), new AffixGroupEaseTierPullRepository()];
    }

    /**
     * In the order of MetricService's constructor.
     *
     * @return array{MetricRepository, MetricAggregationRepository}
     */
    public static function createMetricServiceRepositories(): array
    {
        return [new MetricRepository(), new MetricAggregationRepository()];
    }
}
