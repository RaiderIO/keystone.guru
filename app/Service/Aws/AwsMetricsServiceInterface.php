<?php

namespace App\Service\Aws;

use App\Service\Aws\Dtos\EcsServiceTaskCount;
use App\Service\Aws\Dtos\S3BucketStorage;

interface AwsMetricsServiceInterface
{
    /**
     * The running and desired task count of every configured ECS service. Empty when the cluster or services are not
     * configured, or AWS refuses the read.
     *
     * @return list<EcsServiceTaskCount>
     */
    public function getEcsServiceTaskCounts(): array;

    /**
     * The user uploads bucket's latest daily size and object count from CloudWatch. Null when the bucket is not
     * configured, AWS refuses the read or CloudWatch has no recent data point.
     */
    public function getUserUploadsStorage(): ?S3BucketStorage;
}
