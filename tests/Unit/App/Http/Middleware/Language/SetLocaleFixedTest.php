<?php

namespace Tests\Unit\App\Http\Middleware\Language;

use App\Http\Middleware\Language\SetLocaleFixed;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Middleware')]
#[Group('SetLocaleFixed')]
#[Group(Tier::FULL)]
final class SetLocaleFixedTest extends PublicTestCase
{
    #[Test]
    public function handle_givenGuestWithoutSessionLocaleAndAutoDisabled_returnsNextResponseWithAppLocale(): void
    {
        // Arrange
        App::setLocale('en_US');
        config([
            'app.locale'      => 'uk_UA',
            'language.auto'   => false,
            'language.carbon' => false,
            'language.date'   => false,
        ]);
        $request = $this->createGuestRequest();

        // Act
        $response = new SetLocaleFixed()->handle($request, static fn() => new Response('ok', 200));

        // Assert
        self::assertSame('ok', $response->getContent());
        self::assertSame('uk_UA', app('translator')->getLocale());
    }

    #[Test]
    public function handle_givenGuestWithSessionLocale_returnsNextResponseWithSessionLocale(): void
    {
        // Arrange
        App::setLocale('en_US');
        config([
            'app.locale'      => 'uk_UA',
            'language.auto'   => false,
            'language.carbon' => false,
            'language.date'   => false,
        ]);
        $request = $this->createGuestRequest();
        $request->session()->put('locale', 'de_DE_ai');

        // Act
        new SetLocaleFixed()->handle($request, static fn() => new Response('ok', 200));

        // Assert
        self::assertSame('de_DE_ai', app('translator')->getLocale());
    }

    #[Test]
    public function handle_givenDateEnabled_returnsNextResponseWithDateLocaleWithoutAiSuffix(): void
    {
        // Arrange
        $originalCarbonLocale = Carbon::getLocale();
        config([
            'language.carbon' => false,
            'language.date'   => true,
        ]);
        Carbon::setLocale('en');
        $request = Request::create('/', 'GET', ['lang' => 'de_DE_ai']);

        try {
            // Act
            $response = new SetLocaleFixed()->handle($request, static fn() => new Response('ok', 200));

            // Assert
            self::assertSame('ok', $response->getContent());
            self::assertSame('de_DE_ai', app('translator')->getLocale());
            self::assertSame('de_DE', Carbon::getLocale());
        } finally {
            Carbon::setLocale($originalCarbonLocale);
        }
    }

    #[Test]
    public function handle_givenDateAndCarbonDisabled_returnsNextResponseWithoutTheDateLocale(): void
    {
        // Arrange
        $originalCarbonLocale = Carbon::getLocale();
        config([
            'language.carbon' => false,
            'language.date'   => false,
        ]);
        Carbon::setLocale('en');
        $request = Request::create('/', 'GET', ['lang' => 'de_DE_ai']);

        try {
            // Act
            new SetLocaleFixed()->handle($request, static fn() => new Response('ok', 200));

            // Assert
            self::assertSame('de_DE_ai', app('translator')->getLocale());
            self::assertNotSame('de_DE', Carbon::getLocale());
        } finally {
            Carbon::setLocale($originalCarbonLocale);
        }
    }

    private function createGuestRequest(): Request
    {
        $request = Request::create('/');
        $request->setLaravelSession(app('session')->driver('array'));

        return $request;
    }
}
