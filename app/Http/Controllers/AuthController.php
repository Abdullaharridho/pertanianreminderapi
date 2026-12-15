<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * Login API khusus untuk role admin dan petugas
     * berdasarkan username dan password hash (bcrypt).
     */
    public function login(Request $request)
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ], [
            'username.required' => 'Username wajib diisi.',
            'password.required' => 'Password wajib diisi.',
        ]);

        $user = User::where('username', trim($validated['username']))->first();

        $storedHash = $user?->password ?? '';

        // Normalisasi jika hash bcrypt dibuat dengan prefix $2a$ atau $2b$
        if (str_starts_with($storedHash, '$2a$') || str_starts_with($storedHash, '$2b$')) {
            $storedHash = '$2y$' . substr($storedHash, 4);
        }

        if (!$user || $storedHash === '' || !Hash::check($validated['password'], $storedHash)) {
            return response()->json([
                'success' => false,
                'message' => 'Username atau password salah.',
            ], 401);
        }

        if (!in_array($user->role, ['admin', 'petugas'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Akses login ini hanya untuk admin dan petugas.',
            ], 403);
        }

        if (!$user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda sedang nonaktif. Hubungi admin.',
            ], 403);
        }

        $tokenName = $validated['device_name'] ?? 'api-token';
        $token = $user->createToken($tokenName, [$user->role])->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'must_change_password' => (bool) $user->must_change_password,
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'no_hp' => $user->no_hp,
                    'role' => $user->role,
                    'is_active' => (bool) $user->is_active,
                ],
            ],
        ]);
    }

    /**
     * Mengambil profil user yang sedang login.
     */
    public function me(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'no_hp' => $user->no_hp,
                'role' => $user->role,
                'is_active' => (bool) $user->is_active,
                'must_change_password' => (bool) $user->must_change_password,
            ],
        ]);
    }

    /**
     * Logout dengan menghapus token yang sedang dipakai.
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil.',
        ]);
    }
}