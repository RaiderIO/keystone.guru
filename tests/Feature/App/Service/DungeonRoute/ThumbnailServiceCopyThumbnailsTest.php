<?php

namespace Tests\Feature\App\Service\DungeonRoute;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteThumbnail;
use App\Models\DungeonRoute\DungeonRouteThumbnailVariant;
use App\Models\File;
use App\Models\Floor\Floor;
use App\Service\DungeonRoute\ThumbnailServiceInterface;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('ThumbnailService')]
#[Group(Tier::FULL)]
final class ThumbnailServiceCopyThumbnailsTest extends PublicTestCase
{
    use ProvidesDungeon;

    #[Test]
    public function copyThumbnails_givenSourceWithStandardAndCustomThumbnails_returnsCopyOfStandardThumbnailOnly(): void
    {
        // Arrange
        Storage::fake('public');
        Storage::fake(config('filesystems.default'));
        $dungeon      = $this->getDungeonWithNonFacadeFloor();
        $floor        = $dungeon->floors()->where('facade', false)->firstOrFail();
        $sourceRoute  = $this->createDungeonRoute($dungeon);
        $targetRoute  = $this->createDungeonRoute($dungeon);
        $standardFile = $this->createThumbnail($sourceRoute, $floor, DungeonRouteThumbnailVariant::Standard, 'standard-bytes');
        $this->createThumbnail($sourceRoute, $floor, DungeonRouteThumbnailVariant::Custom, 'custom-bytes');

        try {
            // Act
            $result = app(ThumbnailServiceInterface::class)->copyThumbnails($sourceRoute->refresh(), $targetRoute);

            // Assert
            $this->assertNotNull($result);
            $this->assertCount(1, $result);

            $targetThumbnails = DungeonRouteThumbnail::query()->with('file')->where('dungeon_route_id', $targetRoute->id)->get();
            $this->assertCount(1, $targetThumbnails);
            /** @var DungeonRouteThumbnail $copiedThumbnail */
            $copiedThumbnail = $targetThumbnails->first();
            $this->assertSame(DungeonRouteThumbnailVariant::Standard, $copiedThumbnail->variant);
            $this->assertSame($floor->id, $copiedThumbnail->floor_id);
            $this->assertNotNull($copiedThumbnail->file);
            $this->assertNotSame($standardFile->path, $copiedThumbnail->file->path);
            $this->assertSame('standard-bytes', Storage::disk($copiedThumbnail->file->disk)->get($copiedThumbnail->file->path));

            $this->assertSame(2, DungeonRouteThumbnail::query()->where('dungeon_route_id', $sourceRoute->id)->count());
            $this->assertSame('standard-bytes', Storage::disk($standardFile->disk)->get($standardFile->path));
        } finally {
            $this->deleteRoutes($sourceRoute, $targetRoute);
        }
    }

    #[Test]
    public function copyThumbnails_givenTargetRouteInAnotherDungeon_returnsNullAndCopiesNothing(): void
    {
        // Arrange
        Storage::fake('public');
        Storage::fake(config('filesystems.default'));
        $dungeon      = $this->getDungeonWithNonFacadeFloor();
        $otherDungeon = $this->getDungeonWithNonFacadeFloor(static fn($query) => $query->where('dungeons.id', '!=', $dungeon->id));
        $floor        = $dungeon->floors()->where('facade', false)->firstOrFail();
        $sourceRoute  = $this->createDungeonRoute($dungeon);
        $targetRoute  = $this->createDungeonRoute($otherDungeon);
        $this->createThumbnail($sourceRoute, $floor, DungeonRouteThumbnailVariant::Standard, 'standard-bytes');

        try {
            // Act
            $result = app(ThumbnailServiceInterface::class)->copyThumbnails($sourceRoute->refresh(), $targetRoute);

            // Assert
            $this->assertNull($result);
            $this->assertSame(0, DungeonRouteThumbnail::query()->where('dungeon_route_id', $targetRoute->id)->count());
        } finally {
            $this->deleteRoutes($sourceRoute, $targetRoute);
        }
    }

    private function createDungeonRoute(Dungeon $dungeon): DungeonRoute
    {
        return DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $dungeon->getCurrentMappingVersionOrFail()->id,
        ]);
    }

    private function createThumbnail(
        DungeonRoute                 $dungeonRoute,
        Floor                        $floor,
        DungeonRouteThumbnailVariant $variant,
        string                       $contents,
    ): File {
        $thumbnail = DungeonRouteThumbnail::create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $floor->id,
            'custom'           => $variant === DungeonRouteThumbnailVariant::Custom,
            'variant'          => $variant,
        ]);
        $path = sprintf('thumbnails/%s/%s.jpg', $dungeonRoute->public_key, $variant->value);
        $file = File::create([
            'model_id'    => $thumbnail->id,
            'model_class' => DungeonRouteThumbnail::class,
            'disk'        => 'public',
            'path'        => $path,
        ]);
        $thumbnail->update(['file_id' => $file->id]);
        Storage::disk('public')->put($path, $contents);

        return $file;
    }

    private function deleteRoutes(DungeonRoute ...$dungeonRoutes): void
    {
        foreach ($dungeonRoutes as $dungeonRoute) {
            DungeonRouteThumbnail::query()->where('dungeon_route_id', $dungeonRoute->id)->get()->each->delete();
            $dungeonRoute->delete();
        }
    }
}
