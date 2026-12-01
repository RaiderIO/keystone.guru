<?php

namespace Tests\Unit\App\Models\Trait;

use App\Models\Traits\BitMasks;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BitMasksTest extends TestCase
{
    use BitMasks;

    #[Test]
    #[Group('BitMasks')]
    public function testBitMaskAdd(): void
    {
        $this->assertEquals(6, $this->bitMaskAdd(4, 2));  // 4 | 2 = 6
        $this->assertEquals(5, $this->bitMaskAdd(5, 0));  // 5 | 0 = 5
    }

    #[Test]
    #[Group('BitMasks')]
    public function testBitMaskRemove(): void
    {
        $this->assertEquals(4, $this->bitMaskRemove(6, 2)); // 6 & ~2 = 4
        $this->assertEquals(1, $this->bitMaskRemove(3, 2)); // 3 & ~2 = 1
    }

    #[Test]
    #[Group('BitMasks')]
    public function testBitMaskHasValue(): void
    {
        $this->assertTrue($this->bitMaskHasValue(6, 2));   // 6 & 2 > 0
        $this->assertFalse($this->bitMaskHasValue(4, 2));  // 4 & 2 == 0
        $this->assertTrue($this->bitMaskHasValue(7, 1));   // 7 & 1 > 0
    }
}
