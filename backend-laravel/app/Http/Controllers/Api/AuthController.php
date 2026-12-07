<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LoginRequest;
use App\Models\AttendanceSetting;
use App\Models\User;
use App\Services\JwtService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function __construct(private readonly JwtService $jwtService) {}

    /**
     * Authenticate mobile petugas/admin user and issue a stateless HS256 JWT.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = User::query()
            ->where('email', $validated['email'])
            ->first();

        if (! $user instanceof User || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'code' => 'INVALID_CREDENTIALS',
                'message' => 'Email atau password tidak sesuai.',
                'data' => null,
            ], Response::HTTP_UNAUTHORIZED);
        }

        if (! $user->is_active) {
            return response()->json([
                'success' => false,
                'code' => 'ACCOUNT_INACTIVE',
                'message' => 'Akun dinonaktifkan. Hubungi admin sekolah.',
                'data' => null,
            ], Response::HTTP_FORBIDDEN);
        }

        if (! in_array($user->role, ['petugas', 'admin'], true)) {
            return response()->json([
                'success' => false,
                'code' => 'ROLE_FORBIDDEN',
                'message' => 'Role akun ini tidak diizinkan login ke aplikasi scanner.',
                'data' => null,
            ], Response::HTTP_FORBIDDEN);
        }

        $jwt = $this->jwtService->issueToken($user);

        return response()->json([
            'success' => true,
            'code' => 'AUTH_LOGIN_SUCCESS',
            'message' => 'Login berhasil.',
            'data' => [
                'token' => $jwt['token'],
                'token_type' => 'Bearer',
                'expires_in' => $jwt['expires_in'],
                'expires_at' => $jwt['expires_at'],
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                ],
                'school_schedule' => AttendanceSetting::schedulePayload(),
            ],
        ], Response::HTTP_OK);
    }
}
