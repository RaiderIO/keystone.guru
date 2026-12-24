<?php

namespace Tests\Tier;

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;

final class LightHttpFactory extends Factory
{
    #[\Override]
    protected function newPendingRequest(): PendingRequest
    {
        return new LightPendingRequest($this, $this->globalMiddleware)->withOptions(value($this->globalOptions));
    }
}
