<?php

namespace Tests\Unit\App\Service\CombatLog\Exceptions;

use App\Service\CombatLog\Exceptions\CombatLogSegmentDownloadFailedException;
use App\Service\Traits\Dtos\CurlDownloadResult;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('CombatLog')]
final class CombatLogSegmentDownloadFailedExceptionTest extends PublicTestCase
{
    #[Test]
    public function forSegment_givenS3Code_includesItInMessage(): void
    {
        // Arrange
        $downloadResult = new CurlDownloadResult(
            succeeded:       false,
            httpCode:        403,
            errorNumber:     CURLE_OK,
            errorMessage:    '',
            durationSeconds: 0.2,
            s3ErrorCode:     'AccessDenied',
            s3ErrorMessage:  'Access Denied',
        );

        // Act
        $exception = CombatLogSegmentDownloadFailedException::forSegment(1, 20512239, $downloadResult);

        // Assert
        $this->assertSame(
            'Failed to download segment 1 for run 20512239 (http=403, curl=0, s3=AccessDenied)',
            $exception->getMessage(),
        );
    }

    #[Test]
    public function forSegment_givenNoS3Code_reportsUnknown(): void
    {
        // Arrange
        $downloadResult = new CurlDownloadResult(
            succeeded:       false,
            httpCode:        403,
            errorNumber:     CURLE_OK,
            errorMessage:    '',
            durationSeconds: 0.2,
        );

        // Act
        $exception = CombatLogSegmentDownloadFailedException::forSegment(1, 20512239, $downloadResult);

        // Assert
        $this->assertSame(
            'Failed to download segment 1 for run 20512239 (http=403, curl=0, s3=unknown)',
            $exception->getMessage(),
        );
    }
}
