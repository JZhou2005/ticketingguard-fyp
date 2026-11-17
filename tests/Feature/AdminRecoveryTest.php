<?php

namespace Tests\Feature;

use App\Models\AdminAlert;
use App\Models\SecurityBlock;
use App\Models\SecurityEvent;
use App\Models\SecuritySetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\UsesSecurityDevice;

class AdminRecoveryTest extends TestCase
{
    use RefreshDatabase, UsesSecurityDevice;

    public function test_five_failed_logins_create_one_admin_alert_and_admin_can_restore_access(): void
    {
        $this->useSecurityDevice('admin-recovery-attacker');
        $this->setting('failed_login_limit', 5);
        $this->setting('login_window_minutes', 5);
        $this->setting('login_attempt_limit', 10);
        $this->setting('blacklist_duration_minutes', 60);
        $this->setting('risk_challenge_threshold', 99);
        $this->setting('risk_block_threshold', 99);
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'user', 'email' => 'customer@example.test']);

        foreach (range(1, 5) as $attempt) {
            $this->post(route('login.attempt'), [
                'email' => $customer->email,
                'password' => 'incorrect-password',
            ])->assertRedirect();
        }

        $block = SecurityBlock::query()->where('scope', 'device')->firstOrFail();
        $this->assertTrue($block->blocked_until->isFuture());
        $this->assertDatabaseCount('blacklisted_ips', 0);
        $this->assertSame(1, AdminAlert::count());
        $this->assertSame(5, AdminAlert::firstOrFail()->failed_attempts);
        $this->get('/login')->assertOk();
        $this->get('/')->assertStatus(429);

        // A previously signed-in administrator can review a shared-IP block.
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()->assertSee('Failed-login blocks');
        $this->get(route('admin.alerts.index'))
            ->assertOk()->assertSee('customer@example.test')->assertSee('unverified');
        $this->getJson(route('admin.alerts.summary'))->assertOk()->assertJsonPath('unreviewed', 1);

        $alert = AdminAlert::firstOrFail();
        $this->post(route('admin.alerts.acknowledge', $alert))->assertRedirect();
        $this->getJson(route('admin.alerts.summary'))->assertJsonPath('unreviewed', 0);
        $this->assertNull($block->fresh()->released_at);

        $this->delete(route('admin.blocks.destroy', $block), ['note' => 'Verified this is my demo device'])->assertRedirect();
        $this->assertNotNull($block->fresh()->released_at);
        $this->assertNotNull($alert->fresh()->resolved_at);
        $this->assertNotNull($block->fresh()->event_reset_id);
        $this->assertSame(5, SecurityEvent::query()->where('event_type', 'login_failure')->count());

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->post(route('login.attempt'), [
            'email' => $customer->email,
            'password' => 'password',
        ])->assertRedirect(route('items.index'));
        $this->post(route('logout'))->assertRedirect(route('login'));

        foreach (range(1, 4) as $attempt) {
            $this->post(route('login.attempt'), [
                'email' => $customer->email,
                'password' => 'still-wrong',
            ])->assertRedirect();
            $this->assertSame(0, SecurityBlock::effective()->count());
        }
        $this->post(route('login.attempt'), [
            'email' => $customer->email,
            'password' => 'still-wrong',
        ])->assertRedirect();
        $this->assertSame(1, SecurityBlock::effective()->count());
        $this->assertSame(2, AdminAlert::count());
    }

    public function test_only_admin_can_view_account_details_without_password_hash(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'user', 'name' => 'Test Customer']);

        $this->actingAs($customer)->get(route('admin.users.index'))->assertForbidden();
        $this->get(route('admin.users.show', $customer))->assertForbidden();

        $this->actingAs($admin)->get(route('admin.users.index', ['search' => 'Test Customer']))
            ->assertOk()->assertSee($customer->email);
        $this->get(route('admin.users.show', $customer))
            ->assertOk()->assertSee($customer->email)->assertSee('Last successful login')
            ->assertDontSee($customer->password);
    }

    private function setting(string $key, int $value): void
    {
        SecuritySetting::create(['key' => $key, 'label' => $key, 'value' => $value, 'unit' => 'count']);
    }
}
