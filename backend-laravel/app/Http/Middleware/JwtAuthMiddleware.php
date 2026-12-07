<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\JwtService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class JwtAuthMiddleware
{
    public function __construct(private readonly JwtService $jwtService) {}

    /**
     * Handle an incoming API request protected by a stateless HS256 JWT.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $token = $request->bearerToken();
        if (! is_string($token) || trim($token) === '') {
            return response()->json([
                'success' => false,
                'code' => 'UNAUTHORIZED',
                'message' => 'Token autentikasi Bearer wajib disertakan.',
                'data' => null,
            ], Response::HTTP_UNAUTHORIZED);
        }

        try {
            $claims = $this->jwtService->verifyToken($token);
        } catch (Throwable) {
            return response()->json([
                'success' => false,
                'code' => 'UNAUTHORIZED',
                'message' => 'Token JWT tidak valid atau telah kedaluwarsa.',
                'data' => null,
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = User::query()->find((int) $claims['sub']);
        if (! $user instanceof User) {
            return response()->json([
                'success' => false,
                'code' => 'UNAUTHORIZED',
                'message' => 'Pengguna token tidak ditemukan.',
                'data' => null,
            ], Response::HTTP_UNAUTHORIZED);
        }

        if (! $user->is_active) {
            return response()->json([
                'success' => false,
                'code' => 'ACCOUNT_INACTIVE',
                'message' => 'Akun pengguna telah dinonaktifkan.',
                'data' => null,
            ], Response::HTTP_FORBIDDEN);
        }

        $allowedRoles = empty($roles) ? ['petugas', 'admin'] : $roles;
        if (! in_array($user->role, $allowedRoles, true)) {
            return response()->json([
                'success' => false,
                'code' => 'FORBIDDEN_ROLE',
                'message' => 'Role akun tidak memiliki izin mengakses endpoint ini.',
                'data' => null,
            ], Response::HTTP_FORBIDDEN);
        }

        $request->setUserResolver(static fn (): User => $user);

        return $next($request);
    }
}
