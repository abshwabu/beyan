<?php

namespace App\Domain\Auth\Http\Controllers;

use App\Domain\Auth\Models\User;
use App\Domain\Institution\Models\Institution;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'status' => session('status'),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ]);

        $email = strtolower(trim($credentials['email']));
        $throttleKey = Str::transliterate($email.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => trans('auth.throttle', [
                    'seconds' => $seconds,
                    'minutes' => (int) ceil($seconds / 60),
                ]),
            ]);
        }

        // Find user globally across all tenants or platform
        $user = User::withoutInstitutionScope()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($throttleKey);

        // Block login for users of soft-deleted, suspended, or inactive institutions
        if (! empty($user->institution_id)) {
            $institution = $user->institution;

            if (! $institution) {
                throw ValidationException::withMessages([
                    'email' => 'Your institution account is no longer active. Please contact platform administration.',
                ]);
            }

            if ($institution->status === 'suspended') {
                throw ValidationException::withMessages([
                    'email' => 'Your institution account has been suspended. Please contact platform administration.',
                ]);
            }

            if ($institution->status === 'inactive') {
                throw ValidationException::withMessages([
                    'email' => 'Your institution account is inactive.',
                ]);
            }
        }

        Auth::login($user, $request->boolean('remember'));

        $request->session()->regenerate();

        // Sync locale to user's personal or institution preference if user has one
        if (! empty($user->locale)) {
            $request->session()->put('locale', $user->locale);
        } elseif (! empty($user->institution?->locale) && ! $request->session()->has('locale')) {
            $request->session()->put('locale', $user->institution->locale);
        }

        if ($user->isPlatformStaff()) {
            $intended = $request->session()->pull('url.intended');
            if ($intended && str_contains($intended, '/platform')) {
                return redirect()->to($intended);
            }

            return redirect()->route('platform.overview');
        }

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        // Close impersonation audit trail cleanly if logging out during impersonation
        if ($impersonatorId = $request->session()->get('impersonator_id')) {
            $instId = $request->session()->get('impersonated_institution_id');
            if ($instId && ($inst = Institution::withTrashed()->find($instId))) {
                $inst->recordAudit('impersonation_stopped', null, [
                    'admin_id' => $impersonatorId,
                    'stopped_via' => 'logout',
                    'stopped_at' => Carbon::now()->toIso8601String(),
                ]);
            }
        }

        $savedLocale = $request->session()->get('locale');

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($savedLocale) {
            $request->session()->put('locale', $savedLocale);
        }

        return redirect()->route('login');
    }
}
