<?php

namespace Tests\Fixtures;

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
}
