<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AdminAuthController extends Controller
{
    public function showLogin(): Response
    {
        return Inertia::render('Auth/Login');
    }

    /**
     * Login web (session) khusus role admin.
     */
    public function login(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string'],
        ], [
            'username.required' => 'Username wajib diisi.',
            'password.required' => 'Password wajib diisi.',
        ]);

        $username = trim($validated['username']);
        $throttleKey = Str::lower($username).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $detik = RateLimiter::availableIn($throttleKey);

            return back()->withInput($request->only('username'))
                ->withErrors(['username' => "Terlalu banyak percobaan login. Coba lagi dalam {$detik} detik."]);
        }

        $user = User::where('username', $username)->first();

        $storedHash = $user?->password ?? '';
        if (str_starts_with($storedHash, '$2a$') || str_starts_with($storedHash, '$2b$')) {
            $storedHash = '$2y$'.substr($storedHash, 4);
        }

        if (! $user || $storedHash === '' || ! Hash::check($validated['password'], $storedHash)) {
            RateLimiter::hit($throttleKey, 60);

            return back()->withInput($request->only('username'))
                ->withErrors(['username' => 'Username atau password salah.']);
        }

        if ($user->role !== 'admin') {
            RateLimiter::hit($throttleKey, 60);

            return back()->withInput($request->only('username'))
                ->withErrors(['username' => 'Halaman ini hanya untuk admin.']);
        }

        if (! $user->is_active) {
            return back()->withInput($request->only('username'))
                ->withErrors(['username' => 'Akun Anda sedang nonaktif.']);
        }

        RateLimiter::clear($throttleKey);

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
