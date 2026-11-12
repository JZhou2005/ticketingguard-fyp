<?php

namespace Tests\Feature;

use App\Models\SecurityEvent;
use App\Models\SecuritySetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class AuthenticationSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_hashes_password_and_records_audit_event(): void
    {
        $response = $this->post('/register', [
            'name' => 'New User', 'email' => 'new@example.test',
            'password' => 'StrongPass1', 'password_confirmation' => 'StrongPass1',
        ]);
        $response->assertRedirect('/items');
        $user = User::where('email', 'new@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('StrongPass1', $user->password));
        $this->assertDatabaseHas('security_events', ['event_type' => 'registration', 'user_id' => $user->id]);
    }

    public function test_repeated_failed_logins_dynamically_blacklist_ip(): void
    {
        SecuritySetting::create(['key' => 'failed_login_limit', 'label' => 'Failed logins', 'value' => 3, 'unit' => 'attempts']);
        SecuritySetting::create(['key' => 'login_window_minutes', 'label' => 'Window', 'value' => 5, 'unit' => 'minutes']);
        SecuritySetting::create(['key' => 'login_attempt_limit', 'label' => 'Requests', 'value' => 10, 'unit' => 'requests']);
        SecuritySetting::create(['key' => 'blacklist_duration_minutes', 'label' => 'Duration', 'value' => 60, 'unit' => 'minutes']);
        foreach (range(1, 3) as $attempt) {
            $this->from('/login')->post('/login', ['email' => 'missing@example.test', 'password' => 'WrongPass1']);
        }
        $this->assertDatabaseHas('blacklisted_ips', ['ip_address' => '127.0.0.1', 'is_active' => true]);
        $this->assertSame(3, SecurityEvent::where('event_type', 'login_failure')->count());
        $this->get('/')->assertForbidden();
    }

    public function test_normal_user_cannot_access_admin_dashboard(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $this->actingAs($user)->get('/admin')->assertForbidden();
        $this->assertDatabaseHas('security_events', ['event_type' => 'unauthorized_admin_access', 'user_id' => $user->id]);
    }

    public function test_relogin_choice_clears_stale_session_and_returns_to_credentials(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)
            ->get(route('relogin'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('success', 'Your previous session expired. Please enter your credentials to sign in again.');

        $this->assertGuest();
    }

    public function test_session_expired_page_offers_relogin_choice(): void
    {
        view()->share('errors', new ViewErrorBag());
        $html = view('errors.419')->render();

        $this->assertStringContainsString('Your session has expired', $html);
        $this->assertStringContainsString('Sign in again', $html);
        $this->assertStringContainsString(route('relogin'), $html);
    }
}
