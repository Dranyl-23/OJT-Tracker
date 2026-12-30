<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\OjtPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_show_creates_initial_policy_with_documented_defaults(): void
    {
        $user = $this->actingAsStudent();

        $response = $this->getJson('/api/settings')->assertOk();

        $response->assertJsonPath('data.active.version', 1)
            ->assertJsonPath('data.active.required_minutes', 486 * 60)
            ->assertJsonPath('data.active.prior_rendered_minutes', 0)
            ->assertJsonPath('data.active.start_date', CarbonImmutable::now('Asia/Manila')->toDateString())
            ->assertJsonPath('data.active.target_end_date', null)
            ->assertJsonPath('data.active.workdays', [1, 2, 3, 4, 5])
            ->assertJsonPath('data.active.shift_start', null)
            ->assertJsonPath('data.active.shift_end', null)
            ->assertJsonPath('data.active.timezone', 'Asia/Manila')
            ->assertJsonPath('data.active.break_policy', 'fixed')
            ->assertJsonPath('data.active.fixed_break_minutes', 60)
            ->assertJsonPath('data.active.breaks_deductible', true)
            ->assertJsonPath('data.active.grace_minutes', 0)
            ->assertJsonPath('data.active.rounding_mode', 'none')
            ->assertJsonPath('data.active.rounding_increment_minutes', 15)
            ->assertJsonPath('data.active.daily_regular_minutes', 480)
            ->assertJsonPath('data.active.overtime_enabled', false);

        $this->assertCount(1, $response->json('data.history'));
        $this->assertSame(1, OjtPolicy::where('user_id', $user->id)->count());
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_saving_identical_settings_creates_no_new_version_and_no_audit_entry(): void
    {
        $user = $this->actingAsStudent();

        $payload = $this->payloadFromActive();

        $this->putJson('/api/settings', $payload)
            ->assertOk()
            ->assertJsonPath('meta.created', false)
            ->assertJsonPath('data.active.version', 1);

        $this->assertSame(1, OjtPolicy::where('user_id', $user->id)->count());
        $this->assertSame(0, AuditLog::where('action', 'settings.policy_version_created')->count());
    }

    public function test_identical_save_response_message_explains_no_changes(): void
    {
        $this->actingAsStudent();

        $response = $this->putJson('/api/settings', $this->payloadFromActive())->assertOk();

        $this->assertFalse($response->json('meta.created'));
        $this->assertStringContainsString('No changes detected', $response->json('meta.message'));
        $this->assertSame(1, $response->json('data.active.version'));
    }

    public function test_reordered_workdays_are_normalized_and_do_not_create_a_version(): void
    {
        $this->actingAsStudent();

        $payload = $this->payloadFromActive(['workdays' => [5, 3, 1, 4, 2]]);

        $this->putJson('/api/settings', $payload)
            ->assertOk()
            ->assertJsonPath('meta.created', false)
            ->assertJsonPath('data.active.workdays', [1, 2, 3, 4, 5]);
    }

    public function test_unchanged_optional_fields_normalize_empty_strings_to_null(): void
    {
        $this->actingAsStudent();

        $payload = $this->payloadFromActive(['shift_start' => '', 'shift_end' => '', 'target_end_date' => '']);

        $this->putJson('/api/settings', $payload)
            ->assertOk()
            ->assertJsonPath('meta.created', false)
            ->assertJsonPath('data.active.shift_start', null)
            ->assertJsonPath('data.active.shift_end', null)
            ->assertJsonPath('data.active.target_end_date', null);
    }

    public function test_changing_settings_creates_a_new_immutable_version_and_audit_entry(): void
    {
        $user = $this->actingAsStudent();

        $this->getJson('/api/settings')->assertOk();

        $response = $this->putJson('/api/settings', $this->payloadFromActive([
            'required_minutes' => 500 * 60,
            'grace_minutes' => 10,
        ]));

        $response->assertOk()
            ->assertJsonPath('meta.created', true)
            ->assertJsonPath('data.active.version', 2)
            ->assertJsonPath('data.active.required_minutes', 500 * 60)
            ->assertJsonPath('data.active.grace_minutes', 10);

        $this->assertStringContainsString('v2', $response->json('meta.message'));

        $history = $response->json('data.history');
        $this->assertCount(2, $history);
        $this->assertSame([2, 1], array_column($history, 'version'));
        $this->assertSame(500 * 60, $history[0]['required_minutes']);
        $this->assertSame(10, $history[0]['grace_minutes']);
        $this->assertSame(486 * 60, $history[1]['required_minutes']);
        $this->assertSame(0, $history[1]['grace_minutes']);

        $v1 = OjtPolicy::where('user_id', $user->id)->where('version', 1)->sole();
        $this->assertSame(486 * 60, $v1->required_minutes);
        $this->assertSame(0, $v1->grace_minutes);

        $audit = AuditLog::where('action', 'settings.policy_version_created')->sole();
        $this->assertSame($user->id, $audit->actor_id);
        $this->assertSame(486 * 60, $audit->before['required_minutes']);
        $this->assertSame(0, $audit->before['grace_minutes']);
        $this->assertSame(500 * 60, $audit->after['required_minutes']);
        $this->assertSame(10, $audit->after['grace_minutes']);
        $this->assertSame($user->id, $audit->user_id);
    }

    public function test_history_endpoint_returns_versions_newest_first(): void
    {
        $user = $this->actingAsStudent();

        $this->putJson('/api/settings', $this->payloadFromActive(['required_minutes' => 400 * 60]))->assertOk();
        $this->putJson('/api/settings', $this->payloadFromActive(['required_minutes' => 450 * 60]))->assertOk();

        $response = $this->getJson('/api/settings/history')->assertOk();

        $this->assertSame([3, 2, 1], array_column($response->json('data'), 'version'));
        $this->assertSame([450 * 60, 400 * 60, 486 * 60], array_column($response->json('data'), 'required_minutes'));
        $this->assertSame(1, OjtPolicy::where('user_id', $user->id)->where('version', 1)->count());
    }

    public function test_policy_versions_are_isolated_per_user(): void
    {
        $userA = $this->actingAsStudent();
        $this->putJson('/api/settings', $this->payloadFromActive(['required_minutes' => 100 * 60]))->assertOk();

        $this->assertSame(2, OjtPolicy::where('user_id', $userA->id)->count());

        $this->actingAs($this->makeUser(), 'web');

        $response = $this->getJson('/api/settings')->assertOk();
        $response->assertJsonPath('data.active.version', 1)
            ->assertJsonPath('data.active.required_minutes', 486 * 60);

        $this->assertCount(1, $response->json('data.history'));

        $this->getJson('/api/settings/history')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_accepts_valid_optional_schedule_and_policy_fields(): void
    {
        $this->actingAsStudent();

        $response = $this->putJson('/api/settings', $this->payloadFromActive([
            'required_minutes' => 10 * 60,
            'start_date' => '2026-01-05',
            'target_end_date' => '2026-06-30',
            'workdays' => [6, 1, 2, 3, 4, 5],
            'shift_start' => '08:00',
            'shift_end' => '17:00',
            'timezone' => 'Asia/Tokyo',
            'break_policy' => 'manual',
            'fixed_break_minutes' => 0,
            'breaks_deductible' => false,
            'grace_minutes' => 15,
            'rounding_mode' => 'ceiling',
            'rounding_increment_minutes' => 30,
            'daily_regular_minutes' => 420,
            'overtime_enabled' => true,
        ]));

        $response->assertOk()->assertJsonPath('meta.created', true);

        $response->assertJsonPath('data.active.required_minutes', 600)
            ->assertJsonPath('data.active.start_date', '2026-01-05')
            ->assertJsonPath('data.active.target_end_date', '2026-06-30')
            ->assertJsonPath('data.active.workdays', [1, 2, 3, 4, 5, 6])
            ->assertJsonPath('data.active.shift_start', '08:00')
            ->assertJsonPath('data.active.shift_end', '17:00')
            ->assertJsonPath('data.active.timezone', 'Asia/Tokyo')
            ->assertJsonPath('data.active.break_policy', 'manual')
            ->assertJsonPath('data.active.fixed_break_minutes', 0)
            ->assertJsonPath('data.active.breaks_deductible', false)
            ->assertJsonPath('data.active.grace_minutes', 15)
            ->assertJsonPath('data.active.rounding_mode', 'ceiling')
            ->assertJsonPath('data.active.rounding_increment_minutes', 30)
            ->assertJsonPath('data.active.daily_regular_minutes', 420)
            ->assertJsonPath('data.active.overtime_enabled', true);
    }

    public function test_accepts_target_end_date_equal_to_start_date(): void
    {
        $this->actingAsStudent();

        $this->putJson('/api/settings', $this->payloadFromActive([
            'start_date' => '2026-03-01',
            'target_end_date' => '2026-03-01',
        ]))->assertOk()->assertJsonPath('data.active.target_end_date', '2026-03-01');
    }

    public function test_shifts_accept_boundary_times(): void
    {
        $this->actingAsStudent();

        foreach ([['00:00', '23:59'], ['23:00', '07:00']] as [$start, $end]) {
            $this->putJson('/api/settings', $this->payloadFromActive([
                'shift_start' => $start,
                'shift_end' => $end,
            ]))->assertOk()
                ->assertJsonPath('data.active.shift_start', $start)
                ->assertJsonPath('data.active.shift_end', $end);
        }
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidSettingsProvider(): array
    {
        return [
            'zero required minutes' => [['required_minutes' => 0], 'required_minutes'],
            'negative required minutes' => [['required_minutes' => -5], 'required_minutes'],
            'non numeric required minutes' => [['required_minutes' => 'abc'], 'required_minutes'],
            'negative prior rendered minutes' => [['prior_rendered_minutes' => -1], 'prior_rendered_minutes'],
            'prior rendered minutes above maximum' => [['prior_rendered_minutes' => 600001], 'prior_rendered_minutes'],
            'non numeric prior rendered minutes' => [['prior_rendered_minutes' => 'abc'], 'prior_rendered_minutes'],
            'missing start date' => [['start_date' => null], 'start_date'],
            'bad start date format' => [['start_date' => '01-01-2026'], 'start_date'],
            'target end before start' => [['target_end_date' => '2025-12-31'], 'target_end_date'],
            'bad target end format' => [['target_end_date' => '2026/06/30'], 'target_end_date'],
            'empty workdays' => [['workdays' => []], 'workdays'],
            'workday out of range' => [['workdays' => [1, 8]], 'workdays.1'],
            'workday zero' => [['workdays' => [0, 1]], 'workdays.0'],
            'duplicate workdays' => [['workdays' => [1, 1, 2]], 'workdays.0'],
            'workdays not an array' => [['workdays' => 5], 'workdays'],
            'shift start without shift end' => [['shift_start' => '09:00', 'shift_end' => null], 'shift_end'],
            'shift end without shift start' => [['shift_start' => null, 'shift_end' => '17:00'], 'shift_start'],
            'invalid shift time' => [['shift_start' => '25:00', 'shift_end' => '17:00'], 'shift_start'],
            'invalid timezone' => [['timezone' => 'Mars/Phobos'], 'timezone'],
            'missing timezone' => [['timezone' => null], 'timezone'],
            'invalid break policy' => [['break_policy' => 'flexible'], 'break_policy'],
            'negative fixed break' => [['fixed_break_minutes' => -1], 'fixed_break_minutes'],
            'fixed break above maximum' => [['fixed_break_minutes' => 721], 'fixed_break_minutes'],
            'non boolean breaks deductible' => [['breaks_deductible' => 'maybe'], 'breaks_deductible'],
            'negative grace' => [['grace_minutes' => -1], 'grace_minutes'],
            'grace above maximum' => [['grace_minutes' => 241], 'grace_minutes'],
            'invalid rounding mode' => [['rounding_mode' => 'up'], 'rounding_mode'],
            'zero rounding increment' => [['rounding_increment_minutes' => 0], 'rounding_increment_minutes'],
            'rounding increment above maximum' => [['rounding_increment_minutes' => 121], 'rounding_increment_minutes'],
            'zero daily regular' => [['daily_regular_minutes' => 0], 'daily_regular_minutes'],
            'daily regular above 24 hours' => [['daily_regular_minutes' => 1441], 'daily_regular_minutes'],
            'non boolean overtime' => [['overtime_enabled' => 'sometimes'], 'overtime_enabled'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidSettingsProvider')]
    public function test_invalid_settings_are_rejected_without_creating_a_version(array $overrides, string $errorKey): void
    {
        $user = $this->actingAsStudent();

        $payload = $this->payloadFromActive($overrides);
        $this->putJson('/api/settings', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errorKey);

        $this->assertSame(1, OjtPolicy::where('user_id', $user->id)->count());
        $this->assertSame(0, AuditLog::where('action', 'settings.policy_version_created')->count());
    }

    public function test_missing_required_fields_are_rejected(): void
    {
        $this->actingAsStudent();

        $this->putJson('/api/settings', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'required_minutes', 'start_date', 'workdays', 'timezone', 'break_policy',
                'fixed_break_minutes', 'breaks_deductible', 'grace_minutes', 'rounding_mode',
                'rounding_increment_minutes', 'daily_regular_minutes', 'overtime_enabled',
            ]);

        $this->assertDatabaseCount('ojt_policies', 0);
    }

    public function test_new_version_save_does_not_modify_earlier_version_timestamps(): void
    {
        $user = $this->actingAsStudent();
        $this->getJson('/api/settings')->assertOk();
        $original = OjtPolicy::where('user_id', $user->id)->where('version', 1)->sole()->toArray();

        $this->putJson('/api/settings', $this->payloadFromActive(['required_minutes' => 300 * 60]))->assertOk();

        $this->assertSame($original, OjtPolicy::where('user_id', $user->id)->where('version', 1)->sole()->toArray());
    }

    public function test_new_user_gets_a_fresh_default_policy_even_when_other_users_have_custom_ones(): void
    {
        $this->actingAsStudent();
        $this->putJson('/api/settings', $this->payloadFromActive(['required_minutes' => 60]))->assertOk();

        $this->actingAs($this->makeUser(), 'web');

        $this->assertDatabaseCount('ojt_policies', 2);
        $this->getJson('/api/settings')
            ->assertOk()
            ->assertJsonPath('data.active.version', 1)
            ->assertJsonPath('data.active.required_minutes', 486 * 60);
        $this->assertDatabaseCount('ojt_policies', 3);
    }

    public function test_prior_rendered_minutes_is_versioned_audited_and_preserved_when_omitted(): void
    {
        $user = $this->actingAsStudent();
        $this->getJson('/api/settings')->assertOk();

        $saved = $this->putJson('/api/settings', $this->payloadFromActive([
            'prior_rendered_minutes' => 210 * 60 + 30,
        ]))->assertOk();

        $saved->assertJsonPath('meta.created', true)
            ->assertJsonPath('data.active.version', 2)
            ->assertJsonPath('data.active.prior_rendered_minutes', 12630);

        $audit = AuditLog::where('action', 'settings.policy_version_created')->sole();
        $this->assertSame(0, $audit->before['prior_rendered_minutes']);
        $this->assertSame(12630, $audit->after['prior_rendered_minutes']);

        // Subsequent update omitting prior_rendered_minutes preserves 12630 instead of resetting to 0.
        $payloadWithoutPrior = $this->payloadFromActive(['grace_minutes' => 5]);
        unset($payloadWithoutPrior['prior_rendered_minutes']);

        $this->putJson('/api/settings', $payloadWithoutPrior)
            ->assertOk()
            ->assertJsonPath('meta.created', true)
            ->assertJsonPath('data.active.version', 3)
            ->assertJsonPath('data.active.prior_rendered_minutes', 12630)
            ->assertJsonPath('data.active.grace_minutes', 5);

        $this->assertSame(3, OjtPolicy::where('user_id', $user->id)->count());
    }
}
