<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\Arrow;
use App\Models\Brushline;
use App\Models\Path;
use App\Models\Polygon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Controller\DungeonRouteTestBase;

#[Group('Controller')]
#[Group('DungeonRoute')]
final class AjaxDungeonRoutePolylineDeleteTest extends DungeonRouteTestBase
{
    /**
     * The listener below cannot be removed on its own without also dropping the model's own deleting listener, so it
     * stays registered for the rest of the process and only vetoes while this is set.
     */
    private static bool $vetoDeletes = false;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['broadcasting.default' => 'null']);
    }

    /**
     * @param class-string<Model> $modelClass
     */
    #[Test]
    #[DataProvider('polylineModelProvider')]
    public function delete_givenTheDeleteIsVetoed_returnsServerErrorWithTheMessageAndKeepsTheObject(
        string $urlSegment,
        string $modelClass,
        string $messageKey,
        string $verticesJson = '[{"lat":-100,"lng":100},{"lat":-120,"lng":120}]',
    ): void {
        // Arrange
        $createResponse = $this->post(sprintf('/ajax/%s/%s', $this->dungeonRoute->public_key, $urlSegment), [
            'floor_id' => $this->dungeonRoute->dungeon->floors->firstOrFail()->id,
            'polyline' => [
                'color'          => '#ff0000',
                'color_animated' => null,
                'weight'         => 3,
                'vertices_json'  => $verticesJson,
            ],
        ]);
        $createResponse->assertCreated();
        $id = (int)$createResponse->json('id');

        Event::listen(sprintf('eloquent.deleting: %s', $modelClass), static fn(): ?bool => self::$vetoDeletes ? false : null);
        self::$vetoDeletes = true;

        try {
            // Act
            $response = $this->delete(sprintf('/ajax/%s/%s/%d', $this->dungeonRoute->public_key, $urlSegment, $id));
        } finally {
            self::$vetoDeletes = false;
        }

        // Assert
        $response->assertInternalServerError();
        $this->assertSame(__($messageKey), $response->getContent());
        $this->assertTrue($modelClass::query()->whereKey($id)->exists());
    }

    /**
     * @return array<string, array{0: string, 1: class-string<Model>, 2: string, 3?: string}>
     */
    public static function polylineModelProvider(): array
    {
        return [
            'arrow'     => ['arrow', Arrow::class, 'controller.arrow.error.unable_to_delete_arrow'],
            'brushline' => ['brushline', Brushline::class, 'controller.brushline.error.unable_to_delete_brushline'],
            'path'      => ['path', Path::class, 'controller.path.error.unable_to_delete_path'],
            'polygon'   => [
                'polygon',
                Polygon::class,
                'controller.polygon.error.unable_to_delete_polygon',
                '[{"lat":-100,"lng":100},{"lat":-120,"lng":120},{"lat":-120,"lng":100}]',
            ],
        ];
    }
}
