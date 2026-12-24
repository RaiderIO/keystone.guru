<?php

namespace Tests\Feature\Ci;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Testing\CachedState;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Ci\RecordingViewServiceProvider;
use Tests\Ci\RenderedViewRecorder;
use Tests\Fixtures\View\PartialComponent;
use Tests\TestCase;

#[Group('TestImpactMap')]
class RecordingViewServiceProviderTest extends TestCase
{
    private RenderedViewRecorder $recorder;

    private string $viewDirectory;

    /** @var array<string, mixed>|null */
    private ?array $cachedConfig;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->viewDirectory = sprintf('%s/recorded-views-%s', sys_get_temp_dir(), uniqid());
        File::ensureDirectoryExists(sprintf('%s/components', $this->viewDirectory));
        File::put(sprintf('%s/partial.blade.php', $this->viewDirectory), 'partial');

        $this->recorder = new RenderedViewRecorder();
        $this->recorder->startTest(self::class);
        RecordingViewServiceProvider::recordTo($this->recorder);

        // The config snapshot of the process's first test lists the providers of that moment
        $this->cachedConfig        = CachedState::$cachedConfig ?? null;
        CachedState::$cachedConfig = null;
        LoadConfiguration::alwaysUse(null);
        $this->refreshApplication();
    }

    #[\Override]
    protected function tearDown(): void
    {
        CachedState::$cachedConfig = $this->cachedConfig;
        File::deleteDirectory($this->viewDirectory);

        parent::tearDown();
    }

    #[Test]
    #[DataProvider('templateProvider')]
    public function register_givenViewCreatedFromATemplate_recordsThatView(string $template): void
    {
        // Arrange
        View::addLocation($this->viewDirectory);
        File::put(sprintf('%s/components/anonymous.blade.php', $this->viewDirectory), "@include('partial')");
        File::put(sprintf('%s/page.blade.php', $this->viewDirectory), $template);
        Blade::component(PartialComponent::class, 'class-based');

        // Act
        /** @var view-string $page */
        $page = 'page';
        $html = View::make($page, ['true' => true, 'name' => 'partial'])->render();

        // Assert
        $this->assertStringContainsString('partial', $html);
        $this->assertEqualsCanonicalizing(['page', 'partial'], array_values(array_diff($this->recordedNames(), ['components/anonymous'])));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function templateProvider(): array
    {
        return [
            'layout'              => ["@extends('partial')"],
            'include'             => ["@include('partial')"],
            'include by variable' => ['@include($name)'],
            'includeIf'           => ["@includeIf('partial')"],
            'includeWhen'         => ["@includeWhen(\$true, 'partial')"],
            'includeUnless'       => ["@includeUnless(!\$true, 'partial')"],
            'includeFirst'        => ["@includeFirst(['missing', 'partial'])"],
            'each'                => ["@each('partial', [1, 2], 'item')"],
            'component directive' => ["@component('partial') @endcomponent"],
            'anonymous component' => ['<x-anonymous />'],
            'class component'     => ['<x-class-based />'],
            'dynamic component'   => ['<x-dynamic-component component="class-based" />'],
        ];
    }

    #[Test]
    public function register_givenAnonymousComponent_recordsTheComponentsOwnView(): void
    {
        // Arrange
        View::addLocation($this->viewDirectory);
        File::put(sprintf('%s/components/anonymous.blade.php', $this->viewDirectory), 'anonymous');

        // Act
        Blade::render('<x-anonymous />');

        // Assert
        $this->assertContains('components/anonymous', $this->recordedNames());
    }

    #[Test]
    public function register_givenViewCreatedFromCode_recordsThatView(): void
    {
        // Arrange
        /** @var view-string $partial */
        $partial = 'partial';
        $calls   = [
            'first'         => static fn() => view()->first(['missing', 'partial'])->render(),
            'file'          => static fn() => view()->file(View::getFinder()->find('partial'))->render(),
            'Blade::render' => static fn() => Blade::render("@include('partial')"),
            'not rendered'  => static fn() => View::make($partial),
        ];

        foreach ($calls as $name => $call) {
            $recorder = new RenderedViewRecorder();
            $recorder->startTest(self::class);
            RecordingViewServiceProvider::recordTo($recorder);
            $this->refreshApplication();
            View::addLocation($this->viewDirectory);

            // Act
            $call();

            // Assert
            $this->assertArrayHasKey(sprintf('%s/partial.blade.php', $this->viewDirectory), $recorder->testClassesByPath(), $name);
        }
    }

    #[Test]
    public function register_givenErrorPage_recordsTheApplicationsErrorViewAndItsLayout(): void
    {
        // Act
        $this->get('/a-page-that-does-not-exist')->assertNotFound();

        // Assert
        $this->assertContains(resource_path('views/errors/404.blade.php'), array_keys($this->recorder->testClassesByPath()));
        $this->assertContains(resource_path('views/errors/error-layout.blade.php'), array_keys($this->recorder->testClassesByPath()));
    }

    #[Test]
    public function register_givenOverrideOfAPackageView_recordsTheOverridingFile(): void
    {
        // Act
        view('l5-swagger::index');

        // Assert
        $this->assertSame([resource_path('views/vendor/l5-swagger/index.blade.php')], array_keys($this->recorder->testClassesByPath()));
    }

    #[Test]
    public function register_givenMailWithAnOverriddenComponent_recordsTheOverridingFile(): void
    {
        // Arrange
        $override = sprintf('%s/html/button.blade.php', $this->viewDirectory);
        File::ensureDirectoryExists(dirname($override));
        File::put($override, 'overridden button');
        config(['mail.markdown.paths' => [$this->viewDirectory]]);

        // Act
        $mail = new ResetPassword('token')->toMail(new User(['email' => 'user@example.com']));
        $this->assertInstanceOf(MailMessage::class, $mail);
        $html = $mail->render();

        // Assert
        $this->assertStringContainsString('overridden button', (string)$html);
        $this->assertContains($override, array_keys($this->recorder->testClassesByPath()));
    }

    #[Test]
    public function register_givenViewFactoryAlreadyResolved_throws(): void
    {
        // Arrange
        $this->app->make('view');

        // Act & Assert
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The view factory was resolved before the recording one could replace it');
        $this->app->register(RecordingViewServiceProvider::class, force: true);
    }

    /**
     * @return list<string> The recorded views of the temporary directory, without their extension
     */
    private function recordedNames(): array
    {
        $names = [];
        foreach (array_keys($this->recorder->testClassesByPath()) as $path) {
            if (str_starts_with($path, $this->viewDirectory)) {
                $names[] = substr($path, strlen($this->viewDirectory) + 1, -strlen('.blade.php'));
            }
        }

        return $names;
    }
}
