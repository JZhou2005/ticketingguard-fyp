<?php

namespace Tests\Feature;

use App\Models\AdminAlert;
use App\Models\BlacklistedIp;
use App\Models\SecurityEvent;
use App\Models\SecuritySetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_five_failed_logins_create_one_admin_alert_and_admin_can_restore_access(): void
    {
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

        $block = BlacklistedIp::query()->where('ip_address', '127.0.0.1')->firstOrFail();
        $this->assertTrue($block->is_active);
        $this->assertSame(1, AdminAlert::count());
        $this->assertSame(5, AdminAlert::firstOrFail()->failed_attempts);
        $this->get('/login')->assertForbidden();

        // A previously signed-in administrator can review a shared-IP block.
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()->assertSee('Failed-login blocks');
        $this->get(route('admin.alerts.index'))
            ->assertOk()->assertSee('customer@example.test')->assertSee('unverified');
        $this->getJson(route('admin.alerts.summary'))->assertOk()->assertJsonPath('unreviewed', 1);

        $alert = AdminAlert::firstOrFail();
        $this->post(route('admin.alerts.acknowledge', $alert))->assertRedirect();
        $this->getJson(route('admin.alerts.summary'))->assertJsonPath('unreviewed', 0);
        $this->assertTrue($block->fresh()->is_active);

        $this->delete(route('admin.blacklist.destroy', $block))->assertRedirect();
        $this->assertFalse($block->fresh()->is_active);
        $this->assertNotNull($alert->fresh()->resolved_at);
        $this->assertNotNull($block->fresh()->login_failure_reset_event_id);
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
            $this->assertFalse($block->fresh()->is_active);
        }
        $this->post(route('login.attempt'), [
            'email' => $customer->email,
            'password' => 'still-wrong',
        ])->assertRedirect();
        $this->assertTrue($block->fresh()->is_active);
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
