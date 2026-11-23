<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Admin\Concerns\RespondsToAdminRequests;
use App\Models\SecuritySetting;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SecuritySettingController extends Controller
{
    use RespondsToAdminRequests;

    public function index(): View
    {
        $settings = SecuritySetting::orderBy('id')->get();
        $groups = [
            [
                'id' => 'login',
                'title' => 'Account & login protection',
                'description' => 'Control failed sign-ins and the period used to count them.',
                'keys' => ['failed_login_limit', 'login_attempt_limit', 'login_window_minutes'],
            ],
            [
                'id' => 'traffic',
                'title' => 'Request traffic & blocking',
                'description' => 'Set per-device/account request caps. IP blocks are a last escalation after several identities misbehave.',
                'keys' => ['general_request_limit', 'checkout_request_limit', 'blacklist_after_rate_limits'],
            ],
            [
                'id' => 'risk',
                'title' => 'Adaptive risk decisions',
                'description' => 'Decide when suspicious behaviour is monitored, challenged or blocked.',
                'keys' => ['risk_monitor_threshold', 'risk_throttle_threshold', 'risk_challenge_threshold', 'risk_block_threshold'],
            ],
        ];

        // Retain the legacy duration row for old deployments, but do not show a
        // control that no longer changes the identity-aware block durations.
        $knownKeys = collect($groups)->flatMap(fn (array $group) => $group['keys'])
            ->push('blacklist_duration_minutes');
        $otherKeys = $settings->pluck('key')->diff($knownKeys)->values()->all();
        if ($otherKeys !== []) {
            $groups[] = [
                'id' => 'other',
                'title' => 'Other controls',
                'description' => 'Additional security settings configured for this installation.',
                'keys' => $otherKeys,
            ];
        }

        $groupedSettings = collect($groups)->map(function (array $group) use ($settings): array {
            $group['settings'] = $settings->whereIn('key', $group['keys'])->values();
            return $group;
        });

        return view('admin.settings', compact('groupedSettings'));
    }

    public function update(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'settings' => ['required', 'array'],
            'settings.*' => ['required', 'integer', 'min:1', 'max:10000'],
        ]);
        $changed = [];
        foreach ($validated['settings'] as $id => $value) {
            $setting = SecuritySetting::query()->where('is_editable', true)->findOrFail($id);
            $changed[$setting->key] = ['from' => $setting->value, 'to' => $value];
            $setting->update(['value' => $value]);
        }
        AuditLogger::record('security_settings_updated', 'medium', 'Administrator updated security threshold values.', $changed, $request);
        return $this->adminSaved($request, 'Security thresholds updated.', ['changed' => $changed]);
    }
}
