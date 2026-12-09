<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\LoginRateLimiter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    public function __construct(private readonly LoginRateLimiter $throttle) {}

    public function create(): Response
    {
        return Inertia::render('auth/Login', [
            'status' => session('status'),
        ]);
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $throttleKey = $this->throttle->keyForRequest($request);

        if ($this->throttle->tooManyAttempts($throttleKey)) {
            throw ValidationException::withMessages([
                'email' => 'Terlalu banyak percobaan masuk. Coba lagi dalam '
                    .$this->throttle->availableIn($throttleKey).' detik.',
            ]);
        }

        // Pesan gagal identik untuk email tidak terdaftar maupun password salah
        // agar tidak memungkinkan enumerasi akun.
        $invalidMessage = 'Kredensial yang diberikan tidak cocok.';

        if (! Auth::attempt($request->only('email', 'password'), false)) {
            $this->throttle->hit($throttleKey);

            throw ValidationException::withMessages(['email' => $invalidMessage]);
        }

        /** @var User $user */
        $user = Auth::user();

        if (! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $this->throttle->hit($throttleKey);

            throw ValidationException::withMessages(['email' => $invalidMessage]);
        }

        $this->throttle->clear($throttleKey);

        // Rotasi session ID setelah login.
        $request->session()->regenerate();

        // Catat versi hak akses yang berlaku untuk session ini.
        $request->session()->put(EnsureUserIsActive::VERSION_KEY, (int) $user->access_version);

        $user->forceFill(['last_login_at' => now()])->save();

        $fallback = match (true) {
            $user->hasPermission('dashboard.view') => route('dashboard.index'),
            $user->hasAnyPermission(['users.view', 'users.create', 'users.update', 'users.manage_access']) => route('users.index'),
            $user->hasPermission('sales.manage') => route('sales.index'),
            $user->hasPermission('products.view') => route('products.index'),
            default => route('home'),
        };

        return redirect()->intended($fallback);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
