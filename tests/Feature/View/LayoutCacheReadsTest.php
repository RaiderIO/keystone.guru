<?php

namespace Tests\Feature\View;

use ArrayObject;
use Illuminate\Cache\Events\RetrievingKey;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Every page pays for what the shared layout reads. The login page shows little else.
 */
#[Group('View')]
#[Group('Layout')]
#[Group(Tier::FULL)]
final class LayoutCacheReadsTest extends PublicTestCase
{
    #[Test]
    public function login_givenGuest_readsEveryCacheKeyOnce(): void
    {
        // Arrange
        /** @var ArrayObject<int, string> $keys */
        $keys = new ArrayObject();
        Event::listen(RetrievingKey::class, static fn(RetrievingKey $event) => $keys->append($event->key));

        // Act
        $response = $this->get(route('login'));

        // Assert
        $response->assertOk();
        $readsPerKey = array_count_values($keys->getArrayCopy());
        $this->assertArrayHasKey('message_banner', $readsPerKey);
        $this->assertArrayHasKey('default_game_server_region', $readsPerKey);
        $this->assertSame([], array_filter($readsPerKey, static fn(int $reads): bool => $reads > 1));
    }
}
