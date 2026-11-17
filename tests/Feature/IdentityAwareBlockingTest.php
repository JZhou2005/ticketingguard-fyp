<?php

namespace Tests\Feature;

use App\Models\BlacklistedIp;
use App\Models\RequestLog;
use App\Models\SecurityAllowlistEntry;
use App\Models\SecurityBlock;
use App\Models\SecurityDevice;
use App\Models\SecurityEvent;
use App\Models\SecuritySetting;
use App\Models\User;
use App\Services\PruneSecurityData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;
use Tests\UsesSecurityDevice;

class IdentityAwareBlockingTest extends TestCase
{
    use RefreshDatabase, UsesSecurityDevice;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_innocent_browser_on_same_ip_stays_accessible_and_device_block_expires(): void
    {
        Carbon::setTestNow('2026-11-17 10:00:00');
        $this->relaxAdaptiveRules();
        $this->setting('failed_login_limit', 5);
        $this->setting('login_attempt_limit', 100);
        $this->setting('login_window_minutes', 5);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.42']);

        $this->useSecurityDevice('attacker');
        foreach (range(1, 5) as $attempt) {
            $this->post('/login', ['email' => 'missing@example.test', 'password' => 'incorrect']);
        }

        $block = SecurityBlock::effective()->where('scope', 'device')->firstOrFail();
        $this->assertSame('2026-11-17 11:00:00', $block->blocked_until->format('Y-m-d H:i:s'));
        $this->get('/')->assertStatus(429)->assertHeader('Retry-After', '3600')
            ->assertSee('Device block #'.$block->id);
        User::factory()->create(['email' => 'innocent@example.test']);
        $this->useSecurityDevice('innocent')->get('/')->assertOk();
        $this->post('/login', ['email' => 'innocent@example.test', 'password' => 'password'])
            ->assertRedirect();
        $this->assertAuthenticated();
        $this->post('/logout')->assertRedirect();
        $this->assertDatabaseCount('blacklisted_ips', 0);

        Carbon::setTestNow('2026-11-17 10:59:59');
        $this->useSecurityDevice('attacker')->get('/')->assertStatus(429);
        Carbon::setTestNow('2026-11-17 11:00:01');
        $this->get('/')->assertOk();
        $this->assertSame(0, SecurityBlock::effective()->count());
    }

    public function test_trusted_device_skips_automatic_ip_block_but_new_device_does_not(): void
    {
        Carbon::setTestNow('2026-11-17 10:00:00');
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.50']);
        User::factory()->create(['email' => 'trusted@example.test']);
        $this->useSecurityDevice('trusted')->post('/login', [
            'email' => 'trusted@example.test', 'password' => 'password',
        ])->assertRedirect();
        $this->post('/logout')->assertRedirect();

        Carbon::setTestNow('2026-11-17 10:00:01');
        BlacklistedIp::create([
            'ip_address' => '203.0.113.50',
            'reason' => 'Several abusive devices', 'rule_code' => 'multi_identity_abuse',
            'risk_level' => 'high', 'starts_at' => now(),
            'ends_at' => now()->addMinutes(15), 'is_active' => true,
        ]);
        $this->useSecurityDevice('trusted')->get('/')->assertOk();
        $this->useSecurityDevice('new-browser')->get('/')->assertStatus(429);
    }

    public function test_many_fresh_abusive_device_ids_can_escalate_to_a_short_ip_block(): void
    {
        Carbon::setTestNow('2026-11-17 10:00:00');
        $this->relaxAdaptiveRules();
        $this->setting('failed_login_limit', 99);
        $this->setting('login_attempt_limit', 100);
        $this->setting('login_window_minutes', 5);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.60']);

        foreach (range(1, 5) as $device) {
            $this->useSecurityDevice('rotating-'.$device);
            foreach (range(1, 2) as $attempt) {
                $this->post('/login', ['email' => 'missing@example.test', 'password' => 'incorrect']);
            }
        }

        $block = BlacklistedIp::effective()->where('ip_address', '203.0.113.60')->firstOrFail();
        $this->assertSame('multi_identity_failed_login', $block->rule_code);
        $this->assertSame('2026-11-17 10:15:00', $block->ends_at->format('Y-m-d H:i:s'));
        $this->assertSame(5, SecurityDevice::count());
        $this->useSecurityDevice('sixth')->get('/')->assertStatus(429);
        Carbon::setTestNow('2026-11-17 10:15:01');
        $this->get('/')->assertOk();
        $this->assertSame(0, BlacklistedIp::effective()->count());
    }

