<?php

namespace Tests\Feature\Breadcrumbs;

use Diglactic\Breadcrumbs\Breadcrumbs;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Tier\Tier;

#[Group(Tier::FULL)]
final class TranslateBreadcrumbsTest extends TestCase
{
    #[Test]
    public function breadcrumbGenerate_givenTranslateGroupKey_returnsTheTrailDownToTheGroup(): void
    {
        // Act
        $breadcrumbs = Breadcrumbs::generate('translate.group', 'de_DE', 'Deutsch', 'view_home');

        // Assert
        $this->assertSame(
            [__('breadcrumbs.home.front_page'), __('breadcrumbs.home.translate'), 'Deutsch', 'view_home'],
            $breadcrumbs->pluck('title')->all(),
        );
        $this->assertSame(
            [
                route('home'),
                route('translate.index'),
                route('translate.locale', ['locale' => 'de_DE']),
                route('translate.group', ['locale' => 'de_DE', 'group' => 'view_home']),
            ],
            $breadcrumbs->pluck('url')->all(),
        );
    }

    #[Test]
    public function pages_givenTheTranslatePages_renderTheirParentTrail(): void
    {
        // Act
        $index  = $this->get(route('translate.index'));
        $locale = $this->get(route('translate.locale', ['locale' => 'de_DE']));
        $group  = $this->get(route('translate.group', ['locale' => 'de_DE', 'group' => 'view_home']));

        // Assert
        $index->assertDontSee('aria-label="breadcrumb"', false);
        $locale->assertSee(sprintf('<li class="breadcrumb-item"><a href="%s">%s</a></li>', route('translate.index'), __('breadcrumbs.home.translate')), false);
        $locale->assertDontSee('<li class="breadcrumb-item active" aria-current="page">Deutsch</li>', false);
        $group->assertSee(sprintf('<li class="breadcrumb-item"><a href="%s">Deutsch</a></li>', route('translate.locale', ['locale' => 'de_DE'])), false);
        $group->assertDontSee('>view_home</a></li>', false);
        $group->assertDontSee('<li class="breadcrumb-item active" aria-current="page">view_home</li>', false);
    }
}
