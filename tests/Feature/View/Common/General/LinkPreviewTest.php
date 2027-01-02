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
    public function render_givenDescription_returnsItUnchangedInEveryDescriptionTag(): void
    {
        // Act
        $html = view('common.general.linkpreview', [
            'title'       => 'King Dazar',
            'description' => 'King Dazar is a boss.',
        ])->render();

        // Assert
        $this->assertStringContainsString('<meta name="description" content="King Dazar is a boss.">', $html);
        $this->assertStringContainsString('<meta property="og:description" content="King Dazar is a boss.">', $html);
        $this->assertStringContainsString('<meta name="twitter:description" content="King Dazar is a boss.">', $html);
    }

    #[Test]
    public function render_givenNoDescription_returnsTheSiteTextForLinkPreviewsOnly(): void
    {
        // Act
        $html = view('common.general.linkpreview', ['title' => 'A page'])->render();

        // Assert
        $this->assertStringContainsString('<meta property="og:description" content="Plan routes online cooperatively with your team', $html);
        $this->assertStringContainsString('<meta name="twitter:description" content="Keystone.guru is the one place to find', $html);
        $this->assertStringNotContainsString('<meta name="description"', $html);
    }
}
