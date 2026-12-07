<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use RuntimeException;

class JwtService
{
    /**
     * Issue a signed HS256 JWT token for mobile API authentication.
     *
     * @return array{token: string, expires_in: int, expires_at: string}
     */
    public function issueToken(User $user): array
    {
        $secret = (string) config('jwt.secret');
        if (strlen($secret) < 16) {
            throw new RuntimeException('JWT_SECRET belum dikonfigurasi dengan panjang minimal 16 karakter.');
        }

        $ttlMinutes = max(1, (int) config('jwt.ttl_minutes', 1440));
        $ttlSeconds = $ttlMinutes * 60;
        $issuedAt = time();
        $expiresAt = $issuedAt + $ttlSeconds;

        $header = [
            'alg' => 'HS256',
            'typ' => 'JWT',
        ];

        $payload = [
            'sub' => (string) $user->id,
            'name' => $user->name,
            'role' => $user->role,
            'iat' => $issuedAt,
            'exp' => $expiresAt,
        ];

        $issuer = trim((string) config('jwt.issuer', ''));
        if ($issuer !== '') {
            $payload['iss'] = $issuer;
        }

        $audience = trim((string) config('jwt.audience', ''));
        if ($audience !== '') {
            $payload['aud'] = $audience;
        }

        $encodedHeader = $this->base64UrlEncode(json_encode($header, JSON_THROW_ON_ERROR));
        $encodedPayload = $this->base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR));
        $signingInput = $encodedHeader.'.'.$encodedPayload;
        $signature = hash_hmac('sha256', $signingInput, $secret, true);
        $encodedSignature = $this->base64UrlEncode($signature);

        $timezone = (string) config('app.timezone', 'Asia/Jakarta');

        return [
            'token' => $signingInput.'.'.$encodedSignature,
            'expires_in' => $ttlSeconds,
            'expires_at' => CarbonImmutable::createFromTimestamp($expiresAt, $timezone)->toIso8601String(),
        ];
    }

    /**
     * Verify a JWT token string and return its decoded claims.
     *
     * @return array<string, mixed>
     */
    public function verifyToken(string $token): array
    {
        $secret = (string) config('jwt.secret');
        if (strlen($secret) < 16) {
            throw new RuntimeException('JWT_SECRET belum dikonfigurasi dengan panjang minimal 16 karakter.');
        }

        $segments = explode('.', trim($token));
        if (count($segments) !== 3) {
            throw new RuntimeException('Format token JWT tidak valid.');
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = $segments;

        $headerJson = $this->base64UrlDecode($encodedHeader);
        $payloadJson = $this->base64UrlDecode($encodedPayload);
        $providedSignature = $this->base64UrlDecode($encodedSignature);

        $header = json_decode($headerJson, true);
        $payload = json_decode($payloadJson, true);

        if (! is_array($header) || ! is_array($payload)) {
            throw new RuntimeException('Payload JWT tidak dapat didekode.');
        }

        if (($header['alg'] ?? null) !== 'HS256') {
            throw new RuntimeException('Algoritma JWT tidak diizinkan.');
        }

        $expectedSignature = hash_hmac('sha256', $encodedHeader.'.'.$encodedPayload, $secret, true);
        if (! hash_equals($expectedSignature, $providedSignature)) {
            throw new RuntimeException('Tanda tangan JWT tidak valid.');
        }

        $exp = $payload['exp'] ?? null;
        if (! is_int($exp) && ! is_numeric($exp)) {
            throw new RuntimeException('Klaim exp JWT tidak ditemukan.');
        }

        if ((int) $exp < (time() - 30)) {
            throw new RuntimeException('Token JWT telah kedaluwarsa.');
        }

        $configuredIssuer = trim((string) config('jwt.issuer', ''));
        if ($configuredIssuer !== '' && ($payload['iss'] ?? null) !== $configuredIssuer) {
            throw new RuntimeException('Issuer JWT tidak cocok.');
        }

        $configuredAudience = trim((string) config('jwt.audience', ''));
        if ($configuredAudience !== '' && ($payload['aud'] ?? null) !== $configuredAudience) {
            throw new RuntimeException('Audience JWT tidak cocok.');
        }

        if (empty($payload['sub']) || empty($payload['role'])) {
            throw new RuntimeException('Klaim wajib sub atau role pada JWT tidak lengkap.');
        }

        return $payload;
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string
    {
        $remainder = strlen($data) % 4;
        if ($remainder > 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        if ($decoded === false) {
            throw new RuntimeException('Encoding Base64Url JWT tidak valid.');
        }

        return $decoded;
    }
}
