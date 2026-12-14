<?php

namespace Tests\Feature\Service\Aws;

use Aws\CloudWatch\CloudWatchClient;
use Aws\Ecs\EcsClient;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Telemetry')]
final class AwsClientBindingTest extends PublicTestCase
{
    #[Test]
    public function make_givenUploadsBucketInAnotherRegion_returnsCloudWatchClientInTheBucketRegion(): void
    {
        // Arrange
        config([
            'keystoneguru.telemetry.aws.region'        => 'us-east-1',
            'filesystems.disks.s3_user_uploads.region' => 'eu-west-1',
        ]);

        // Act
        $cloudWatchClient = app(CloudWatchClient::class);
        $ecsClient        = app(EcsClient::class);

        // Assert
        $this->assertSame('eu-west-1', $cloudWatchClient->getRegion());
        $this->assertSame('us-east-1', $ecsClient->getRegion());
    }

    #[Test]
    public function make_givenNoUploadsBucketRegion_returnsCloudWatchClientInTheTelemetryRegion(): void
    {
        // Arrange
        config([
            'keystoneguru.telemetry.aws.region'        => 'us-east-2',
            'filesystems.disks.s3_user_uploads.region' => null,
        ]);

        // Act
        $cloudWatchClient = app(CloudWatchClient::class);

        // Assert
        $this->assertSame('us-east-2', $cloudWatchClient->getRegion());
    }
}
