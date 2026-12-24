<?php

namespace Tests\Feature\View\Common\General;

use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('View')]
#[Group(Tier::FULL)]
final class AlertTest extends PublicTestCase
{
    #[Test]
    public function render_givenNoDismissCookie_returnsTheAlert(): void
    {
        // Arrange
        $this->app->instance('request', Request::create('/', 'GET', [], ['alert-dismiss-other' => 'true']));

        // Act
        $html = view('common.general.alert', ['name' => 'alert-test', 'slot' => 'Alert test body'])->render();

        // Assert
        $this->assertStringContainsString('Alert test body', $html);
    }

    #[Test]
    public function render_givenTheAlertsDismissCookie_returnsNothing(): void
    {
        // Arrange
        $this->app->instance('request', Request::create('/', 'GET', [], ['alert-dismiss-alert-test' => 'true']));

        // Act
        $html = view('common.general.alert', ['name' => 'alert-test', 'slot' => 'Alert test body'])->render();

        // Assert
        $this->assertStringNotContainsString('Alert test body', $html);
    }
}
