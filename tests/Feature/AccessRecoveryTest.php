<?php

namespace Tests\Feature;

use App\Models\AccessRecoveryRequest;
use App\Models\BlacklistedIp;
use App\Models\SecuritySetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\UsesSecurityDevice;

class AccessRecoveryTest extends TestCase
{
    use RefreshDatabase, UsesSecurityDevice;

    public function test_blocked_visitor_can_contact_admin_and_admin_can_restore_access(): void
    {
        $this->useSecurityDevice('blocked-visitor');
        $this->setting('risk_challenge_threshold', 99);
        $this->setting('risk_block_threshold', 99);
        $block = $this->blockLocalhost();

        $this->get(route('login'))->assertOk();
        $this->get(route('register'))->assertStatus(429)->assertSee('Contact admin for review');
        $this->get(route('access-help'))->assertOk()->assertSee('Contact an admin');
        $this->post(route('access-help.store'), [
            'contact_email' => 'visitor@example.test',
            'message' => 'I mistyped my password while testing.',
        ])->assertRedirect(route('access-help'));

        $recovery = AccessRecoveryRequest::firstOrFail();
        $this->assertSame($block->id, $recovery->blacklisted_ip_id);
        $this->assertSame('127.0.0.1', $recovery->ip_address);
        $this->assertSame('visitor@example.test', $recovery->contact_email);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.alerts.index'))
            ->assertOk()->assertSee('visitor@example.test')->assertSee('I mistyped my password');
        $this->getJson(route('admin.alerts.summary'))->assertJsonPath('unreviewed', 1);
        $this->post(route('admin.alerts.recovery.acknowledge', $recovery))->assertRedirect();
        $this->assertNotNull($recovery->fresh()->reviewed_at);
        $this->assertTrue($block->fresh()->is_active);

        $this->delete(route('admin.blacklist.destroy', $block), ['note' => 'Verified false positive'])->assertRedirect();
        $this->assertFalse($block->fresh()->is_active);
        $this->assertNotNull($recovery->fresh()->resolved_at);
        $this->assertNotNull($block->fresh()->login_request_reset_id);

        $this->post(route('logout'))->assertRedirect();
        $this->get(route('login'))->assertOk()->assertDontSee('Behind this form');
    }

    public function test_recovery_form_has_a_per_ip_submission_cap_and_does_not_accept_password_field(): void
    {
        $this->useSecurityDevice('recovery-visitor');
        $this->blockLocalhost();

        foreach (range(1, 3) as $attempt) {
            $this->post(route('access-help.store'), [
                'contact_email' => "visitor{$attempt}@example.test",
            ])->assertRedirect(route('access-help'));
        }
        $this->post(route('access-help.store'), [
            'contact_email' => 'visitor4@example.test',
        ])->assertSessionHasErrors('contact_email');
        $this->assertSame(3, AccessRecoveryRequest::count());

        $this->post(route('access-help.store'), [
            'contact_email' => 'bot@example.test',
            'website' => 'spam',
        ])->assertSessionHasErrors('website');
        $this->assertSame(3, AccessRecoveryRequest::count());
    }

    private function blockLocalhost(): BlacklistedIp
    {
        return BlacklistedIp::create([
            'ip_address' => '127.0.0.1',
            'reason' => 'Testing block',
            'risk_level' => 'high',
            'starts_at' => now(),
            'ends_at' => now()->addHour(),
            'is_active' => true,
        ]);
    }

    private function setting(string $key, int $value): void
    {
        SecuritySetting::create(['key' => $key, 'label' => $key, 'value' => $value, 'unit' => 'count']);
    }
}
