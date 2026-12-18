<?php

namespace Tests;

use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    /**
     * Freeze the clock for both mutable and immutable Carbon instances (UTC).
     */
    protected function setNow(string $dateTime): void
    {
        $now = CarbonImmutable::parse($dateTime, 'UTC');
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function makeUser(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->wasRecentlyCreated = false;

        return $user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function actingAsStudent(array $attributes = [], ?User $user = null): User
    {
        $user ??= $this->makeUser($attributes);
        $this->actingAs($user, 'web');

        return $user;
    }

    /**
     * A valid settings payload. Defaults mirror the initial policy.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function policyPayload(array $overrides = []): array
    {
        return array_merge([
            'required_minutes' => 486 * 60,
            'start_date' => '2026-01-01',
            'target_end_date' => null,
            'workdays' => [1, 2, 3, 4, 5],
            'shift_start' => null,
            'shift_end' => null,
            'timezone' => 'Asia/Manila',
            'break_policy' => 'fixed',
            'fixed_break_minutes' => 60,
            'breaks_deductible' => true,
            'grace_minutes' => 0,
            'rounding_mode' => 'none',
            'rounding_increment_minutes' => 15,
            'daily_regular_minutes' => 480,
            'overtime_enabled' => false,
        ], $overrides);
    }

    /**
     * Build a payload from the currently active policy (so only explicit overrides count as changes).
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function payloadFromActive(array $overrides = []): array
    {
        $active = $this->getJson('/api/settings')->json('data.active');

        return array_merge([
            'required_minutes' => $active['required_minutes'],
            'start_date' => $active['start_date'],
            'target_end_date' => $active['target_end_date'],
            'workdays' => $active['workdays'],
            'shift_start' => $active['shift_start'],
            'shift_end' => $active['shift_end'],
            'timezone' => $active['timezone'],
            'break_policy' => $active['break_policy'],
            'fixed_break_minutes' => $active['fixed_break_minutes'],
            'breaks_deductible' => $active['breaks_deductible'],
            'grace_minutes' => $active['grace_minutes'],
            'rounding_mode' => $active['rounding_mode'],
            'rounding_increment_minutes' => $active['rounding_increment_minutes'],
            'daily_regular_minutes' => $active['daily_regular_minutes'],
            'overtime_enabled' => $active['overtime_enabled'],
        ], $overrides);
    }

    protected function timestamp(string $utc): int
    {
        return CarbonImmutable::parse($utc, 'UTC')->getTimestamp();
    }
}
