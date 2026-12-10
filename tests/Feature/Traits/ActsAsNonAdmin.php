<?php

namespace Tests\Feature\Traits;

use App\Models\Laratrust\Role;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * @mixin \Tests\TestCase
 */
trait ActsAsNonAdmin
{
    /**
     * The seeded account holding the plain user role, so a refusal is not just a role-less factory user being rejected.
     */
    protected function findNonAdminUser(): User
    {
        $user = User::query()
            ->whereHas('roles', static fn($query) => $query->where('name', Role::ROLE_USER))
            ->whereDoesntHave('roles', static fn($query) => $query->where('name', Role::ROLE_ADMIN))
            ->orderBy('id')
            ->firstOrFail();

        $this->assertTrue($user->hasRole(Role::ROLE_USER));
        $this->assertFalse($user->hasRole(Role::ROLE_ADMIN));

        return $user;
    }

    /**
     * Asserts a 403 raised by Laratrust's role middleware, not one from a policy, form request or OnlyAjax.
     *
     * @param TestResponse<Response> $response
     */
    protected function assertRefusedByRoleMiddleware(TestResponse $response): void
    {
        $response->assertForbidden();

        $message = $response->exception instanceof HttpException
            ? $response->exception->getMessage()
            : $response->json('message');

        $this->assertSame(
            config('laratrust.middleware.handlers.abort.message'),
            $message,
            'The 403 did not come from the role middleware',
        );
    }
}
