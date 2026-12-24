<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\Tags\Tag;
use App\Models\Tags\TagCategory;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The tag's own user sends each payload, so authorization passes and only validation can refuse it.
 */
#[Group('Controller')]
#[Group('Tag')]
#[Group('Validation')]
#[Group(Tier::FULL)]
final class AjaxTagValidationTest extends PublicTestCase
{
    private User $owner;

    private DungeonRoute $dungeonRoute;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->defaultHeaders = [
            'X-Requested-With' => 'XMLHttpRequest',
        ];

        $this->owner = User::factory()->create(['public_key' => User::generateRandomPublicKey()]);
        $this->owner->addRole(Role::ROLE_USER);
        $this->dungeonRoute = DungeonRoute::factory()->create(['author_id' => $this->owner->id]);

        $this->actingAs($this->owner);
    }

    #[\Override]
    protected function tearDown(): void
    {
        Tag::query()->where('context_class', User::class)->where('context_id', $this->owner->id)->delete();
        $this->dungeonRoute->delete();
        $this->owner->delete();

        parent::tearDown();
    }

    #[Test]
    public function store_givenAValidPayload_createsTheTag(): void
    {
        // Arrange
        $countBefore = $this->tagCount();

        // Act
        $response = $this->postJson('/ajax/tag', $this->validStorePayload());

        // Assert
        $response->assertSuccessful();
        $this->assertSame($countBefore + 1, $this->tagCount());
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[Test]
    #[DataProvider('store_givenInvalidInput_dataProvider')]
    public function store_givenInvalidInput_returnsValidationErrorAndCreatesNothing(array $overrides, string $expectedErrorKey): void
    {
        // Arrange
        $countBefore = $this->tagCount();

        // Act
        $response = $this->postJson('/ajax/tag', array_replace($this->validStorePayload(), $overrides));

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors([$expectedErrorKey]);
        $this->assertSame($countBefore, $this->tagCount());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function store_givenInvalidInput_dataProvider(): array
    {
        return [
            'context is missing'       => [['context' => null], 'context'],
            'context is not a string'  => [['context' => ['user']], 'context'],
            'context class is missing' => [['context_class' => null], 'context_class'],
            'unknown context class'    => [['context_class' => 'guild'], 'context_class'],
            'unknown category'         => [['category' => 'favourites'], 'category'],
            'model is missing'         => [['model_id' => null], 'model_id'],
            'name is missing'          => [['name' => null], 'name'],
            'name is not a string'     => [['name' => ['tag']], 'name'],
        ];
    }

    #[Test]
    public function updateAll_givenAValidPayload_renamesTheTag(): void
    {
        // Arrange
        $tag = $this->createTag();

        // Act
        $response = $this->putJson(sprintf('/ajax/tag/%d/all', $tag->id), ['name' => 'renamed', 'color' => '#00ff00']);

        // Assert
        $response->assertSuccessful();
        $this->assertSame('renamed', self::freshModel($tag)->name);
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[Test]
    #[DataProvider('updateAll_givenInvalidInput_dataProvider')]
    public function updateAll_givenInvalidInput_returnsValidationErrorAndKeepsTheTag(array $payload, string $expectedErrorKey): void
    {
        // Arrange
        $tag = $this->createTag();

        // Act
        $response = $this->putJson(sprintf('/ajax/tag/%d/all', $tag->id), $payload);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors([$expectedErrorKey]);
        $this->assertSame($tag->name, self::freshModel($tag)->name);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function updateAll_givenInvalidInput_dataProvider(): array
    {
        return [
            'name is missing'      => [['color' => '#00ff00'], 'name'],
            'name is not a string' => [['name' => ['renamed'], 'color' => '#00ff00'], 'name'],
            'color is missing'     => [['name' => 'renamed'], 'color'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validStorePayload(): array
    {
        return [
            'context'       => $this->owner->public_key,
            'context_class' => 'user',
            'category'      => TagCategory::DUNGEON_ROUTE_PERSONAL,
            'model_id'      => $this->dungeonRoute->public_key,
            'name'          => sprintf('test-tag-%s', fake()->uuid()),
        ];
    }

    private function tagCount(): int
    {
        return Tag::query()->where('context_class', User::class)->where('context_id', $this->owner->id)->count();
    }

    private function createTag(): Tag
    {
        return Tag::create([
            'context_id'      => $this->owner->id,
            'context_class'   => User::class,
            'tag_category_id' => TagCategory::ALL[TagCategory::DUNGEON_ROUTE_PERSONAL],
            'model_id'        => $this->dungeonRoute->id,
            'model_class'     => DungeonRoute::class,
            'name'            => sprintf('test-tag-%s', fake()->uuid()),
            'color'           => null,
        ]);
    }
}
