<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Metrics\Metric;
use App\Models\Metrics\MetricCategory;
use App\Models\Metrics\MetricTag;
use App\Models\PublishedState;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Teapot\StatusCode;
use Tests\TestCases\AjaxPublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('Metric')]
#[Group(Tier::FULL)]
final class AjaxMetricControllerTest extends AjaxPublicTestCase
{
    #[Test]
    public function storeDungeonRoute_givenUnpublishedRouteAndNonOwner_returnsForbidden(): void
    {
        // Arrange - an unpublished route the actor may not even view
        $nonOwner = User::factory()->create();
        $route    = DungeonRoute::factory()->create([
            'author_id'          => 1,
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
            'expires_at'         => null,
        ]);

        try {
            $this->actingAs($nonOwner);

            // Act
            $response = $this->post(sprintf('/ajax/metric/route/%s', $route->public_key), [
                'category' => MetricCategory::DungeonRouteMdtCopy->value,
                'tag'      => MetricTag::MdtCopyView->value,
                'value'    => 1,
            ]);

            // Assert
            $response->assertStatus(StatusCode::FORBIDDEN);
            $this->assertDatabaseMissing(Metric::class, [
                'model_class' => DungeonRoute::class,
                'model_id'    => $route->id,
            ]);
        } finally {
            $route->delete();
            $nonOwner->delete();
        }
    }

    #[Test]
    public function storeDungeonRoute_givenPublishedRoute_storesTheMetric(): void
    {
        // Arrange
        $route = DungeonRoute::factory()->create([
            'author_id'          => 1,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'expires_at'         => null,
        ]);

        try {
            // Act
            $response = $this->post(sprintf('/ajax/metric/route/%s', $route->public_key), [
                'category' => MetricCategory::DungeonRouteMdtCopy->value,
                'tag'      => MetricTag::MdtCopyView->value,
                'value'    => 1,
            ]);

            // Assert
            $response->assertNoContent();
            $this->assertDatabaseHas(Metric::class, [
                'model_class' => DungeonRoute::class,
                'model_id'    => $route->id,
                'category'    => MetricCategory::DungeonRouteMdtCopy->value,
                'tag'         => MetricTag::MdtCopyView->value,
                'value'       => 1,
            ]);
        } finally {
            Metric::query()
                ->where('model_class', DungeonRoute::class)
                ->where('model_id', $route->id)
                ->delete();
            $route->delete();
        }
    }

    #[Test]
    public function storeDungeonRoute_givenTheFrontEndFormPayload_storesTheMetric(): void
    {
        // Arrange - copymdtstring.ts posts METRIC_CATEGORY_DUNGEON_ROUTE_MDT_COPY and METRIC_TAG_MDT_COPY_VIEW form-encoded
        $route = DungeonRoute::factory()->create([
            'author_id'          => 1,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'expires_at'         => null,
        ]);

        try {
            // Act
            $response = $this->post(sprintf('/ajax/metric/route/%s', $route->public_key), [
                'category' => '1',
                'tag'      => 'view',
                'value'    => '1',
            ]);

            // Assert
            $response->assertNoContent();
            $this->assertDatabaseHas(Metric::class, [
                'model_class' => DungeonRoute::class,
                'model_id'    => $route->id,
                'category'    => 1,
                'tag'         => 'view',
            ]);
        } finally {
            Metric::query()
                ->where('model_class', DungeonRoute::class)
                ->where('model_id', $route->id)
                ->delete();
            $route->delete();
        }
    }

    #[Test]
    public function store_givenViewableRouteReportedThroughGenericEndpoint_storesTheMetric(): void
    {
        // Arrange
        $route = DungeonRoute::factory()->create([
            'author_id'          => 1,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'expires_at'         => null,
        ]);

        try {
            // Act
            $response = $this->post('/ajax/metric', [
                'model_id'    => $route->id,
                'model_class' => DungeonRoute::class,
                'category'    => MetricCategory::DungeonRouteMdtCopy->value,
                'tag'         => MetricTag::MdtCopyView->value,
                'value'       => 1,
            ]);

            // Assert
            $response->assertNoContent();
            $this->assertDatabaseHas(Metric::class, [
                'model_class' => DungeonRoute::class,
                'model_id'    => $route->id,
                'category'    => MetricCategory::DungeonRouteMdtCopy->value,
                'tag'         => MetricTag::MdtCopyView->value,
            ]);
        } finally {
            Metric::query()
                ->where('model_class', DungeonRoute::class)
                ->where('model_id', $route->id)
                ->delete();
            $route->delete();
        }
    }

