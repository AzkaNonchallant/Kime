<?php

namespace App\Services\Auth;

use App\Models\SocialAccount;
use App\Models\User;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class SocialAuthService
{
    /**
     * Verifikasi id_token dari provider lalu temukan/buat user.
     *
     * @return array{user: User, created: bool}
     */
    public function resolve(string $provider, string $idToken, string $timeZone = 'Asia/Jakarta'): array
    {
        $identity = match ($provider) {
            'google' => $this->google($idToken),
            'apple' => $this->apple($idToken),
            default => throw ValidationException::withMessages([
                'provider' => 'Provider tidak didukung.',
            ]),
        };

        if (! $identity['sub'] || ! $identity['email']) {
            throw ValidationException::withMessages([
                'id_token' => 'Identitas dari provider tidak lengkap.',
            ]);
        }

        $account = SocialAccount::query()
            ->where('provider', $provider)
            ->where('id_user_provider', $identity['sub'])
            ->first();

        if ($account) {
            $account->update(['email_provider' => $identity['email']]);

            return ['user' => $account->user, 'created' => false];
        }

        $user = User::query()->where('email', $identity['email'])->first();
        $created = false;

        if (! $user) {
            $user = User::create([
                'name' => $identity['name'] ?: Str::before($identity['email'], '@'),
                'email' => $identity['email'],
                'password' => null,
                'time_zone' => $timeZone,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $created = true;
        }

        $user->socialAccounts()->create([
            'provider' => $provider,
            'id_user_provider' => $identity['sub'],
            'email_provider' => $identity['email'],
        ]);

        return ['user' => $user->refresh(), 'created' => $created];
    }

    /**
     * Identitas Google diambil dari endpoint tokeninfo (server-side), bukan dari payload klien.
     */
    private function google(string $idToken): array
    {
        $response = Http::timeout(10)->get('https://oauth2.googleapis.com/tokeninfo', [
            'id_token' => $idToken,
        ]);

        if ($response->failed()) {
            throw ValidationException::withMessages(['id_token' => 'Token Google tidak valid.']);
        }

        $payload = $response->json();

        $audiences = array_filter(array_unique([
            config('services.google.client_id'),
            config('services.google.ios_client_id'),
            config('services.google.android_client_id'),
        ]));

        if ($audiences && ! in_array($payload['aud'] ?? null, $audiences, true)) {
            throw ValidationException::withMessages(['id_token' => 'Token Google bukan milik aplikasi ini.']);
        }

        if (($payload['exp'] ?? 0) < time()) {
            throw ValidationException::withMessages(['id_token' => 'Token Google sudah kedaluwarsa.']);
        }

        if (($payload['email_verified'] ?? false) !== true && ($payload['email_verified'] ?? '') !== 'true') {
            throw ValidationException::withMessages(['id_token' => 'Email Google belum terverifikasi.']);
        }

        return [
            'sub' => $payload['sub'] ?? null,
            'email' => $payload['email'] ?? null,
            'name' => $payload['name'] ?? null,
        ];
    }

    /**
     * Identitas Apple diverifikasi lewat JWKS resmi Apple (signature, issuer, audience, expiry).
     */
    private function apple(string $idToken): array
    {
        $kid = $this->jwtHeader($idToken)['kid'] ?? null;
        $jwk = $this->appleKey($kid);

        try {
            $payload = (array) JWT::decode($idToken, $jwk);
        } catch (Throwable) {
            throw ValidationException::withMessages(['id_token' => 'Token Apple tidak valid.']);
        }

        $audiences = array_filter(array_unique([
            config('services.apple.client_id'),
            config('services.apple.bundle_id'),
        ]));

        if (($payload['iss'] ?? null) !== 'https://appleid.apple.com') {
            throw ValidationException::withMessages(['id_token' => 'Issuer token Apple tidak valid.']);
        }

        if ($audiences && ! in_array($payload['aud'] ?? null, $audiences, true)) {
            throw ValidationException::withMessages(['id_token' => 'Token Apple bukan milik aplikasi ini.']);
        }

        return [
            'sub' => $payload['sub'] ?? null,
            'email' => $payload['email'] ?? null,
            'name' => $payload['name'] ?? null,
        ];
    }

    private function jwtHeader(string $jwt): array
    {
        $parts = explode('.', $jwt);

        if (count($parts) !== 3) {
            throw ValidationException::withMessages(['id_token' => 'Format token tidak valid.']);
        }

        return json_decode(base64_decode(strtr($parts[0], '-_', '+/')), true) ?: [];
    }

    private function appleKey(?string $kid): Key
    {
        $keys = Cache::remember('apple.jwks', now()->addHour(), function () {
            $response = Http::timeout(10)->get('https://appleid.apple.com/auth/keys');

            if ($response->failed()) {
                return [];
            }

            return collect($response->json('keys', []))
                ->mapWithKeys(fn (array $jwk) => [$jwk['kid'] => $jwk])
                ->all();
        });

        $jwk = $kid ? ($keys[$kid] ?? null) : null;

        if (! $jwk) {
            throw ValidationException::withMessages(['id_token' => 'Kunci verifikasi Apple tidak ditemukan.']);
        }

        return new Key(
            JWK::parseKey($jwk, 'RS256'),
            'RS256',
        );
    }
}
