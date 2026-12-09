<?php

namespace Tests\Unit\App\Logic\MDT;

use App\Logic\MDT\Exception\ImportWarning;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('MDT')]
final class ImportWarningTest extends TestCase
{
    #[Test]
    public function toArray_givenCategoryMessageAndData_returnsAllThree(): void
    {
        // Arrange
        $warning = new ImportWarning('Pull 3', 'Unable to find enemy', ['details' => 'npc 1234', 'critical' => true]);

        // Act
        $result = $warning->toArray();

        // Assert
        $this->assertSame([
            'category' => 'Pull 3',
            'message'  => 'Unable to find enemy',
            'data'     => ['details' => 'npc 1234', 'critical' => true],
        ], $result);
    }

    #[Test]
    public function toArray_givenNoData_returnsEmptyData(): void
    {
        // Arrange
        $warning = new ImportWarning('General', 'Something odd');

        // Act
        $result = $warning->toArray();

        // Assert
        $this->assertSame(['category' => 'General', 'message' => 'Something odd', 'data' => []], $result);
    }

    #[Test]
    public function getData_givenData_returnsIt(): void
    {
        // Arrange
        $warning = new ImportWarning('Pull 1', 'Message', ['details' => 'x']);

        // Act
        $result = $warning->getData();

        // Assert
        $this->assertSame(['details' => 'x'], $result);
    }

    #[Test]
    public function getData_givenNoData_returnsEmptyArray(): void
    {
        // Arrange
        $warning = new ImportWarning('Pull 1', 'Message');

        // Act
        $result = $warning->getData();

        // Assert
        $this->assertSame([], $result);
    }
}
