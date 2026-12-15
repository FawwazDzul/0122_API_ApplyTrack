<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'phone' => ['nullable', 'string', 'max:20'],
            'bio' => ['nullable', 'string'],
            'role' => ['prohibited'],
        ], [
            'role.prohibited' => 'Registrasi publik hanya tersedia untuk peran STUDENT.',
        ]);

        $user = User::create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'password_hash' => Hash::make($validated['password']),
            'role' => User::ROLE_STUDENT,
            'phone' => $validated['phone'] ?? null,
            'bio' => $validated['bio'] ?? null,
        ]);

        return response()->json([
            'message' => 'Registrasi akun Student berhasil.',
            'user' => $this->formatUser($user),
        ], Response::HTTP_CREATED);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', strtolower(trim($validated['email'])))->first();

        if (! $user || ! Hash::check($validated['password'], $user->password_hash)) {
            return response()->json([
                'message' => 'Email atau kata sandi salah.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        return response()->json([
            'message' => 'Login berhasil.',
            ...$this->issueTokenPair($user),
            'user' => $this->formatUser($user),
        ]);
    }

    public function refresh(Request $request): JsonResponse
    {
        $refreshToken = $request->input('refresh_token') ?: $request->bearerToken();

        if (! is_string($refreshToken) || trim($refreshToken) === '') {
            return response()->json([
                'message' => 'Refresh token wajib disertakan.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        try {
            $payload = JWTAuth::setToken($refreshToken)->getPayload();

            if ($payload->get('type') !== 'refresh') {
                return response()->json([
                    'message' => 'Token yang dikirim bukan refresh token yang sah.',
                ], Response::HTTP_UNAUTHORIZED);
            }

            $user = User::find($payload->get('sub'));
            if (! $user) {
                return response()->json([
                    'message' => 'Pengguna tidak ditemukan.',
                ], Response::HTTP_UNAUTHORIZED);
            }

            // Revoke old refresh token (single-use rotation)
            JWTAuth::setToken($refreshToken)->invalidate(true);

            return response()->json([
                'message' => 'Sesi berhasil diperbarui.',
                ...$this->issueTokenPair($user),
                'user' => $this->formatUser($user),
            ]);
        } catch (JWTException) {
            return response()->json([
                'message' => 'Refresh token tidak valid, kedaluwarsa, atau telah dicabut.',
            ], Response::HTTP_UNAUTHORIZED);
        }
    }

    public function logout(Request $request): JsonResponse
    {
        try {
            $accessToken = JWTAuth::getToken();
            if ($accessToken) {
                JWTAuth::invalidate(true);
            }
        } catch (JWTException) {
            // Access token already invalidated or expired
        }

        $refreshToken = $request->input('refresh_token');
        if (is_string($refreshToken) && trim($refreshToken) !== '') {
            try {
                $payload = JWTAuth::setToken($refreshToken)->getPayload();
                if ($payload->get('type') === 'refresh') {
                    JWTAuth::setToken($refreshToken)->invalidate(true);
                }
            } catch (JWTException) {
                // Ignore invalid/already revoked refresh token on logout
            }
        }

        return response()->json([
            'message' => 'Logout berhasil.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function issueTokenPair(User $user): array
    {
        $accessTtlMinutes = (int) config('jwt.ttl', 30);
        $refreshTtlMinutes = (int) config('jwt.refresh_ttl', 10080);

        JWTAuth::factory()->setTTL($accessTtlMinutes);
        $accessToken = JWTAuth::claims([
            'type' => 'access',
            'role' => $user->role,
        ])->fromUser($user);

        JWTAuth::factory()->setTTL($refreshTtlMinutes);
        $refreshToken = JWTAuth::claims([
            'type' => 'refresh',
            'role' => $user->role,
        ])->fromUser($user);

        // Restore default access TTL
        JWTAuth::factory()->setTTL($accessTtlMinutes);

        return [
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'token_type' => 'bearer',
            'expires_in' => $accessTtlMinutes * 60,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'phone' => $user->phone,
            'bio' => $user->bio,
            'created_at' => $user->created_at?->toISOString(),
            'updated_at' => $user->updated_at?->toISOString(),
        ];
    }
}
