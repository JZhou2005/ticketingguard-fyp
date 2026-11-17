<?php

namespace App\Services;

use App\Models\SecurityChallenge;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SecurityChallengeManager
{
    public function issue(Request $request, ?int $assessmentId = null, string $purpose = 'checkout'): SecurityChallenge
    {
        $sessionHash = $this->bindingHash($request);
        abort_unless($sessionHash && $request->user(), 403);

        $existing = SecurityChallenge::query()
            ->where('user_id', $request->user()->id)
            ->where('session_hash', $sessionHash)
            ->where('purpose', $purpose)
            ->whereNull('completed_at')
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->latest()
            ->first();

        if ($existing) {
            return $existing;
        }

        $nonce = Str::random(48);
        $challenge = SecurityChallenge::create([
            'user_id' => $request->user()->id,
            'threat_assessment_id' => $assessmentId,
            'session_hash' => $sessionHash,
            'ip_address' => ClientAddress::ip($request),
            'purpose' => $purpose,
            'challenge_type' => 'drag_target',
            'target_x' => random_int(390, 550),
            'target_y' => random_int(100, 260),
            'nonce_hash' => hash('sha256', $nonce),
            'expires_at' => now()->addSeconds(30),
        ]);

        $request->session()->put("security_challenge_nonces.{$challenge->id}", $nonce);
        $request->session()->put('active_security_challenge_id', $challenge->id);
        $request->session()->put('security_challenge_required', true);

        return $challenge;
    }

    public function belongsToRequest(SecurityChallenge $challenge, Request $request): bool
    {
        return $request->user()
            && $challenge->user_id === $request->user()->id
            && hash_equals($challenge->session_hash, $this->bindingHash($request))
            && hash_equals($challenge->ip_address, ClientAddress::ip($request));
    }

    public function validCompletedChallenge(Request $request): ?SecurityChallenge
    {
        $id = $request->session()->get('security_challenge_passed_id');
        if (! $id) {
            return null;
        }

        $challenge = SecurityChallenge::find($id);
        if (! $challenge || ! $this->belongsToRequest($challenge, $request)) {
            return null;
        }

        if (! $challenge->completed_at || $challenge->consumed_at) {
            return null;
        }

        // A completed proof receives its own short checkout window. This avoids
        // treating the proof as expired between verification and order creation.
        if ($challenge->completed_at->copy()->addMinutes(10)->isPast()) {
            return null;
        }

        return $challenge;
    }

    public function consume(SecurityChallenge $challenge, Request $request): void
    {
        $challenge->update(['consumed_at' => now()]);
        $request->session()->forget([
            'security_challenge',
            'security_challenge_passed_id',
            'security_challenge_passed_at',
            'active_security_challenge_id',
            'security_challenge_required',
            "security_challenge_nonces.{$challenge->id}",
        ]);
    }

    private function bindingHash(Request $request): string
    {
        $token = $request->session()->get('security_binding_token');
        if (! is_string($token) || strlen($token) < 32) {
            $token = Str::random(64);
            $request->session()->put('security_binding_token', $token);
        }

        return hash_hmac('sha256', $token, (string) config('app.key'));
    }
}
