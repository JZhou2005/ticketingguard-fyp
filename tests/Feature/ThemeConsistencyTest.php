<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\SecuritySetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThemeConsistencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_auth_and_admin_pages_share_the_ticketing_theme(): void
    {
        $this->get(route('home'))->assertOk()->assertSee('class="ticketing-theme home-page"', false);
        $this->get(route('login'))->assertOk()->assertSee('class="ticketing-theme"', false);
        $this->get(route('register'))->assertOk()->assertSee('class="ticketing-theme"', false);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()->assertSee('class="ticketing-theme"', false)
            ->assertSeeText('Security & access')->assertSeeText('Management')
            ->assertSee('admin-nav-menu');
        $this->get(route('admin.alerts.index'))
            ->assertOk()->assertSee('class="ticketing-theme"', false);
    }

    public function test_thresholds_are_grouped_and_saving_one_group_does_not_change_another(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $loginLimit = SecuritySetting::create(['key' => 'failed_login_limit', 'label' => 'Failed login limit', 'value' => 5, 'unit' => 'attempts', 'is_editable' => true]);
        $trafficLimit = SecuritySetting::create(['key' => 'general_request_limit', 'label' => 'General request limit', 'value' => 100, 'unit' => 'requests/min', 'is_editable' => true]);

        $this->actingAs($admin)->get(route('admin.settings'))
            ->assertOk()->assertSeeText('Account & login protection')
            ->assertSeeText('Request traffic & blocking')
            ->assertSeeText('Adaptive risk decisions')
            ->assertSee('settings-login')->assertSee('settings-traffic')->assertSee('settings-risk');

        $this->put(route('admin.settings.update'), ['settings' => [$loginLimit->id => 6]])->assertRedirect();
        $this->assertSame(6, $loginLimit->fresh()->value);
        $this->assertSame(100, $trafficLimit->fresh()->value);
    }
}
