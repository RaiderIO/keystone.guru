<?php

namespace App\Service\Aws\Dtos;

/**
 * The latest daily S3 storage metrics of a bucket. A metric is null when CloudWatch has no recent data point for it.
 */
final readonly class S3BucketStorage
{
    public function __construct(
        public string $bucketName,
        public ?float $sizeBytes,
        public ?float $objectCount,
    ) {
    }
}
