<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SecuritySetting;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SecuritySettingController extends Controller
{
    public function index(): View
    {
        return view('admin.settings', ['settings' => SecuritySetting::orderBy('id')->get()]);
    }

    public function update(Request $request): RedirectResponse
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
        return back()->with('success', 'Security thresholds updated.');
    }
}