    #[Test]
    public function store_givenUnviewableRouteReportedThroughGenericEndpoint_returnsForbidden(): void
    {
        // Arrange - the same route/actor combination as the storeDungeonRoute forbidden case,
        // but reported through the generic model_class/model_id endpoint instead
        $nonOwner = User::factory()->create();
        $route    = DungeonRoute::factory()->create([
            'author_id'          => 1,
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
            'expires_at'         => null,
        ]);

        try {
            $this->actingAs($nonOwner);

            // Act
            $response = $this->post('/ajax/metric', [
                'model_id'    => $route->id,
                'model_class' => DungeonRoute::class,
                'category'    => MetricCategory::DungeonRouteMdtCopy->value,
                'tag'         => MetricTag::MdtCopyView->value,
                'value'       => 1,
            ]);

            // Assert
            $response->assertStatus(StatusCode::FORBIDDEN);
            $this->assertDatabaseMissing(Metric::class, [
                'model_class' => DungeonRoute::class,
                'model_id'    => $route->id,
            ]);
        } finally {
            $route->delete();
            $nonOwner->delete();
        }
    }

    #[Test]
    public function store_givenModelClassOutsideTheAllowedList_returnsUnprocessable(): void
    {
        // Arrange - model_class is written to the metrics table verbatim, so only the models that
        // legitimately carry metrics are accepted
        $maxMetricId = (int)Metric::query()->max('id');

        try {
            // Act
            $response = $this->postJson('/ajax/metric', [
                'model_id'    => 1,
                'model_class' => User::class,
                'category'    => MetricCategory::DungeonRouteMdtCopy->value,
                'tag'         => MetricTag::MdtCopyView->value,
                'value'       => 1,
            ]);

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['model_class']);
            $this->assertSame($maxMetricId, (int)Metric::query()->max('id'));
        } finally {
            Metric::query()->where('id', '>', $maxMetricId)->delete();
        }
    }

    #[Test]
    public function store_givenNonDungeonRouteModelClass_storesTheMetricWithoutAuthorization(): void
    {
        // Arrange - the generic endpoint is also used for non-DungeonRoute metrics; those must
        // keep working unauthenticated/ungated
        $maxMetricId = (int)Metric::query()->max('id');

        try {
            // Act
            $response = $this->post('/ajax/metric', [
                'model_id'    => null,
                'model_class' => null,
                'category'    => MetricCategory::DungeonRouteMdtCopy->value,
                'tag'         => MetricTag::MdtCopyView->value,
                'value'       => 1,
            ]);

            // Assert
            $response->assertNoContent();
            $this->assertTrue(
                Metric::query()
                    ->where('id', '>', $maxMetricId)
                    ->whereNull('model_class')
                    ->whereNull('model_id')
                    ->where('category', MetricCategory::DungeonRouteMdtCopy->value)
                    ->where('tag', MetricTag::MdtCopyView->value)
                    ->exists(),
            );
        } finally {
            Metric::query()
                ->whereNull('model_class')
                ->whereNull('model_id')
                ->where('category', MetricCategory::DungeonRouteMdtCopy->value)
                ->where('tag', MetricTag::MdtCopyView->value)
                ->delete();
        }
    }

    #[Test]
    #[DataProvider('missingRequiredField_provider')]
    public function store_givenMissingRequiredField_returnsUnprocessable(string $missingField): void
    {
        // Arrange
        $maxMetricId = (int)Metric::query()->max('id');
        $payload     = [
            'category' => MetricCategory::DungeonRouteMdtCopy->value,
            'tag'      => MetricTag::MdtCopyView->value,
            'value'    => 1,
        ];
        unset($payload[$missingField]);

        try {
            // Act
            $response = $this->postJson('/ajax/metric', $payload);

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors([$missingField]);
            $this->assertSame($maxMetricId, (int)Metric::query()->max('id'));
        } finally {
            Metric::query()->where('id', '>', $maxMetricId)->delete();
        }
    }

    #[Test]
    #[DataProvider('missingRequiredField_provider')]
    public function storeDungeonRoute_givenMissingRequiredField_returnsUnprocessable(string $missingField): void
    {
        // Arrange
        $route = DungeonRoute::factory()->create([
            'author_id'          => 1,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'expires_at'         => null,
        ]);
        $payload = [
            'category' => MetricCategory::DungeonRouteMdtCopy->value,
            'tag'      => MetricTag::MdtCopyView->value,
            'value'    => 1,
        ];
        unset($payload[$missingField]);

        try {
            // Act
            $response = $this->postJson(sprintf('/ajax/metric/route/%s', $route->public_key), $payload);

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors([$missingField]);
            $this->assertDatabaseMissing(Metric::class, [
                'model_class' => DungeonRoute::class,
                'model_id'    => $route->id,
            ]);
        } finally {
            Metric::query()
                ->where('model_class', DungeonRoute::class)
                ->where('model_id', $route->id)
                ->delete();
            $route->delete();
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function missingRequiredField_provider(): array
    {
        return [
            'category' => ['category'],
            'tag'      => ['tag'],
            'value'    => ['value'],
        ];
    }
}
