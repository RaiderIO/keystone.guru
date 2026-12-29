<?php

namespace Tests\Feature\App\Models;

use App\Models\PageView;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('PageView')]
#[Group(Tier::FULL)]
final class PageViewTest extends PublicTestCase
{
    private const string MODEL_CLASS = 'TestModel';
    private const int    MODEL_ID    = 999999;
    private const string SESSION_ID  = 'page-view-test-session';

    #[\Override]
    protected function tearDown(): void
    {
        try {
            PageView::query()
                ->where('model_class', self::MODEL_CLASS)
                ->where('model_id', self::MODEL_ID)
                ->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function trackPageView_givenGuestReloadWithinThreshold_returnsFalse(): void
    {
        // Arrange
        $firstViewTracked = PageView::trackPageView(null, self::SESSION_ID, self::MODEL_ID, self::MODEL_CLASS);

        // Act
        $result = PageView::trackPageView(null, self::SESSION_ID, self::MODEL_ID, self::MODEL_CLASS);

        // Assert
        $this->assertTrue($firstViewTracked);
        $this->assertFalse($result);
        $this->assertSame(1, $this->countPageViews());
    }

    #[Test]
    public function trackPageView_givenUserViewWithinThreshold_returnsFalse(): void
    {
        // Arrange
        $this->createPageView(1, Carbon::now()->subMinutes($this->getThresholdMinutes() - 1));

        // Act
        $result = PageView::trackPageView(User::findOrFail(1), self::SESSION_ID, self::MODEL_ID, self::MODEL_CLASS);

        // Assert
        $this->assertFalse($result);
        $this->assertSame(1, $this->countPageViews());
    }

    #[Test]
    public function trackPageView_givenUserViewOlderThanThreshold_returnsTrue(): void
    {
        // Arrange
        $this->createPageView(1, Carbon::now()->subMinutes($this->getThresholdMinutes() + 1));

        // Act
        $result = PageView::trackPageView(User::findOrFail(1), self::SESSION_ID, self::MODEL_ID, self::MODEL_CLASS);

        // Assert
        $this->assertTrue($result);
        $this->assertSame(2, $this->countPageViews());
    }

    #[Test]
    public function trackPageView_givenOldAndRecentViewInSession_judgesTheRecentOne(): void
    {
        // Arrange
        $this->createPageView(1, Carbon::now()->subMinutes($this->getThresholdMinutes() * 2));
        $this->createPageView(1, Carbon::now()->subMinutes(1));

        // Act
        $result = PageView::trackPageView(User::findOrFail(1), self::SESSION_ID, self::MODEL_ID, self::MODEL_CLASS);

        // Assert
        $this->assertFalse($result);
        $this->assertSame(2, $this->countPageViews());
    }

    #[Test]
    public function trackPageView_givenAnotherUsersRecentViewInTheSameSession_returnsTrue(): void
    {
        // Arrange
        $this->createPageView(4, Carbon::now()->subMinutes(1));

        // Act
        $result = PageView::trackPageView(User::findOrFail(1), self::SESSION_ID, self::MODEL_ID, self::MODEL_CLASS);

        // Assert
        $this->assertTrue($result);
        $this->assertSame(2, $this->countPageViews());
    }

    #[Test]
    public function trackPageView_givenAUserWhileAnotherUserIsAuthenticated_recordsThePassedUser(): void
    {
        $viewer = null;

        try {
            // Arrange
            $this->actingAs(User::findOrFail(1));
            $viewer = User::factory()->create();

            // Act
            $result = PageView::trackPageView($viewer, self::SESSION_ID, self::MODEL_ID, self::MODEL_CLASS);

            // Assert
            $this->assertTrue($result);
            $this->assertSame([$viewer->id], $this->getPageViewUserIds());
        } finally {
            $viewer?->delete();
        }
    }

    #[Test]
    public function trackPageView_givenNoUserWhileAUserIsAuthenticated_recordsAGuestView(): void
    {
        // Arrange
        $this->actingAs(User::findOrFail(1));

        // Act
        $result = PageView::trackPageView(null, self::SESSION_ID, self::MODEL_ID, self::MODEL_CLASS);

        // Assert
        $this->assertTrue($result);
        $this->assertSame([-1], $this->getPageViewUserIds());
    }

    #[Test]
    public function trackPageView_givenASessionId_recordsThePassedSessionId(): void
    {
        // Act
        PageView::trackPageView(null, self::SESSION_ID, self::MODEL_ID, self::MODEL_CLASS);

        // Assert
        $this->assertSame(
            [self::SESSION_ID],
            PageView::query()
                ->where('model_class', self::MODEL_CLASS)
                ->where('model_id', self::MODEL_ID)
                ->pluck('session_id')
                ->all(),
        );
    }

    #[Test]
    public function trackPageView_givenANewSession_countsWithoutLookingForAnEarlierView(): void
    {
        // Arrange
        DB::enableQueryLog();

        // Act
        $result  = PageView::trackPageView(null, self::SESSION_ID, self::MODEL_ID, self::MODEL_CLASS, null, true);
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        // Assert
        $this->assertTrue($result);
        $this->assertCount(1, $queries);
        $this->assertStringStartsWith('insert into `page_views`', $queries[0]);
    }

    /**
     * @return array<int>
     */
    private function getPageViewUserIds(): array
    {
        return PageView::query()
            ->where('model_class', self::MODEL_CLASS)
            ->where('model_id', self::MODEL_ID)
            ->pluck('user_id')
            ->all();
    }

    private function createPageView(int $userId, Carbon $createdAt): void
    {
        PageView::forceCreate([
            'user_id'     => $userId,
            'model_id'    => self::MODEL_ID,
            'model_class' => self::MODEL_CLASS,
            'session_id'  => self::SESSION_ID,
            'source'      => null,
            'created_at'  => $createdAt,
            'updated_at'  => $createdAt,
        ]);
    }

    private function countPageViews(): int
    {
        return PageView::query()
            ->where('model_class', self::MODEL_CLASS)
            ->where('model_id', self::MODEL_ID)
            ->count();
    }

    private function getThresholdMinutes(): int
    {
        return config('keystoneguru.view_time_threshold_mins');
    }
}
