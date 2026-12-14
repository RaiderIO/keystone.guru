<?php

namespace App\Service\Aws\Dtos;

final readonly class EcsServiceTaskCount
{
    public function __construct(
        public string $serviceName,
        public int    $runningCount,
        public int    $desiredCount,
    ) {
    }
}
