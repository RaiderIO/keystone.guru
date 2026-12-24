<?php

namespace Tests\Feature\Controller;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Teapot\StatusCode;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('SiteController')]
#[Group(Tier::FULL)]
final class SiteControllerStaticPagesTest extends PublicTestCase
{
    #[Test]
    public function home_givenGuest_returnsPermanentRedirectToIndex(): void
    {
        // Act
        $response = $this->get('/home');

        // Assert
        $response->assertStatus(StatusCode::MOVED_PERMANENTLY);
        $response->assertRedirect(route('home'));
    }

    #[Test]
    public function privacy_givenGuest_returnsPrivacyPolicy(): void
    {
        // Act
        $response = $this->get(route('legal.privacy'));

        // Assert
        $response->assertOk();
        $response->assertViewIs('legal.privacy');
        $response->assertSee(__('view_legal.privacy.header'));
        $response->assertSee('This page informs you of our policies regarding the collection');
    }

    #[Test]
    public function health_givenGuest_returnsEnemyHealthTable(): void
    {
        // Act
        $response = $this->get(route('misc.health'));

        // Assert
        $response->assertOk();
        $response->assertViewIs('misc.health');
        $response->assertSee(__('view_misc.health.header'));
        $response->assertSee('Keystone level');
    }

    #[Test]
    public function dungeonroutes_givenGuest_returnsPermanentRedirectToDiscover(): void
    {
        // Act
        $response = $this->get('/dungeonroutes');

        // Assert
        $response->assertStatus(StatusCode::MOVED_PERMANENTLY);
        $response->assertRedirect(route('dungeonroutes'));
    }
}
