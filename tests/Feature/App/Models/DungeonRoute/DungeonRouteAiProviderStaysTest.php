<?php

namespace Tests\Feature\App\Models\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAiProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class DungeonRouteAiProviderStaysTest extends PublicTestCase
{
    #[Test]
    public function save_givenAiCreatedRouteSavedWithoutAiProvider_keepsTheAiProvider(): void
    {
        // Arrange
        $dungeonRoute = DungeonRoute::factory()->create([
            'ai_client_name' => 'Claude Code',
            'ai_provider'    => DungeonRouteAiProvider::Anthropic,
            'ai_model'       => 'claude-opus-5-5',
        ]);

        try {
            // Act
            $dungeonRoute->update(['ai_client_name' => null, 'ai_provider' => null, 'ai_model' => null, 'title' => 'Renamed']);

            // Assert
            $fresh = self::freshModel($dungeonRoute);
            $this->assertSame('Renamed', $fresh->title);
            $this->assertSame('Claude Code', $fresh->ai_client_name);
            $this->assertSame(DungeonRouteAiProvider::Anthropic, $fresh->ai_provider);
            $this->assertSame('claude-opus-5-5', $fresh->ai_model);
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function save_givenAiCreatedRouteSavedWithAnotherProvider_keepsTheOriginalProvider(): void
    {
        // Arrange
        $dungeonRoute = DungeonRoute::factory()->create([
            'ai_provider' => DungeonRouteAiProvider::Google,
            'ai_model'    => 'gemini-2.5-pro',
        ]);

        try {
            // Act
            $dungeonRoute->update(['ai_provider' => DungeonRouteAiProvider::OpenAi, 'ai_model' => 'gpt-5']);

            // Assert
            $fresh = self::freshModel($dungeonRoute);
            $this->assertSame(DungeonRouteAiProvider::Google, $fresh->ai_provider);
            $this->assertSame('gemini-2.5-pro', $fresh->ai_model);
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function save_givenRouteNotCreatedByAi_canBeMarkedLater(): void
    {
        // Arrange
        $dungeonRoute = DungeonRoute::factory()->create(['ai_provider' => null]);

        try {
            // Act
            $dungeonRoute->update(['ai_provider' => DungeonRouteAiProvider::OpenAi, 'ai_model' => 'gpt-5']);

            // Assert
            $fresh = self::freshModel($dungeonRoute);
            $this->assertSame(DungeonRouteAiProvider::OpenAi, $fresh->ai_provider);
            $this->assertSame('gpt-5', $fresh->ai_model);
        } finally {
            $dungeonRoute->delete();
        }
    }
}
