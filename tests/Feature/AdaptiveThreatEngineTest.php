<?php

namespace Tests\Feature;

use App\Models\RequestLog;
use App\Models\SecurityEvent;
use App\Models\SecuritySetting;
use App\Models\ThreatAssessment;
use App\Models\User;
use App\Models\SecurityBlock;
use App\Models\SecurityDevice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\UsesSecurityDevice;

class AdaptiveThreatEngineTest extends TestCase
{
    use RefreshDatabase, UsesSecurityDevice;

    public function test_normal_request_records_low_risk_assessment_with_hashed_session_reference(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/items')->assertOk();

        $assessment = ThreatAssessment::orderByDesc('id')->firstOrFail();
        $requestLog = RequestLog::latest()->firstOrFail();

        $this->assertSame(0, $assessment->score);
        $this->assertSame('low', $assessment->risk_level);
        $this->assertSame('allow', $assessment->recommended_action);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $assessment->session_hash);
        $this->assertSame($assessment->session_hash, $requestLog->session_id);
    }

    public function test_repeated_login_failures_escalate_to_a_captcha_challenge_recommendation(): void
    {
        $this->useSecurityDevice('repeat-failures');
        $this->setting('failed_login_limit', 20);
        $this->setting('login_attempt_limit', 100);
        $this->setting('login_window_minutes', 5);

        foreach (range(1, 4) as $attempt) {
            $this->post('/login', [
                'email' => 'missing@example.test',
                'password' => 'WrongPass1',
            ]);
        }

        $assessment = ThreatAssessment::orderByDesc('id')->firstOrFail();

        $this->assertSame(6, $assessment->score);
        $this->assertSame('high', $assessment->risk_level);
        $this->assertSame('challenge', $assessment->recommended_action);
        $this->assertSame(['recent_failed_logins'], array_column($assessment->signals, 'name'));
        $this->assertSame(6, session('security_challenge.score'));
    }

    public function test_critical_adaptive_score_temporarily_blocks_device(): void
    {
        $this->useSecurityDevice('critical-device')->get('/')->assertOk();
        $deviceId = SecurityDevice::query()->firstOrFail()->id;
        $this->setting('risk_block_threshold', 9);
        $this->setting('blacklist_duration_minutes', 60);

        foreach (range(1, 3) as $trigger) {
            SecurityEvent::create([
                'ip_address' => '127.0.0.1',
                'security_device_id' => $deviceId,
                'event_type' => 'rate_limit_trigger',
                'severity' => 'medium',
                'description' => 'Synthetic rate-limit trigger for adaptive engine testing.',
            ]);
        }

        $this->get('/')->assertStatus(429);

        $this->assertDatabaseHas('threat_assessments', [
            'score' => 9,
            'risk_level' => 'critical',
            'recommended_action' => 'block',
        ]);
        $this->assertSame(1, SecurityBlock::effective()->where('security_device_id', $deviceId)->count());
        $this->assertDatabaseCount('blacklisted_ips', 0);
        $this->assertDatabaseHas('security_events', ['event_type' => 'device_block_added']);
    }

    private function setting(string $key, int $value): void
    {
        SecuritySetting::create([
            'key' => $key,
            'label' => str_replace('_', ' ', $key),
            'value' => $value,
            'unit' => 'test',
        ]);
    }
}
