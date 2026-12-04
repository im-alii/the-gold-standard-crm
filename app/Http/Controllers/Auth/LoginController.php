<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AllowedIp;
use App\Models\User;
use App\Services\LoginActivityRecorder;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;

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

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = '/home';

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public static function middleware(): array
    {
        return [
            new Middleware('guest', except: ['logout']),
            new Middleware('auth', only: ['logout']),
        ];
    }

    /**
     * Location is mandatory: nobody logs in until the browser has
     * shared its GPS coordinates (the user clicked Allow on the
     * location prompt). Validation runs before any credential check,
     * so a login without location never reaches the password check.
     */
    protected function validateLogin(Request $request): void
    {
        $request->validate([
            $this->username() => 'required|string',
            'password' => 'required|string',
            'geo_lat' => 'required|numeric|between:-90,90',
            'geo_lng' => 'required|numeric|between:-180,180',
        ], [
            'geo_lat.required' => 'Location access is required to log in. Please allow location access in your browser and try again.',
            'geo_lng.required' => 'Location access is required to log in. Please allow location access in your browser and try again.',
        ]);

        // IP whitelist, strict: only an IP that is listed AND active may
        // log in — even an empty list blocks everyone. Checked before the
        // password, so a blocked IP never learns whether the password
        // was right.
        if (! AllowedIp::allowsIp($request->ip())) {
            throw ValidationException::withMessages([
                'email' => ['Login is not allowed from this IP address. Please contact the owner.'],
            ]);
        }
    }

    /**
     * Block suspended users before the password check, with a clear error.
     */
    protected function attemptLogin(Request $request): bool
    {
        $user = User::where('email', $request->input('email'))->first();

        if ($user !== null && $user->isSuspended()) {
            throw ValidationException::withMessages([
                'email' => ['Your account has been suspended. Please contact the owner.'],
            ]);
        }

        return $this->guard()->attempt(
            $this->credentials($request),
            $request->filled('remember')
        );
    }

    /**
     * Record the login time on every successful login, plus the login
     * activity row (IP, browser fingerprint, location) right away.
     */
    protected function authenticated(Request $request, $user): void
    {
        $user->update(['last_login_at' => now()]);

        app(LoginActivityRecorder::class)->record($request, $user);
    }
}
