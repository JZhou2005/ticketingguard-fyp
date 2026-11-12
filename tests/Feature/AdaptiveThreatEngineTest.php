<?php

namespace Tests\Feature;

use App\Models\RequestLog;
use App\Models\SecurityEvent;
use App\Models\SecuritySetting;
use App\Models\ThreatAssessment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdaptiveThreatEngineTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_critical_adaptive_score_temporarily_blacklists_source(): void
    {
        $this->setting('risk_block_threshold', 9);
        $this->setting('blacklist_duration_minutes', 60);

        foreach (range(1, 3) as $trigger) {
            SecurityEvent::create([
                'ip_address' => '127.0.0.1',
                'event_type' => 'rate_limit_trigger',
                'severity' => 'medium',
                'description' => 'Synthetic rate-limit trigger for adaptive engine testing.',
            ]);
        }

        $this->get('/')->assertForbidden();

        $this->assertDatabaseHas('threat_assessments', [
            'score' => 9,
            'risk_level' => 'critical',
            'recommended_action' => 'block',
        ]);
        $this->assertDatabaseHas('blacklisted_ips', [
            'ip_address' => '127.0.0.1',
            'risk_level' => 'critical',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('security_events', ['event_type' => 'adaptive_block']);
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
