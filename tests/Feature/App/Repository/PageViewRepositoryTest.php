<?php

namespace Tests\Feature\App\Repository;

use App\Models\PageView;
use App\Repositories\Database\PageViewRepository;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('PageViewRepository')]
#[Group(Tier::FULL)]
final class PageViewRepositoryTest extends PublicTestCase
{
    private PageViewRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new PageViewRepository();
    }

    #[Test]
    public function deleteCreatedBefore_givenViewsAroundTheCutoff_deletesOnlyTheOlderOne(): void
    {
        // Arrange
        $cutoff      = $this->cutoff();
        $older       = $this->createPageView($cutoff->copy()->subSecond());
        $atTheCutoff = $this->createPageView($cutoff);
        $newer       = $this->createPageView($cutoff->copy()->addSecond());

        try {
            // Act
            $result = $this->repository->deleteCreatedBefore($cutoff, 10);

            // Assert
            $this->assertSame(1, $result);
            $this->assertSame([$atTheCutoff->id, $newer->id], $this->remainingIds([$older, $atTheCutoff, $newer]));
        } finally {
            $this->deletePageViews([$older, $atTheCutoff, $newer]);
        }
    }

    #[Test]
    public function deleteCreatedBefore_givenMoreOldViewsThanTheLimit_deletesNoMoreThanTheLimit(): void
    {
        // Arrange
        $cutoff    = $this->cutoff();
        $pageViews = [
            $this->createPageView($cutoff->copy()->subDays(3)),
            $this->createPageView($cutoff->copy()->subDays(2)),
            $this->createPageView($cutoff->copy()->subDay()),
        ];

        try {
            // Act
            $result = $this->repository->deleteCreatedBefore($cutoff, 2);

            // Assert
            $this->assertSame(2, $result);
            $this->assertCount(1, $this->remainingIds($pageViews));
        } finally {
            $this->deletePageViews($pageViews);
        }
    }

    /**
     * Older than any page view the site ever stored, so the delete can only match the test's own.
     */
    private function cutoff(): Carbon
    {
        return Carbon::parse('2001-01-10 12:00:00');
    }

    private function createPageView(Carbon $createdAt): PageView
    {
        return PageView::forceCreate([
            'user_id'     => -1,
            'model_id'    => 1,
            'model_class' => self::class,
            'session_id'  => 'test-session',
            'source'      => null,
            'created_at'  => $createdAt,
            'updated_at'  => $createdAt,
        ]);
    }

    /**
     * @param  array<int, PageView> $pageViews
     * @return array<int, int>
     */
    private function remainingIds(array $pageViews): array
    {
        return PageView::query()->whereKey(array_column($pageViews, 'id'))->orderBy('id')->pluck('id')->all();
    }

    /**
     * @param array<int, PageView> $pageViews
     */
    private function deletePageViews(array $pageViews): void
    {
        PageView::query()->whereKey(array_column($pageViews, 'id'))->delete();
    }
}
