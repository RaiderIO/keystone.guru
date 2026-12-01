<?php

namespace Tests\Unit\PHPStan\Rules\Data;

use PHPUnit\Framework\MockObject\MockObject;
use Tests\Unit\App\Logging\TestableEventLoggingInterface;

function logEventCalls(
    TestableEventLoggingInterface            $log,
    ?TestableEventLoggingInterface           $nullableLog,
    MockObject&TestableEventLoggingInterface $mockLog,
): void {
    $log->somethingWarned(itemId: 1);
    $log->somethingBroke(itemId: 1, exceptionClass: 'RuntimeException');
    $log->jobEnd();
    $log->addContext('key', ['a' => 1]);
    $log->__call('somethingWarned', ['itemId' => 1]);
    $mockLog->method('__call');

    $log->somethingWarned(1);
    $log->somethingBroke(itemId: 1, exceptionClass: 'RuntimeException');
    $log->somethingBroke(1, exceptionClass: 'RuntimeException');
    $nullableLog?->somethingWarned(1);
    $log->somethingWarned(...[1]);
}
