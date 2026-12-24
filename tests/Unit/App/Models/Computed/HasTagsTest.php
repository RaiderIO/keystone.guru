<?php

namespace Tests\Unit\App\Models\Computed;

use App\Models\Tags\Tag;
use App\Models\Tags\TagCategory;
use App\Models\Team;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Models')]
#[Group(Tier::FULL)]
final class HasTagsTest extends PublicTestCase
{
    #[Test]
    public function hasTag_givenTagsAcrossCategoriesAndOwners_returnsTrueOnlyForOwnTagInCategory(): void
    {
        // Arrange
        $personal = TagCategory::ALL[TagCategory::DUNGEON_ROUTE_PERSONAL];
        $team     = TagCategory::ALL[TagCategory::DUNGEON_ROUTE_TEAM];
        $user     = $this->makeUser();
        $tags     = [
            $this->createTag(User::class, $user->id, $personal, 'mine', 1),
            $this->createTag(User::class, $user->id, $team, 'other-category', 1),
            $this->createTag(User::class, $user->id + 1, $personal, 'other-user', 1),
            $this->createTag(Team::class, $user->id, $personal, 'other-class', 1),
        ];

        try {
            // Act
            $hasOwn           = $user->hasTag($personal, 'mine');
            $hasOtherCategory = $user->hasTag($personal, 'other-category');
            $hasOtherUser     = $user->hasTag($personal, 'other-user');
            $hasOtherClass    = $user->hasTag($personal, 'other-class');

            // Assert
            $this->assertTrue($hasOwn);
            $this->assertFalse($hasOtherCategory);
            $this->assertFalse($hasOtherUser);
            $this->assertFalse($hasOtherClass);
        } finally {
            Tag::query()->whereIn('id', array_map(static fn(Tag $tag) => $tag->id, $tags))->delete();
        }
    }

    #[Test]
    public function getUsageCountByName_givenTagsWithAndWithoutModel_returnsCountOfAttachedTagsWithThatName(): void
    {
        // Arrange
        $personal = TagCategory::ALL[TagCategory::DUNGEON_ROUTE_PERSONAL];
        $user     = $this->makeUser();
        $tags     = [
            $this->createTag(User::class, $user->id, $personal, 'speed', 1),
            $this->createTag(User::class, $user->id, $personal, 'speed', 2),
            $this->createTag(User::class, $user->id, $personal, 'speed', null),
            $this->createTag(User::class, $user->id, $personal, 'other', 3),
            $this->createTag(User::class, $user->id + 1, $personal, 'speed', 4),
        ];

        try {
            // Act
            $result = $user->getUsageCountByName('speed');

            // Assert
            $this->assertSame(2, $result);
        } finally {
            Tag::query()->whereIn('id', array_map(static fn(Tag $tag) => $tag->id, $tags))->delete();
        }
    }

    private function makeUser(): User
    {
        $user     = new User();
        $user->id = random_int(1_500_000_000, 2_000_000_000);

        return $user;
    }

    private function createTag(string $contextClass, int $contextId, int $tagCategoryId, string $name, ?int $modelId): Tag
    {
        return Tag::create([
            'context_id'      => $contextId,
            'context_class'   => $contextClass,
            'tag_category_id' => $tagCategoryId,
            'model_id'        => $modelId,
            'model_class'     => $modelId === null ? null : User::class,
            'name'            => $name,
            'color'           => '#ffffff',
        ]);
    }
}
