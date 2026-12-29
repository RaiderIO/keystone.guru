<?php

namespace Tests\Unit\App\Models;

use App\Models\Dungeon;
use App\Models\Expansion;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Models')]
#[Group(Tier::FULL)]
final class DungeonImageUrlTest extends PublicTestCase
{
    #[Test]
    public function getImageUrl_givenASeededDungeon_returnsWebpUrl(): void
    {
        // Arrange
        $dungeon = Dungeon::query()->with('expansion')->firstOrFail();

        // Act
        $imageUrl = $dungeon->getImageUrl();

        // Assert
        $this->assertStringEndsWith(
            sprintf('/images/dungeons/%s/%s.webp', $dungeon->expansion->key, $dungeon->key),
            $imageUrl,
        );
    }

    #[Test]
    public function getLinkPreviewImageUrl_givenASeededDungeon_returnsJpgUrl(): void
    {
        // Arrange
        $dungeon = Dungeon::query()->with('expansion')->firstOrFail();

        // Act
        $imageUrl = $dungeon->getLinkPreviewImageUrl();

        // Assert
        $this->assertStringEndsWith(
            sprintf('/images/dungeons/%s/%s.jpg', $dungeon->expansion->key, $dungeon->key),
            $imageUrl,
        );
    }

    #[Test]
    public function getLinkPreviewImageUrl_givenDungeonWithoutLoadedExpansion_returnsUrlWithoutLoadingIt(): void
    {
        // Arrange
        $dungeon      = Dungeon::query()->without('expansion')->firstOrFail();
        $expansionKey = Expansion::query()->findOrFail($dungeon->expansion_id)->key;

        // Act
        $imageUrl = $dungeon->getLinkPreviewImageUrl();

        // Assert
        $this->assertStringEndsWith(sprintf('/images/dungeons/%s/%s.jpg', $expansionKey, $dungeon->key), $imageUrl);
        $this->assertFalse($dungeon->relationLoaded('expansion'));
    }
}
