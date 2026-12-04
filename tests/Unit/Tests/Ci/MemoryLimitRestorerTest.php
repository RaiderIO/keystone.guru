<?php

namespace Tests\Unit\Tests\Ci;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Ci\MemoryLimitRestorer;

#[Group('TestImpactMap')]
class MemoryLimitRestorerTest extends TestCase
{
    #[Test]
    public function restore_givenLimitLoweredByATest_returnsTheOriginalLimit(): void
    {
        // Arrange
        $original = (string)ini_get('memory_limit');
        $restorer = new MemoryLimitRestorer('6G');

        try {
            ini_set('memory_limit', '2G');

            // Act
            $restorer->restore();

            // Assert
            $this->assertSame('6G', ini_get('memory_limit'));
        } finally {
            ini_set('memory_limit', $original);
        }
    }
}
