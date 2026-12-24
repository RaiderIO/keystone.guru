<?php

namespace Tests\Fixtures;

use App\Service\Traits\SendsHttpRequests;

/**
 * A minimal public host for the trait, to test it without one of its consuming services.
 */
class SendsHttpRequestsConsumer
{
    use SendsHttpRequests {
        http as public;
        httpGet as public;
        httpSaveToFile as public;
    }
}
