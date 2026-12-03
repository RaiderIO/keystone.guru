<?php

namespace Tests\Unit\App\Models\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAiProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('DungeonRoute')]
final class DungeonRouteIsAgentCreatedTest extends TestCase
{
    #[Test]
    #[DataProvider('aiProviderProvider')]
    public function isAgentCreated_givenAiProvider_returnsExpectedResult(?DungeonRouteAiProvider $aiProvider, bool $expected): void
    {
        // Arrange
        $dungeonRoute = new DungeonRoute(['ai_provider' => $aiProvider]);

        // Act
        $result = $dungeonRoute->isAgentCreated();

        // Assert
        $this->assertSame($expected, $result);
    }

    /** @return array<string, array{0: DungeonRouteAiProvider|null, 1: bool}> */
    public static function aiProviderProvider(): array
    {
        return [
            'known provider'   => [DungeonRouteAiProvider::Anthropic, true],
            'unknown provider' => [DungeonRouteAiProvider::Unknown, true],
            'no provider'      => [null, false],
        ];
    }
}
