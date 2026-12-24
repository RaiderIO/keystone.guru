<?php

namespace Tests\Feature\Routes;

use App\Models\Laratrust\Role;
use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\BootProviders;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Foundation\Bootstrap\RegisterFacades;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use Illuminate\Foundation\Bootstrap\SetRequestForConsole;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Feature\Traits\ActsAsNonAdmin;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Routes')]
#[Group('Admin')]
#[Group(Tier::FULL)]
final class AdminRouteAccessTest extends PublicTestCase
{
    use ActsAsNonAdmin;

    private const string ADMIN_ROLE_MIDDLEWARE = 'role:admin';

    private const string AJAX_ONLY_MIDDLEWARE = 'ajax';

    private const string ROUTE_PARAMETER_PLACEHOLDER = '999999999';

    /** Every route under these URI prefixes is swept, so a route that loses its role middleware stays in the sweep */
    private const array ADMIN_URI_PREFIXES = [
        'admin/',
        'ajax/admin/',
    ];

    /** Admin-only routes outside ADMIN_URI_PREFIXES, swept for the same reason */
    private const array ADMIN_URIS_OUTSIDE_ADMIN_PREFIXES = [
        'phpinfo',
        'ajax/user/{user}/patreon/benefits',
        'ajax/userreport/{userreport}/status',
    ];

    #[Test]
    #[DataProvider('adminRouteProvider')]
    public function adminRoute_givenNonAdminUser_returnsForbidden(string $method, string $uri, bool $ajaxOnly): void
    {
        // Arrange
        $user = $this->findNonAdminUser();
        // SubstituteBindings sits in the web group and runs before the route's role middleware, so a
        // placeholder id would 404 there before the role check is ever reached
        $this->withoutMiddleware(SubstituteBindings::class);
        // OnlyAjax answers a non-XHR request with its own plain 403 before the role middleware runs
        $server = $ajaxOnly ? ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'] : [];

        // Act
        $response = $this->actingAs($user)->call($method, $uri, server: $server);

        // Assert
        $this->assertRefusedByRoleMiddleware($response);
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function adminRouteProvider(): array
    {
        /** @var Application $app */
        $app = require __DIR__ . '/../../../bootstrap/app.php';
        // Without HandleExceptions: it installs global error handlers that PHPUnit then reports as leaked
        $app->bootstrapWith([
            LoadEnvironmentVariables::class,
            LoadConfiguration::class,
            RegisterFacades::class,
            SetRequestForConsole::class,
            RegisterProviders::class,
            BootProviders::class,
        ]);

        $cases             = [];
        $unseenOutsideUris = array_flip(self::ADMIN_URIS_OUTSIDE_ADMIN_PREFIXES);
        /** @var Route $route */
        foreach ($app['router']->getRoutes()->getRoutes() as $route) {
            $middleware = $route->gatherMiddleware();
            unset($unseenOutsideUris[$route->uri()]);
            if (!in_array(self::ADMIN_ROLE_MIDDLEWARE, $middleware, true)
                && !Str::startsWith($route->uri(), self::ADMIN_URI_PREFIXES)
                && !in_array($route->uri(), self::ADMIN_URIS_OUTSIDE_ADMIN_PREFIXES, true)) {
                continue;
            }

            $uri = sprintf('/%s', ltrim((string)preg_replace_callback(
                '/\{(\w+)\??}/',
                static fn(array $matches) => self::placeholderFor($route, $matches[1]),
                $route->uri(),
            ), '/'));

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                if (!$route->matches(Request::create($uri, $method))) {
                    throw new RuntimeException(sprintf('%s %s does not match its own route %s', $method, $uri, $route->uri()));
                }

                $cases[sprintf('%s %s', $method, $route->uri())] = [$method, $uri, in_array(self::AJAX_ONLY_MIDDLEWARE, $middleware, true)];
            }
        }

        $app->flush();
        Facade::clearResolvedInstances();

        if ($unseenOutsideUris !== []) {
            throw new RuntimeException(sprintf('No route matches %s', implode(', ', array_keys($unseenOutsideUris))));
        }

        return $cases;
    }

    #[Test]
    public function adminRoute_givenAdminUser_passesRoleMiddleware(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->assertTrue($admin->hasRole(Role::ROLE_ADMIN), 'User id=1 must be admin (seed the DB).');

        // Act
        $response = $this->actingAs($admin)->get(route('admin.dungeon.new'));

        // Assert
        $response->assertOk();
    }

    private static function placeholderFor(Route $route, string $parameter): string
    {
        $constraint = $route->wheres[$parameter] ?? null;
        if ($constraint === null || preg_match(sprintf('/^(?:%s)$/', $constraint), self::ROUTE_PARAMETER_PLACEHOLDER) === 1) {
            return self::ROUTE_PARAMETER_PLACEHOLDER;
        }

        // whereIn() compiles to an alternation of the allowed values
        return explode('|', $constraint)[0];
    }
}
