<?php

namespace Tests\Feature;

use App\Models\RequestLog;
use App\Models\SecurityBlock;
use App\Models\SecurityEvent;
use App\Models\ThreatAssessment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AdminRemoteTablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_filtered_json_tables_keep_admin_authorization_and_do_not_log_reads(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'user']);
        $this->actingAs($customer)->getJson(route('admin.audit-logs'))->assertForbidden();
        SecurityEvent::create(['event_type' => 'login_failure', 'severity' => 'high',
            'ip_address' => '192.0.2.10', 'description' => 'Test failure']);
        ThreatAssessment::create(['ip_address' => '192.0.2.10', 'endpoint' => '/login',
            'method' => 'POST', 'score' => 8, 'risk_level' => 'high',
            'recommended_action' => 'challenge', 'signals' => []]);
        SecurityBlock::create(['scope' => 'account', 'user_id' => $customer->id,
            'rule_code' => 'manual', 'reason' => 'Test block',
            'starts_at' => now(), 'blocked_until' => now()->addHour()]);

        $this->actingAs($admin);
        $before = RequestLog::count();
        $this->getJson(route('admin.audit-logs', ['search' => 'login_failure']))
            ->assertOk()->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.rows.0.event', 'login_failure');
        $this->getJson(route('admin.risk-assessments', ['level' => 'high']))
            ->assertOk()->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.rows.0.score', 8);
        $this->getJson(route('admin.blacklist', ['status' => 'active']))
            ->assertOk()->assertJsonPath('data.block_total', 1)
            ->assertJsonPath('data.subjects.0.status', 'Active');
        $this->assertSame($before, RequestLog::count());

        $this->get(route('admin.risk-assessments'))->assertOk()->assertSee('Risk assessments');
        $this->getJson(route('admin.audit-logs', ['sort' => 'invalid']))->assertUnprocessable();
    }

    public function test_admin_read_limiter_returns_429_without_creating_a_block(): void
    {
        RateLimiter::for('admin-read', fn (Request $request) => Limit::perMinute(2)
            ->by('admin-test-'.$request->user()->id));
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $this->getJson(route('admin.dashboard.data'))->assertOk();
        $this->getJson(route('admin.audit-logs'))->assertOk();
        $this->getJson(route('admin.blacklist'))->assertStatus(429);
        $this->assertDatabaseCount('security_blocks', 0);
        $this->assertDatabaseCount('blacklisted_ips', 0);
    }
}
