<?php

namespace Tests\Unit\App\Service\Cookies;

use App\Service\Cookies\GuestContext;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('Cookies')]
final class GuestContextTest extends TestCase
{
    #[Test]
    public function getChangedCookies_givenNewValues_returnsThemByCookieName(): void
    {
        // Arrange
        $guestContext = new GuestContext('retail', 'dungeon-a');

        // Act
        $guestContext->setGameVersionKey('classic');
        $guestContext->setDungeonKey('dungeon-b');

        // Assert
        $this->assertSame('classic', $guestContext->getGameVersionKey());
        $this->assertSame('dungeon-b', $guestContext->getDungeonKey());
        $this->assertSame([
            GuestContext::GAME_VERSION_COOKIE    => 'classic',
            GuestContext::DUNGEON_CONTEXT_COOKIE => 'dungeon-b',
        ], $guestContext->getChangedCookies());
    }

    #[Test]
    public function getChangedCookies_givenTheValuesItAlreadyHolds_returnsNothing(): void
    {
        // Arrange
        $guestContext = new GuestContext('retail', 'dungeon-a');

        // Act
        $guestContext->setGameVersionKey('retail');
        $guestContext->setDungeonKey('dungeon-a');

        // Assert
        $this->assertSame([], $guestContext->getChangedCookies());
    }
}
