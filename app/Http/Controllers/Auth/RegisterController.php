<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ResolvesRedirectTarget;
use App\Http\Middleware\TrustProxies;
use App\Models\GameServerRegion;
use App\Models\Laratrust\Role;
use App\Models\User;
use App\Rules\UserSlugAvailableRule;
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
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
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

    public const int NAME_MAX_LENGTH = 32;

    /**
     * The character and length rules every new account's name must pass, whichever way it signs up.
     *
     * @var list<string>
     */
    public const array NAME_FORMAT_RULES = ['required', 'alpha_dash', 'max:' . self::NAME_MAX_LENGTH];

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
     * Get a validator for an incoming registration request.
     *
     * @param array<string, mixed> $data
     */
    protected function validator(array $data): \Illuminate\Contracts\Validation\Validator
    {
        return Validator::make($data, [
            'name'         => [...self::NAME_FORMAT_RULES, 'unique:users', new UserSlugAvailableRule()],
            'email'        => 'required|email|max:255|unique:users',
            'region'       => 'nullable|integer|exists:game_server_regions,id',
            'password'     => ['required', 'confirmed', Password::defaults()],
            'legal_agreed' => 'required|accepted',
        ], [
            'legal_agreed.required' => __('controller.register.legal_agreed_required'),
            'legal_agreed.accepted' => __('controller.register.legal_agreed_accepted'),
        ]);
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
     * @return Application|JsonResponse|RedirectResponse|Response|Redirector
     *
     * @throws ValidationException
     */
    public function register(Request $request)
    {
        /** @var \Illuminate\Validation\Validator $validator */
        $validator = $this->validator($request->all());

        try {
            $validator->validate();
        } catch (ValidationException $validationException) {
            // The modal register form submits over AJAX and renders the 422's errors inside the
            // modal - rethrow so the exception handler builds that JSON response
            if ($request->expectsJson()) {
                throw $validationException;
            }

            // We always want to redirect to /register, even if you tried to register from modal anywhere on the side
            return redirect('/register')->withInput()->withErrors($validator->messages()->getMessages());
        }

        try {
            $user = $this->create($request->all());
        } catch (UniqueConstraintViolationException) {
            // A double-submitted form can race two requests past validation before either has
            // created its row (only `email` has a DB-level unique index today, but `name` is also
            // `unique:users` - re-run the validator against the now-existing row rather than
            // hardcoding which field to blame)
            $raceValidator = $this->validator($request->all());

            $validationException = $raceValidator->fails()
                ? new ValidationException($raceValidator)
                : ValidationException::withMessages([
                    'email' => __('validation.unique', ['attribute' => 'email']),
                ]);

            if ($request->expectsJson()) {
                throw $validationException;
            }

            return redirect('/register')->withInput()->withErrors($validationException->errors());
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
        // expectsJson() rather than wantsJson(), to match the failure path above: a plain XHR that
        // does not send an explicit JSON Accept header would otherwise get a 422 on failure but a
        // silently followed redirect on success - exactly the flash-eating hop this avoids
        return $request->expectsJson()
            ? new JsonResponse([], StatusCode::CREATED)
            : redirect($this->redirectPath());
    }
}
