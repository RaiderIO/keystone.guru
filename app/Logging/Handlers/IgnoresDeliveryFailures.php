<?php

namespace App\Logging\Handlers;

use Illuminate\Log\Logger;

/**
 * Log channel tap that keeps a record Discord did not accept from failing the code that logged it
 * - see {@see IgnoresDeliveryFailuresHandler}.
 */
class IgnoresDeliveryFailures
{
    /**
     * Customize the given logger instance.
     */
    public function __invoke(Logger $logger): void
    {
        $handlers = [];
        foreach ($logger->getHandlers() as $handler) {
            $handlers[] = new IgnoresDeliveryFailuresHandler($handler);
        }

        $logger->setHandlers($handlers);
    }
}
