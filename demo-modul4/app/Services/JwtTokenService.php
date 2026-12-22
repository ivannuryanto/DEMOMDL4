<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use JsonException;
use LogicException;

class JwtTokenService
{
    private const ALGORITHM = 'HS256';

    public function issue(User $user): array
    {
        DB::table('revoked_tokens')->where('expires_at', '<=', now())->delete();

        $now = time();
        $ttl = (int) config('jwt.ttl', 3600);

        if ($ttl < 1) {
            throw new LogicException('JWT_TTL harus lebih besar dari nol.');
        }

        $expiresAt = $now + $ttl;
        $header = $this->encodeJson([
            'typ' => 'JWT',
            'alg' => self::ALGORITHM,
        ]);
        $payload = $this->encodeJson([
            'iss' => config('app.url'),
            'sub' => (string) $user->getKey(),
            'iat' => $now,
            'exp' => $expiresAt,
            'jti' => bin2hex(random_bytes(32)),
        ]);
        $message = $header.'.'.$payload;
        $signature = $this->encode(hash_hmac('sha256', $message, $this->signingKey(), true));

        return [
            'access_token' => $message.'.'.$signature,
            'token_type' => 'Bearer',
            'expires_in' => $expiresAt - $now,
        ];
    }

    public function authenticate(?string $token): ?User
    {
        $claims = $this->claims($token);

        if ($claims === null || $this->isRevoked($claims['jti'])) {
            return null;
        }

        return User::find($claims['sub']);
    }

    public function revoke(Request $request): void
    {
        $claims = $this->claims($request->bearerToken());

        if ($claims === null) {
            throw new LogicException('Token JWT yang valid diperlukan untuk logout.');
        }

        DB::table('revoked_tokens')->updateOrInsert(
            ['token_id' => hash('sha256', $claims['jti'])],
            ['expires_at' => date('Y-m-d H:i:s', $claims['exp'])]
        );
    }

    private function claims(?string $token): ?array
    {
        if ($token === null) {
            return null;
        }

        $parts = explode('.', $token);

        if (count($parts) !== 3) {
            return null;
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;
        $header = $this->decodeJson($encodedHeader);
        $claims = $this->decodeJson($encodedPayload);
        $signature = $this->decode($encodedSignature);

        if (
            $header === null
            || $claims === null
            || $signature === null
            || ($header['alg'] ?? null) !== self::ALGORITHM
            || ($header['typ'] ?? null) !== 'JWT'
            || ! hash_equals(
                hash_hmac('sha256', $encodedHeader.'.'.$encodedPayload, $this->signingKey(), true),
                $signature
            )
        ) {
            return null;
        }

        if (
            ($claims['iss'] ?? null) !== config('app.url')
            || ! isset($claims['sub'], $claims['jti'], $claims['iat'], $claims['exp'])
            || ! ctype_digit((string) $claims['sub'])
            || ! is_string($claims['jti'])
            || ! is_int($claims['iat'])
            || ! is_int($claims['exp'])
            || $claims['iat'] > time()
            || $claims['exp'] <= time()
        ) {
            return null;
        }

        return $claims;
    }

    private function isRevoked(string $tokenId): bool
    {
        return DB::table('revoked_tokens')
            ->where('token_id', hash('sha256', $tokenId))
            ->where('expires_at', '>', now())
            ->exists();
    }

    private function signingKey(): string
    {
        $key = (string) config('app.key');

        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);

            if ($decoded === false) {
                throw new \RuntimeException('APP_KEY harus berupa base64 yang valid.');
            }

            return $decoded;
        }

        if ($key === '') {
            throw new \RuntimeException('APP_KEY wajib diatur untuk menandatangani JWT.');
        }

        return $key;
    }

    private function encodeJson(array $data): string
    {
        return $this->encode(json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function decode(string $value): ?string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }

    private function decodeJson(string $value): ?array
    {
        $decoded = $this->decode($value);

        if ($decoded === null) {
            return null;
        }

        try {
            $data = json_decode($decoded, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($data) ? $data : null;
    }
}
