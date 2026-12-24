<?php

namespace Tests\Feature\View\Common\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteThumbnail;
use App\Models\DungeonRoute\DungeonRouteThumbnailVariant;
use App\Models\File;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('View')]
#[Group('CardPoster')]
#[Group(Tier::FULL)]
final class CardPosterTest extends PublicTestCase
{
    private function createThumbnailFile(DungeonRoute $dungeonRoute, int $floorId, DungeonRouteThumbnailVariant $variant, string $path): File
    {
        $thumbnail = DungeonRouteThumbnail::create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $floorId,
            'variant'          => $variant,
        ]);

        $file = File::create([
            'model_id'    => $thumbnail->id,
            'model_class' => DungeonRouteThumbnail::class,
            'disk'        => config('filesystems.default'),
            'path'        => $path,
        ]);
        $thumbnail->update(['file_id' => $file->id]);

        return $file;
    }

    #[Test]
    public function render_givenRoute_returnsPosterMarkupWithoutAffixes(): void
    {
        // Arrange
        $dungeonroute = DungeonRoute::factory()->create();

        try {
            // Act
            $html = view('common.dungeonroute.cardposter', [
                'dungeonroute' => $dungeonroute,
                'cache'        => false,
            ])->render();

            // Assert
            $this->assertStringContainsString('card_dungeonroute poster', $html);
            $this->assertStringContainsString(e($dungeonroute->title), $html);
            // Affixes are intentionally dropped from the poster card
            $this->assertStringNotContainsString('affix_toggle', $html);
        } finally {
            $dungeonroute->delete();
        }
    }

    #[Test]
    public function render_givenRoute_returnsTitleAttributeOnTitleLink(): void
    {
        // Arrange
        $dungeonroute = DungeonRoute::factory()->create([
            'title' => 'A very long route title that the poster card clamps to two lines',
        ]);

        try {
            // Act
            $html = view('common.dungeonroute.cardposter', [
                'dungeonroute' => $dungeonroute,
                'cache'        => false,
            ])->render();

            // Assert - the visible title clamps to two lines, so the link carries the full text as a title attribute
            $this->assertStringContainsString(sprintf('title="%s"', e($dungeonroute->title)), $html);
        } finally {
            $dungeonroute->delete();
        }
    }

    #[Test]
    public function render_givenRatedRoute_returnsRatingStars(): void
    {
        // Arrange
        $dungeonroute = DungeonRoute::factory()->create([
            'rating'       => 8,
            'rating_count' => 5,
        ]);

        try {
            // Act
            $html = view('common.dungeonroute.cardposter', [
                'dungeonroute' => $dungeonroute,
                'cache'        => false,
            ])->render();

            // Assert
            $this->assertStringContainsString('poster_rating', $html);
            $this->assertStringContainsString('fa-star', $html);
        } finally {
            $dungeonroute->delete();
        }
    }

    #[Test]
    public function render_givenUnratedRoute_hidesRatingStars(): void
    {
        // Arrange
        $dungeonroute = DungeonRoute::factory()->create([
            'rating'       => 0,
            'rating_count' => 0,
        ]);

        try {
            // Act
            $html = view('common.dungeonroute.cardposter', [
                'dungeonroute' => $dungeonroute,
                'cache'        => false,
            ])->render();

            // Assert
            $this->assertStringNotContainsString('poster_rating', $html);
        } finally {
            $dungeonroute->delete();
        }
    }

    #[Test]
    public function render_givenFrontPageThumbnailAndUseFrontPageThumbnailTrue_usesFrontPageThumbnailUrl(): void
    {
        // Arrange
        Storage::fake(config('filesystems.default'));

        $dungeonroute = DungeonRoute::factory()->create();
        $floorId      = $dungeonroute->dungeon->floors->firstOrFail()->id;

        $this->createThumbnailFile($dungeonroute, $floorId, DungeonRouteThumbnailVariant::Standard, '/thumbnails/standard.jpg');
        $frontPageFile = $this->createThumbnailFile($dungeonroute, $floorId, DungeonRouteThumbnailVariant::FrontPage, '/thumbnails/front_page.jpg');

        try {
            // Act
            $html = view('common.dungeonroute.cardposter', [
                'dungeonroute'          => $dungeonroute->fresh(),
                'useFrontPageThumbnail' => true,
                'cache'                 => false,
            ])->render();

            // Assert
            $this->assertStringContainsString($frontPageFile->getURL(), $html);
        } finally {
            $dungeonroute->dungeonRouteThumbnails()->get()->each->delete();
            $dungeonroute->delete();
        }
    }

    #[Test]
    public function render_givenNoFrontPageThumbnailAndUseFrontPageThumbnailTrue_fallsBackToStandardThumbnailUrl(): void
    {
        // Arrange
        Storage::fake(config('filesystems.default'));

        $dungeonroute = DungeonRoute::factory()->create();
        $floorId      = $dungeonroute->dungeon->floors->firstOrFail()->id;

        $standardFile = $this->createThumbnailFile($dungeonroute, $floorId, DungeonRouteThumbnailVariant::Standard, '/thumbnails/standard.jpg');

        try {
            // Act
            $html = view('common.dungeonroute.cardposter', [
                'dungeonroute'          => $dungeonroute->fresh(),
                'useFrontPageThumbnail' => true,
                'cache'                 => false,
            ])->render();

            // Assert
            $this->assertStringContainsString($standardFile->getURL(), $html);
        } finally {
            $dungeonroute->dungeonRouteThumbnails()->get()->each->delete();
            $dungeonroute->delete();
        }
    }

    #[Test]
    public function cardlist_givenPosterOrientation_rendersPosterCard(): void
    {
        // Arrange
        $dungeonroute = DungeonRoute::factory()->create();

        try {
            // Act
            $html = view('common.dungeonroute.cardlist', [
                'dungeonroutes'     => new Collection([$dungeonroute]),
                'currentAffixGroup' => null,
                'affixgroup'        => null,
                'orientation'       => 'poster',
                'cache'             => false,
            ])->render();

            // Assert
            $this->assertStringContainsString('card_dungeonroute poster', $html);
        } finally {
            $dungeonroute->delete();
        }
    }

    #[Test]
    public function cardlist_givenNoOrientation_rendersPosterCard(): void
    {
        // Arrange
        $dungeonroute = DungeonRoute::factory()->create();

        try {
            // Act
            $html = view('common.dungeonroute.cardlist', [
                'dungeonroutes'     => new Collection([$dungeonroute]),
                'currentAffixGroup' => null,
                'affixgroup'        => null,
                'cache'             => false,
            ])->render();

            // Assert
            $this->assertStringContainsString('card_dungeonroute poster', $html);
            $this->assertStringNotContainsString('card_dungeonroute vertical', $html);
        } finally {
            $dungeonroute->delete();
        }
    }

    #[Test]
    public function cardlist_givenNoCurrentAffixGroup_rendersPosterCard(): void
    {
        // Arrange
        $dungeonroute = DungeonRoute::factory()->create();

        try {
            // Act
            $html = view('common.dungeonroute.cardlist', [
                'dungeonroutes' => new Collection([$dungeonroute]),
                'cache'         => false,
            ])->render();

            // Assert
            $this->assertStringContainsString('card_dungeonroute poster', $html);
        } finally {
            $dungeonroute->delete();
        }
    }

    #[Test]
    public function render_givenCachedCardAndUserWithoutLocale_rendersPosterCard(): void
    {
        // Arrange - a stored locale may be null; the card cache must key on the request's locale instead
        $user = User::factory()->create();
        // Synced as if loaded that way: the column is NOT NULL, and the render saves the acting user
        $user->forceFill(['locale' => null])->syncOriginalAttribute('locale');
        $this->actingAs($user);
        $dungeonroute = DungeonRoute::factory()->create();

        try {
            // Act
            $html = view('common.dungeonroute.cardposter', [
                'dungeonroute' => $dungeonroute,
                'cache'        => true,
            ])->render();

            // Assert
            $this->assertStringContainsString('card_dungeonroute poster', $html);
        } finally {
            $dungeonroute->delete();
            $user->delete();
        }
    }
}
