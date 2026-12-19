<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Throwable;

/**
 * TOTP 2FA secret generation, offline SVG QR rendering, and single-use recovery codes.
 */
class TwoFactorService
{
    private const RECOVERY_CODE_COUNT = 8;

    private const ALPHANUM = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    private readonly Google2FA $totp;

    public function __construct(?Google2FA $totp = null)
    {
        $this->totp = $totp ?? new Google2FA;
    }

    public function generateSecret(): string
    {
        return $this->totp->generateSecretKey(32);
    }

    /**
     * Build the otpauth URI and a strict-CSP-safe inline base64 SVG QR data URI.
     *
     * @return array{otpauth_uri: string, qr_data_uri: string}
     */
    public function qrPayload(User $user, string $secret, ?string $issuer = null): array
    {
        if ($issuer === null) {
            $issuer = app()->bound('config')
                ? (string) config('app.name', 'OJT Duty Hours Tracker')
                : 'OJT Duty Hours Tracker';
        }
        $uri = $this->totp->getQRCodeUrl($issuer, $user->email, $secret);

        $writer = new Writer(new ImageRenderer(new RendererStyle(220, 2), new SvgImageBackEnd));
        $svg = $writer->writeString($uri);

        return [
            'otpauth_uri' => $uri,
            'qr_data_uri' => 'data:image/svg+xml;base64,'.base64_encode($svg),
        ];
    }

    /**
     * Verify a 6-digit TOTP code against the given Base32 secret, rejecting replayed codes.
     */
    public function verifyCode(User $user, string $secret, string $code): bool
    {
        $normalized = preg_replace('/\s+/', '', trim($code)) ?? '';
        if (! preg_match('/^\d{6}$/', $normalized)) {
            return false;
        }

        try {
            $valid = (bool) $this->totp->verifyKey($secret, $normalized, 1);
        } catch (Throwable) {
            return false;
        }

        if (! $valid) {
            return false;
        }

        // Prevent immediate replay of the same 6-digit token inside the active +/-30s window.
        $cacheKey = '2fa_used:'.$user->id.':'.sha1($normalized);
        try {
            if (! Cache::add($cacheKey, true, now()->addSeconds(90))) {
                return false;
            }
        } catch (Throwable) {
            // If cache store is unavailable in a degraded env, allow verified key once.
        }

        return true;
    }

    /**
     * Verify and consume a single-use recovery code safely under a row lock.
     */
    public function consumeRecoveryCode(User $user, string $candidate): bool
    {
        $normalizedCandidate = $this->normalizeRecovery($candidate);
        if (strlen($normalizedCandidate) < 8) {
            return false;
        }

        return DB::transaction(function () use ($user, $normalizedCandidate): bool {
            /** @var User|null $locked */
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->first();
            $codes = $locked?->two_factor_recovery_codes;

            if (! $locked || ! is_array($codes) || $codes === []) {
                return false;
            }

            $matchedIndex = null;
            foreach ($codes as $index => $stored) {
                $normalizedStored = $this->normalizeRecovery((string) $stored);
                if ($normalizedStored !== '' && hash_equals($normalizedStored, $normalizedCandidate)) {
                    $matchedIndex = $index;
                    break;
                }
            }

            if ($matchedIndex === null) {
                return false;
            }

            unset($codes[$matchedIndex]);
            $locked->two_factor_recovery_codes = array_values($codes);
            $locked->save();

            return true;
        });
    }

    /**
     * Generate 8 crisp 8-character single-use recovery codes formatted as XXXX-XXXX.
     *
     * @return array<int, string>
     */
    public function generateRecoveryCodes(): array
    {
        $alphabetLength = strlen(self::ALPHANUM);
        $codes = [];

        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $raw = '';
            for ($j = 0; $j < 8; $j++) {
                $raw .= self::ALPHANUM[random_int(0, $alphabetLength - 1)];
            }
            $codes[] = substr($raw, 0, 4).'-'.substr($raw, 4, 4);
        }

        return $codes;
    }

    private function normalizeRecovery(string $code): string
    {
        return strtoupper((string) preg_replace('/[^a-zA-Z0-9]/', '', trim($code)));
    }
}