    public function test_railway_edge_ip_ignores_spoofed_forwarded_for_header(): void
    {
        config()->set('security.client_ip_source', 'railway_edge');
        $this->withServerVariables(['REMOTE_ADDR' => '100.64.0.2'])
            ->withHeaders(['X-Real-IP' => '198.51.100.24', 'X-Forwarded-For' => '1.2.3.4'])
            ->get('/')->assertOk();

        $this->assertSame('198.51.100.24', RequestLog::latest()->firstOrFail()->ip_address);
        $this->assertSame('198.51.100.24', SecurityDevice::firstOrFail()->first_ip_address);
    }

    public function test_admin_must_provide_note_to_reverse_block_and_action_is_audited(): void
    {
        $this->useSecurityDevice('subject')->get('/')->assertOk();
        $device = SecurityDevice::firstOrFail();
        $block = SecurityBlock::create([
            'scope' => 'device', 'security_device_id' => $device->id,
            'rule_code' => 'test', 'reason' => 'Test', 'starts_at' => now(),
            'blocked_until' => now()->addHour(),
        ]);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->useSecurityDevice('admin')->actingAs($admin);

        $this->get(route('admin.blocks.show', $block))->assertOk()
            ->assertSee('DECISION HINT')->assertSee('Devices on');

        $this->delete(route('admin.blocks.destroy', $block))->assertSessionHasErrors('note');
        $this->assertNull($block->fresh()->released_at);
        $this->delete(route('admin.blocks.destroy', $block), ['note' => 'Reviewed and cleared'])->assertRedirect();
        $this->assertNotNull($block->fresh()->released_at);
        $this->get(route('admin.blocks.show', $block))->assertOk()->assertSee('Status: Released');
        $event = SecurityEvent::where('event_type', 'security_block_removed')->firstOrFail();
        $this->assertSame($admin->id, $event->user_id);
        $this->assertSame('Reviewed and cleared', $event->metadata['admin_note']);
    }

    public function test_old_detailed_request_logs_are_pruned_and_new_requests_do_not_store_raw_user_agent(): void
    {
        Carbon::setTestNow('2026-11-17 10:00:00');
        $this->useSecurityDevice('privacy')->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0')
            ->get('/')->assertOk();
        $newLog = RequestLog::firstOrFail();
        $this->assertNull($newLog->user_agent);
        $this->assertSame('Chrome', $newLog->browser_family);

        $oldLog = RequestLog::create([
            'ip_address' => '203.0.113.4', 'endpoint' => '/', 'method' => 'GET',
            'status_code' => 200, 'user_agent' => 'legacy detailed user agent',
        ]);
        $oldLog->forceFill(['created_at' => now()->subDays(31)])->save();
        app(PruneSecurityData::class)->run();

        $this->assertDatabaseMissing('request_logs', ['id' => $oldLog->id]);
        $this->assertDatabaseHas('request_logs', ['id' => $newLog->id]);
    }

