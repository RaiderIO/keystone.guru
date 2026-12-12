<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ResolvesRedirectTarget;
use App\Logic\Utils\IpAddress;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Psr\Log\LogLevel;
use RuntimeException;

class LoginController extends Controller implements HasMiddleware
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;
    use ResolvesRedirectTarget;

    /**
     * Where to redirect users after login.
     */
    protected string $redirectTo = '/';

    public static function middleware(): array
    {
        return [
            new Middleware('guest', except: ['logout']),
            new Middleware('throttle:login', only: ['login']),
        ];
    }

    protected function attemptLogin(Request $request): bool
    {
        try {
            return $this->guard()->attempt(
                $this->credentials($request),
                $request->boolean('remember'),
            );
        } catch (RuntimeException $exception) {
            // #2344 People trying to login with their OAuth account through normal methods (they don't have a password)
            if ($exception->getMessage() === 'This password does not use the Bcrypt algorithm.') {
                // Just tell them the credentials don't match, let them figure it out
                return false;
            } else {
                $all = $request->all();
                unset($all['password']);
                logger()->log(LogLevel::ERROR, $exception->getMessage(), $all);

                throw $exception;
            }
        }
    }

    /**
     * The per-username lockout of ThrottlesLogins, counted per IPv6 /64 network instead of per address.
     */
    protected function throttleKey(Request $request): string
    {
        return Str::transliterate(sprintf(
            '%s|%s',
            Str::lower((string)$request->input($this->username())),
            IpAddress::rateLimitKey($request->ip()),
        ));
    }

    /**
     * The user has been authenticated.
     */
    protected function authenticated(Request $request, mixed $user): void
    {
        $this->redirectTo = $this->resolveRedirectTarget($request, '/');
    }

    /**
     * Get the failed login response instance.
     *
     *
     * @throws ValidationException
     */
    protected function sendFailedLoginResponse(Request $request): never
    {
        // @phpstan-ignore controllerValidation.exception (AuthenticatesUsers hook for credentials that do not match; only the login attempt finds that)
        throw ValidationException::withMessages([
            $this->username() => [trans('auth.failed')],
        ])->redirectTo(route('login', ['redirect' => $this->resolveRedirectTarget($request, '/')]));
    }
}
