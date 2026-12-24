<?php

namespace Tests\Feature\View\Common\General;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('View')]
#[Group('ConfidenceRing')]
#[Group(Tier::FULL)]
final class ConfidenceRingTest extends PublicTestCase
{
    #[Test]
    public function render_givenACountOfATotal_returnsARingFilledToTheRatio(): void
    {
        // Arrange
        $data = ['count' => 12, 'total' => 14, 'label' => 'seen in 12 of 14 runs'];

        // Act
        $html = view('common.general.confidencering', $data)->render();

        // Assert
        $this->assertStringContainsString('stroke-dasharray="86 100"', $html);
    }

    #[Test]
    public function render_givenALabel_returnsItAsTooltipAndScreenReaderText(): void
    {
        // Arrange
        $data = ['count' => 3, 'total' => 5, 'label' => 'seen in 3 of 5 runs'];

        // Act
        $html = view('common.general.confidencering', $data)->render();

        // Assert
        $this->assertStringContainsString('title="seen in 3 of 5 runs"', $html);
        $this->assertStringContainsString('<span class="visually-hidden">seen in 3 of 5 runs</span>', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
    }

    #[Test]
    public function render_givenAZeroTotal_returnsAnEmptyRing(): void
    {
        // Arrange
        $data = ['count' => 0, 'total' => 0, 'label' => 'seen in 0 of 0 runs'];

        // Act
        $html = view('common.general.confidencering', $data)->render();

        // Assert
        $this->assertStringContainsString('stroke-dasharray="0 100"', $html);
    }

    #[Test]
    #[DataProvider('bandProvider')]
    public function render_givenARatio_returnsItsConfidenceBand(int $count, int $total, string $expectedBand): void
    {
        // Arrange
        $data = ['count' => $count, 'total' => $total, 'label' => 'label'];

        // Act
        $html = view('common.general.confidencering', $data)->render();

        // Assert
        $this->assertStringContainsString(sprintf('confidence_ring--%s"', $expectedBand), $html);
    }

    /**
     * @return array<string, array{int, int, string}>
     */
    public static function bandProvider(): array
    {
        return [
            'all runs'       => [100, 100, 'high'],
            'exactly 80%'    => [8, 10, 'high'],
            'just under 80%' => [79, 100, 'medium'],
            'exactly 50%'    => [5, 10, 'medium'],
            'just under 50%' => [49, 100, 'low'],
            'a single run'   => [1, 20, 'low'],
        ];
    }
}