    public function test_extending_a_block_adds_time_without_shortening_the_existing_expiry(): void
    {
        Carbon::setTestNow('2026-11-17 10:00:00');
        $this->useSecurityDevice('subject')->get('/')->assertOk();
        $device = SecurityDevice::firstOrFail();
        $block = SecurityBlock::create([
            'scope' => 'device', 'security_device_id' => $device->id,
            'rule_code' => 'test', 'reason' => 'Test', 'starts_at' => now(),
            'blocked_until' => now()->addHour(),
        ]);
        $ipBlock = BlacklistedIp::create([
            'ip_address' => '203.0.113.80', 'reason' => 'Test', 'risk_level' => 'high',
            'starts_at' => now(), 'ends_at' => now()->addHour(), 'is_active' => true,
        ]);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->useSecurityDevice('admin')->actingAs($admin);

        $this->post(route('admin.blocks.extend', $block), [
            'duration_minutes' => '30', 'note' => 'Reviewed and extended',
        ])->assertRedirect();
        $this->post(route('admin.blacklist.extend', $ipBlock), [
            'duration_minutes' => '30', 'note' => 'Reviewed and extended',
        ])->assertRedirect();

        $this->assertSame('2026-11-17 11:30:00', $block->fresh()->blocked_until->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-17 11:30:00', $ipBlock->fresh()->ends_at->format('Y-m-d H:i:s'));
    }

    public function test_admin_form_duration_strings_create_blocks_and_allowlist_entries(): void
    {
        Carbon::setTestNow('2026-11-17 10:00:00');
        $this->useSecurityDevice('subject')->get('/')->assertOk();
        $device = SecurityDevice::firstOrFail();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->useSecurityDevice('admin')->actingAs($admin);

        $this->post(route('admin.blocks.device', $device), [
            'duration_minutes' => '60', 'note' => 'Reviewed device activity',
        ])->assertRedirect();
        $block = SecurityBlock::where('security_device_id', $device->id)->firstOrFail();
        $this->assertSame('2026-11-17 11:00:00', $block->blocked_until->format('Y-m-d H:i:s'));

        $this->post(route('admin.allowlist.store'), [
            'scope' => 'device', 'security_device_id' => $device->id,
            'duration_minutes' => '30', 'note' => 'Reviewed false positive',
        ])->assertRedirect();
        $entry = SecurityAllowlistEntry::where('security_device_id', $device->id)->firstOrFail();
        $this->assertSame('2026-11-17 10:30:00', $entry->expires_at->format('Y-m-d H:i:s'));
    }

    public function test_admin_block_list_shows_active_blocks_before_released_history(): void
    {
        $firstDevice = SecurityDevice::create([
            'token_hash' => str_repeat('a', 64), 'first_seen_at' => now(), 'last_seen_at' => now(),
        ]);
        $secondDevice = SecurityDevice::create([
            'token_hash' => str_repeat('b', 64), 'first_seen_at' => now(), 'last_seen_at' => now(),
        ]);
        $released = SecurityBlock::create([
            'scope' => 'device', 'security_device_id' => $firstDevice->id,
            'rule_code' => 'manual', 'reason' => 'Released', 'starts_at' => now(),
            'blocked_until' => now()->addHour(), 'released_at' => now(),
        ]);
        $active = SecurityBlock::create([
            'scope' => 'device', 'security_device_id' => $secondDevice->id,
            'rule_code' => 'adaptive_score', 'reason' => 'Active', 'starts_at' => now(),
            'blocked_until' => now()->addHour(),
        ]);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->useSecurityDevice('admin')->actingAs($admin)
            ->get(route('admin.blacklist'))->assertOk()
            ->assertSeeInOrder(['Block #'.$active->id, 'Block #'.$released->id])
            ->assertSee('Review / unblock')->assertSee('View history');
    }

    public function test_releasing_correct_device_block_resets_prior_risk_signals(): void
    {
        $this->useSecurityDevice('affected')->get('/')->assertOk();
        $device = SecurityDevice::firstOrFail();
        foreach (range(1, 5) as $attempt) {
            SecurityEvent::create([
                'security_device_id' => $device->id, 'ip_address' => '127.0.0.1',
                'event_type' => 'login_failure', 'severity' => 'medium', 'description' => 'Test failure',
            ]);
        }
        foreach (range(1, 2) as $attempt) {
            SecurityEvent::create([
                'security_device_id' => $device->id, 'ip_address' => '127.0.0.1',
                'event_type' => 'rate_limit_trigger', 'severity' => 'medium', 'description' => 'Test limit',
            ]);
        }
        $block = SecurityBlock::create([
            'scope' => 'device', 'security_device_id' => $device->id,
            'rule_code' => 'adaptive_score', 'reason' => 'Test',
            'starts_at' => now(), 'blocked_until' => now()->addHour(),
        ]);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->useSecurityDevice('admin')->actingAs($admin)
            ->delete(route('admin.blocks.destroy', $block), ['note' => 'Reviewed and restored'])->assertRedirect();
        $this->post('/logout')->assertRedirect();

        $this->useSecurityDevice('affected')->get('/login')->assertOk();
        $this->assertSame(0, SecurityBlock::effective()->where('security_device_id', $device->id)->count());
    }

    private function relaxAdaptiveRules(): void
    {
        $this->setting('risk_challenge_threshold', 99);
        $this->setting('risk_block_threshold', 99);
    }

    private function setting(string $key, int $value): void
    {
        SecuritySetting::create(['key' => $key, 'label' => $key, 'value' => $value, 'unit' => 'test']);
    }
}
