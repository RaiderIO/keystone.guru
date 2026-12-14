<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ResolvesRedirectTarget;
use App\Http\Middleware\TrustProxies;
use App\Http\Requests\Auth\RegisterFormRequest;
use App\Models\GameServerRegion;
use App\Models\Laratrust\Role;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Auth\RegistersUsers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Random\RandomException;
use Session;
use Teapot\StatusCode;
use UnexpectedValueException;

class RegisterController extends Controller implements HasMiddleware
{
    /*
    |--------------------------------------------------------------------------
    | Register Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles the registration of new users as well as their
    | validation and creation. By default this controller uses a trait to
    | provide this functionality without requiring any additional code.
    |
    */

    use RegistersUsers;
    use ResolvesRedirectTarget;

    /**
     * Where to redirect users after registration.
     *
     * @var string
     */
    protected $redirectTo = '/';

    public static function middleware(): array
    {
        return [
            'guest',
            TrustProxies::class,
            'throttle:create-user',
        ];
    }

    /**
     * Create a new user instance after a valid registration.
     * @throws RandomException
     *
     * @param array<string, mixed> $data
     */
    protected function create(array $data): User
    {
        // Attach User role to any new user
        $userRole = Role::where('name', Role::ROLE_USER)->first()
            ?? throw new UnexpectedValueException(sprintf('The %s role does not exist', Role::ROLE_USER));

        /** @var User $user */
        $user = User::create([
            'public_key' => User::generateRandomPublicKey(),
            'name'       => $data['name'],
            'email'      => $data['email'],
            'echo_color' => randomHexColor(),
            // ALL maps the region short to its id - DEFAULT_REGION itself is the short ('us'), not an id
            'game_server_region_id' => $data['region'] ?? GameServerRegion::ALL[GameServerRegion::DEFAULT_REGION],
            'password'              => Hash::make($data['password']),
            // `accepted` also passes 'on', 'yes' and 'true', which the integer column rejects
            'legal_agreed' => true,
        ]);

        $user->addRole($userRole);

        return $user;
    }

    /**
     * Handle a registration request for the application.
     *
     * The modal register form submits over AJAX and renders a failed validation's 422 inside the modal.
     *
     * @return Application|JsonResponse|RedirectResponse|Response|Redirector
     *
     * @throws ValidationException
     */
    public function register(RegisterFormRequest $request)
    {
        try {
            $user = $this->create($request->validated());
        } catch (UniqueConstraintViolationException) {
            $request->failForConcurrentRegistration();
        }

        event(new Registered($user));

        $this->guard()->login($user);

        Session::flash('status', __('controller.register.flash.registered_successfully'));

        // Set the redirect path if it was set
        $this->redirectTo = $this->resolveRedirectTarget($request, '/profile');

        if ($response = $this->registered($request, $user)) {
            return $response;
        }

        // The modal form reloads the page itself on success - a 201 instead of a redirect keeps
        // the flashed status message alive for that reload (jquery would silently follow the
        // redirect and the hidden GET would consume the flash).
        // expectsJson() rather than wantsJson(), to match how a failed validation answers: a plain XHR that
        // does not send an explicit JSON Accept header would otherwise get a 422 on failure but a
        // silently followed redirect on success - exactly the flash-eating hop this avoids
        return $request->expectsJson()
            ? new JsonResponse([], StatusCode::CREATED)
            : redirect($this->redirectPath());
    }
}
