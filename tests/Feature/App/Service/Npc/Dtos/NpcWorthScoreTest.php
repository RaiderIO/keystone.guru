<?php

namespace Tests\Feature\App\Service\Npc\Dtos;

use App\Models\Npc\NpcWorthMetric;
use App\Service\Npc\Dtos\NpcWorthScore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('NpcWorth')]
final class NpcWorthScoreTest extends PublicTestCase
{
    #[Test]
    #[DataProvider('formattedScoreProvider')]
    public function getFormattedScore_givenAScore_returnsItRoundedToOneDecimal(?float $score, ?string $expectedFormattedScore): void
    {
        // Arrange
        $worthScore = $this->createWorthScore($score);

        // Act
        $formattedScore = $worthScore->getFormattedScore();

        // Assert
        $this->assertSame($expectedFormattedScore, $formattedScore);
    }

    /**
     * @return array<string, array{float|null, string|null}>
     */
    public static function formattedScoreProvider(): array
    {
        return [
            'positive'                  => [1.26, '+1.3'],
            'rounds up into the green'  => [0.46, '+0.5'],
            'negative'                  => [-0.84, '-0.8'],
            'rounds to zero from below' => [-0.04, '0.0'],
            'no score'                  => [null, null],
        ];
    }

    #[Test]
    #[DataProvider('ratingProvider')]
    public function getRating_givenAScore_returnsTheBandItRoundsInto(?float $score, ?string $expectedRating): void
    {
        // Arrange
        $worthScore = $this->createWorthScore($score);

        // Act
        $rating = $worthScore->getRating();

        // Assert
        $this->assertSame($expectedRating, $rating);
    }

    /**
     * @return array<string, array{float|null, string|null}>
     */
    public static function ratingProvider(): array
    {
        return [
            'rounds up into great'  => [1.46, NpcWorthScore::RATING_GREAT],
            'just below great'      => [1.44, NpcWorthScore::RATING_GOOD],
            'rounds up into good'   => [0.46, NpcWorthScore::RATING_GOOD],
            'just below good'       => [0.44, NpcWorthScore::RATING_AVERAGE],
            'just above poor'       => [-0.44, NpcWorthScore::RATING_AVERAGE],
            'rounds down into poor' => [-0.46, NpcWorthScore::RATING_POOR],
            'just above bad'        => [-1.44, NpcWorthScore::RATING_POOR],
            'rounds down into bad'  => [-1.46, NpcWorthScore::RATING_BAD],
            'no score'              => [null, null],
        ];
    }

    #[Test]
    public function toMapContextArray_givenAScoreJustBelowZero_encodesAPositiveZero(): void
    {
        // Arrange
        $worthScore = $this->createWorthScore(-0.04);

        // Act
        $mapContextArray = $worthScore->toMapContextArray();

        // Assert
        $this->assertSame('0', json_encode($mapContextArray['score']));
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function render_givenAScoreThatRoundsToHalf_colorsItAsTheTooltipDoes(): void
    {
        // Arrange
        $worthScores = collect([$this->createWorthScore(0.46)]);

        // Act
        $html = view('compendium.npc.sections.worth_metrics', ['worthScores' => $worthScores])->render();

        // Assert
        $this->assertMatchesRegularExpression('/<span class="fw-bold text-success">\s*\+0\.5\s*<\/span>/', $html);
    }

    private function createWorthScore(?float $score): NpcWorthScore
    {
        return new NpcWorthScore(
            NpcWorthMetric::factory()->make(['dungeon_id' => 999_999_811, 'key_level_min' => 7, 'key_level_max' => 11]),
            $score,
            null,
            null,
            1.0,
            null,
            null,
            null,
        );
    }
}
