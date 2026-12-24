<?php

namespace Tests\Feature\App\Models;

use App\Models\Tags\TagCategory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('TagCategory')]
#[Group(Tier::FULL)]
final class TagCategoryTest extends PublicTestCase
{
    #[Test]
    public function TagCategory_givenSeededRows_haveTheirKey(): void
    {
        // Arrange
        $expectedKeysById = array_flip(TagCategory::ALL);

        // Act
        $rows = TagCategory::query()->orderBy('id')->get(['id', 'key']);

        // Assert
        $this->assertCount(count($expectedKeysById), $rows);
        foreach ($rows as $row) {
            $this->assertSame($expectedKeysById[$row->id], $row->key, sprintf('%s %d has the wrong key', TagCategory::class, $row->id));
        }
    }

    #[Test]
    public function resolveRouteBinding_givenKey_returnsThatCategory(): void
    {
        // Arrange
        $id = TagCategory::ALL[TagCategory::DUNGEON_ROUTE_TEAM];

        // Act
        $tagCategory = new TagCategory()->resolveRouteBinding(TagCategory::DUNGEON_ROUTE_TEAM);

        // Assert
        $this->assertInstanceOf(TagCategory::class, $tagCategory);
        $this->assertSame($id, $tagCategory->id);
    }
}
