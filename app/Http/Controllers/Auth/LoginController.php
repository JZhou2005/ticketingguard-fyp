<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\BlacklistedIp;
use App\Models\SecurityEvent;
use App\Models\SecuritySetting;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View { return view('auth.login'); }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);

        if (Auth::attempt([...$credentials, 'is_active' => true])) {
            $request->session()->regenerate();
            AuditLogger::record('login_success', 'low', 'User authenticated successfully.', [], $request);
            return redirect()->intended(Auth::user()->isAdmin() ? route('admin.dashboard') : route('items.index'));
        }

        AuditLogger::record('login_failure', 'medium', 'Login failed because the supplied credentials were invalid.', [
            'email' => $credentials['email'],
        ], $request);
        $this->blacklistAfterRepeatedFailures($request);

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

    private function blacklistAfterRepeatedFailures(Request $request): void
    {
        $window = SecuritySetting::number('login_window_minutes', 5);
        $limit = SecuritySetting::number('failed_login_limit', 5);
        $failures = SecurityEvent::query()
            ->where('ip_address', $request->ip())
            ->where('event_type', 'login_failure')
            ->where('created_at', '>=', now()->subMinutes($window))
            ->count();

        if ($failures < $limit) return;

        $duration = SecuritySetting::number('blacklist_duration_minutes', 60);
        BlacklistedIp::updateOrCreate(['ip_address' => $request->ip()], [
            'reason' => "Automatically blocked after {$failures} failed login attempts.",
            'risk_level' => 'high',
            'starts_at' => now(),
            'ends_at' => now()->addMinutes($duration),
            'is_active' => true,
            'created_by' => null,
        ]);
        AuditLogger::record('blacklist_added', 'high', 'IP address dynamically blacklisted after repeated login failures.', [
            'failed_attempts' => $failures,
            'duration_minutes' => $duration,
        ], $request);
    }
}
