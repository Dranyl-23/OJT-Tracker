<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\TwoFactorService;
use PHPUnit\Framework\TestCase;

class TwoFactorServiceTest extends TestCase
{
    public function test_secret_generation_qr_payload_and_recovery_code_format(): void
    {
        $service = new TwoFactorService;
        $secret = $service->generateSecret();

        $this->assertGreaterThanOrEqual(32, strlen($secret));
        $this->assertMatchesRegularExpression('/^[A-Z2-7]+$/', $secret);

        $user = new User(['name' => 'Test User', 'email' => 'student@example.com']);
        $qr = $service->qrPayload($user, $secret);

        $this->assertStringStartsWith('otpauth://totp/', $qr['otpauth_uri']);
        $this->assertStringContainsString($secret, $qr['otpauth_uri']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $qr['qr_data_uri']);

        $svg = base64_decode(substr($qr['qr_data_uri'], strlen('data:image/svg+xml;base64,')), true);
        $this->assertIsString($svg);
        $this->assertStringContainsString('<svg', $svg);

        $codes = $service->generateRecoveryCodes();
        $this->assertCount(8, $codes);
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^[A-Z0-9]{4}-[A-Z0-9]{4}$/', $code);
        }
    }
}
