<?php

namespace Tests\Feature;

use App\Models\RequestLog;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardLiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_snapshot_uses_the_selected_range_without_logging_its_own_poll(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        SecurityEvent::create(['ip_address' => '192.0.2.10', 'event_type' => 'login_failure',
            'severity' => 'high', 'description' => 'Failed login', 'metadata' => []]);
        $before = RequestLog::count();

        $this->actingAs($admin)->getJson(route('admin.dashboard.data', ['range' => 'today']))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.kpis.failed_logins.value', 1)
            ->assertJsonPath('data.event_mix.high', 1)
            ->assertJsonCount(1, 'data.recent_events');
        $this->assertSame($before, RequestLog::count());

        $this->getJson(route('admin.dashboard.data', ['range' => '7d']))
            ->assertOk()->assertJsonPath('data.range', '7d');
        $this->assertSame($before, RequestLog::count());
    }

    public function test_snapshot_rejects_invalid_ranges_and_non_admins(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'user']);

        $this->actingAs($admin)->getJson(route('admin.dashboard.data', ['range' => 'year']))
            ->assertUnprocessable();
        $this->actingAs($customer)->getJson(route('admin.dashboard.data'))
            ->assertForbidden();
    }
}
