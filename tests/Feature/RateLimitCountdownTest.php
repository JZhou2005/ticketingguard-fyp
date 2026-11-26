<?php

namespace Tests\Feature;

use App\Models\BlacklistedIp;
use App\Models\SecurityBlock;
use App\Models\SecurityDevice;
use App\Models\SecuritySetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;
use Tests\UsesSecurityDevice;

class RateLimitCountdownTest extends TestCase
{
    use RefreshDatabase, UsesSecurityDevice;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_short_device_block_exposes_its_real_expiry_and_review_link(): void
    {
        Carbon::setTestNow('2026-11-26 12:00:00');
        $this->useSecurityDevice('short-block')->get('/login')->assertOk();
        $device = SecurityDevice::firstOrFail();
        $block = SecurityBlock::create([
            'scope' => 'device', 'security_device_id' => $device->id,
            'rule_code' => 'test', 'reason' => 'Short test block',
            'starts_at' => now(), 'blocked_until' => now()->addSeconds(5),
        ]);

        $response = $this->get('/');

        $response->assertStatus(429)
            ->assertHeader('Retry-After', '5')
            ->assertSee('Try again in', false)
            ->assertSee('Contact admin for review')
            ->assertSee('data-countdown-expires="'.$block->blocked_until->toIso8601String().'"', false);
    }

    public function test_an_extended_block_uses_the_updated_server_expiry(): void
    {
        Carbon::setTestNow('2026-11-26 12:00:00');
        $this->useSecurityDevice('extended-block')->get('/login')->assertOk();
        $device = SecurityDevice::firstOrFail();
        $block = SecurityBlock::create([
            'scope' => 'device', 'security_device_id' => $device->id,
            'rule_code' => 'test', 'reason' => 'Extended test block',
            'starts_at' => now(), 'blocked_until' => now()->addSeconds(10),
        ]);
        $block->update(['blocked_until' => now()->addSeconds(90)]);
        $block->refresh();

        $this->get('/')->assertStatus(429)
            ->assertHeader('Retry-After', '90')
            ->assertSee('data-countdown-expires="'.$block->blocked_until->toIso8601String().'"', false);
    }

    public function test_multiple_active_subject_blocks_use_the_longest_expiry(): void
    {
        Carbon::setTestNow('2026-11-26 12:00:00');
        $user = User::factory()->create();
        $this->useSecurityDevice('multiple-blocks')->get('/login')->assertOk();
        $device = SecurityDevice::firstOrFail();
        $deviceBlock = SecurityBlock::create([
            'scope' => 'device', 'security_device_id' => $device->id,
            'rule_code' => 'test-device', 'reason' => 'Device block',
            'starts_at' => now(), 'blocked_until' => now()->addSeconds(10),
        ]);
        $accountBlock = SecurityBlock::create([
            'scope' => 'account', 'user_id' => $user->id,
            'rule_code' => 'test-account', 'reason' => 'Account block',
            'starts_at' => now(), 'blocked_until' => now()->addSeconds(90),
        ]);

        $this->actingAs($user)->get('/')->assertStatus(429)
            ->assertHeader('Retry-After', '90')
            ->assertSee('Account block #'.$accountBlock->id)
            ->assertSee('data-countdown-expires="'.$accountBlock->blocked_until->toIso8601String().'"', false);
        $this->assertNotSame($deviceBlock->id, $accountBlock->id);
    }

    public function test_indefinite_ip_block_has_no_fake_countdown(): void
    {
        $this->useSecurityDevice('indefinite-block')->get('/login')->assertOk();
        BlacklistedIp::create([
            'ip_address' => '127.0.0.1', 'reason' => 'Manual review required',
            'risk_level' => 'high', 'starts_at' => now(), 'ends_at' => null,
            'is_active' => true,
        ]);

        $this->get('/')->assertStatus(429)
            ->assertHeaderMissing('Retry-After')
            ->assertSee('Contact an administrator for review.')
            ->assertDontSee('Try again in', false);
    }

    public function test_expired_block_is_not_rendered_as_an_active_429(): void
    {
        Carbon::setTestNow('2026-11-26 12:00:00');
        $this->useSecurityDevice('expired-block')->get('/login')->assertOk();
        $device = SecurityDevice::firstOrFail();
        SecurityBlock::create([
            'scope' => 'device', 'security_device_id' => $device->id,
            'rule_code' => 'test', 'reason' => 'Expired test block',
            'starts_at' => now()->subMinute(), 'blocked_until' => now()->subSecond(),
        ]);

        $this->get('/')->assertOk();
    }

    public function test_request_rate_limit_page_also_exposes_a_server_expiry(): void
    {
        $this->setting('general_request_limit', 1);
        $this->setting('risk_challenge_threshold', 99);
        $this->setting('risk_block_threshold', 99);
        $this->useSecurityDevice('request-limit')->get('/login')->assertOk();

        $this->get('/login')->assertStatus(429)
            ->assertHeader('Retry-After', '60')
            ->assertSee('Try again in', false)
            ->assertSee('data-countdown-expires=', false);
    }

    private function setting(string $key, int $value): void
    {
        SecuritySetting::create(['key' => $key, 'label' => $key, 'value' => $value, 'unit' => 'test']);
    }
}
