<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AdminAlert;
use App\Models\DeviceUserLogin;
use App\Models\SecurityEvent;
use App\Models\SecuritySetting;
use App\Services\AuditLogger;
use App\Services\IdentityBlocks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function __construct(private readonly IdentityBlocks $blocks) {}

    public function create(): View { return view('auth.login'); }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email', 'max:255'], 'password' => ['required', 'string']]);

        if (Auth::attempt([...$credentials, 'is_active' => true])) {
            $request->session()->regenerate();
            if ($deviceId = $this->blocks->deviceId($request)) {
                $link = DeviceUserLogin::firstOrCreate(
                    ['security_device_id' => $deviceId, 'user_id' => Auth::id()],
                    ['first_success_at' => now(), 'last_success_at' => now(), 'trusted_at' => now()],
                );
                if ($link->wasRecentlyCreated === false) {
                    $link->update(['last_success_at' => now()]);
                }
            }
            AuditLogger::record('login_success', 'low', 'User authenticated successfully.', [], $request);
            return redirect()->intended(Auth::user()->isAdmin() ? route('admin.dashboard') : route('items.index'));
        }

        AuditLogger::record('login_failure', 'medium', 'Login failed because the supplied credentials were invalid.', [
            'email' => $credentials['email'],
        ], $request);
        $this->blockAfterRepeatedFailures($request, $credentials['email']);

        return back()->withErrors(['email' => 'The supplied credentials are invalid.'])->onlyInput('email');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $userId = Auth::id();
        AuditLogger::record('logout', 'low', 'User logged out.', [], $request, $userId);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }

    public function relogin(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with(
            'success',
            'Your previous session expired. Please enter your credentials to sign in again.'
        );
    }

    private function blockAfterRepeatedFailures(Request $request, string $attemptedEmail): void
    {
        $deviceId = $this->blocks->deviceId($request);
        if (! $deviceId) {
            return;
        }
        $window = SecuritySetting::number('login_window_minutes', 5);
        $limit = SecuritySetting::number('failed_login_limit', 5);
        $failures = SecurityEvent::query()
            ->where('security_device_id', $deviceId)
            ->where('event_type', 'login_failure')
            ->where('created_at', '>=', now()->subMinutes($window))
            ->when($this->blocks->resetEventId($request), fn ($query, $id) => $query->where('id', '>', $id))
            ->count();

        // A browser that keeps clearing its cookie cannot evade the final IP
        // layer once several fresh identities on that IP misbehave together.
        if ($this->blocks->shouldEscalateIp($request)) {
            $this->blocks->blockIp($request, 'multi_identity_failed_login', 'Repeated failed logins came from several devices on this network.');
        }

        if ($failures < $limit) return;

        $block = $this->blocks->blockDevice(
            $request, 'failed_login', "Automatically blocked this device after {$failures} failed login attempts.",
        );
        if (! AdminAlert::query()->where('security_block_id', $block->id)->exists()) {
            AdminAlert::create([
                'security_block_id' => $block->id,
                'type' => 'failed_login_block',
                'attempted_email' => $attemptedEmail,
                'failed_attempts' => $failures,
            ]);
        }
    }
}
