<?php

namespace Tests\Feature\View\Common\General;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('View')]
#[Group(Tier::FULL)]
final class LinkPreviewTest extends PublicTestCase
{
    #[Test]
    public function render_givenCompleteDescription_returnsItUnchangedInEveryDescriptionTag(): void
    {
        // Act
        $html = view('common.general.linkpreview', [
            'title'                 => 'King Dazar',
            'description'           => 'King Dazar is a boss.',
            'descriptionIsComplete' => true,
        ])->render();

        // Assert
        $this->assertStringContainsString('<meta name="description" content="King Dazar is a boss.">', $html);
        $this->assertStringContainsString('<meta property="og:description" content="King Dazar is a boss.">', $html);
        $this->assertStringContainsString('<meta name="twitter:description" content="King Dazar is a boss.">', $html);
    }

    #[Test]
    public function render_givenDescriptionThatIsNotComplete_returnsItWithTheSiteTextAndNoSearchDescription(): void
    {
        // Act
        $html = view('common.general.linkpreview', [
            'title'       => 'A route',
            'description' => 'M+ route for a dungeon.',
        ])->render();

        // Assert
        $siteText = __('view_common.general.linkpreview.description', ['description' => 'M+ route for a dungeon.']);
        $this->assertStringContainsString(sprintf('<meta property="og:description" content="%s">', e($siteText)), $html);
        $this->assertStringNotContainsString('<meta name="description"', $html);
    }
}
