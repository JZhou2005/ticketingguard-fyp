<?php

namespace App\Http\Controllers;

use App\Models\SecurityChallenge;
use App\Services\AuditLogger;
use App\Services\SecurityChallengeManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SecurityChallengeController extends Controller
{
    public function __construct(private readonly SecurityChallengeManager $manager) {}

    public function show(Request $request, SecurityChallenge $challenge): View|RedirectResponse
    {
        abort_unless($this->manager->belongsToRequest($challenge, $request), 403);
        if ($challenge->expires_at->isPast()) {
            return redirect()->route('cart.index')->withErrors([
                'challenge' => 'That verification challenge expired. Start checkout again to receive a fresh one.',
            ]);
        }
        if ($challenge->completed_at) {
            return redirect()->route('cart.index')->with('success', 'Verification was already completed. Continue checkout from your cart.');
        }

        return view('security.challenge', [
            'challenge' => $challenge,
            'nonce' => $request->session()->get("security_challenge_nonces.{$challenge->id}"),
        ]);
    }

    public function verify(Request $request, SecurityChallenge $challenge): JsonResponse
    {
        abort_unless($this->manager->belongsToRequest($challenge, $request), 403);
        abort_if($challenge->expires_at->isPast() || $challenge->completed_at, 410, 'This challenge is no longer active.');

        $validated = $request->validate([
            'nonce' => ['required', 'string', 'max:100'],
            'duration_ms' => ['required', 'integer', 'min:100', 'max:60000'],
            'points' => ['required', 'array', 'min:4', 'max:80'],
            'points.*.x' => ['required', 'numeric', 'between:0,640'],
            'points.*.y' => ['required', 'numeric', 'between:0,360'],
            'points.*.t' => ['required', 'numeric', 'min:0'],
        ]);

        $challenge->increment('attempts');
        $challenge->refresh();

        if ($challenge->attempts > 3) {
            $challenge->update(['expires_at' => now()]);
            $request->session()->forget("security_challenge_nonces.{$challenge->id}");
            AuditLogger::record('challenge_attempt_limit', 'high', 'The security challenge attempt limit was reached.', ['challenge_id' => $challenge->id], $request);
            return response()->json(['message' => 'Too many failed attempts. Please request a new challenge.'], 429);
        }

        $storedNonce = $request->session()->get("security_challenge_nonces.{$challenge->id}");
        if (! $storedNonce || ! hash_equals($challenge->nonce_hash, hash('sha256', $validated['nonce'])) || ! hash_equals($storedNonce, $validated['nonce'])) {
            AuditLogger::record('challenge_nonce_failure', 'high', 'A challenge was submitted with an invalid server nonce.', ['challenge_id' => $challenge->id], $request);
            return response()->json(['message' => 'The challenge proof is invalid.'], 422);
        }

        $points = $validated['points'];
        $last = end($points);
        $distance = hypot((float) $last['x'] - $challenge->target_x, (float) $last['y'] - $challenge->target_y);
        $jitter = $this->totalJitter($points);
        $duration = (int) $validated['duration_ms'];

        $passed = $duration >= 250 && $duration <= 30000 && $distance <= 72 && $jitter >= 0.015;
        $challenge->update(['telemetry' => [
            'duration_ms' => $duration,
            'points_count' => count($points),
            'total_jitter' => round($jitter, 5),
            'final_distance' => round($distance, 2),
        ]]);

        if (! $passed) {
            AuditLogger::record('challenge_failure', 'medium', 'The user did not satisfy the server-bound movement challenge.', [
                'challenge_id' => $challenge->id,
                'duration_ms' => $duration,
                'points_count' => count($points),
                'final_distance' => round($distance, 2),
            ], $request);
            return response()->json(['message' => 'Verification was not completed. Drag the pass into the scanner with a natural movement.'], 422);
        }

        $completedAt = now();
        $challenge->update([
            'completed_at' => $completedAt,
            'expires_at' => $completedAt->copy()->addMinutes(10),
        ]);
        $request->session()->put('security_challenge_passed_id', $challenge->id);
        $request->session()->put('security_challenge_passed_at', now());
        AuditLogger::record('challenge_completed', 'low', 'A server-bound checkout challenge was completed.', ['challenge_id' => $challenge->id], $request);

        return response()->json([
            'message' => 'Verification completed. Your protected purchase is now being finalized.',
            'checkout' => route('checkout.process'),
        ]);
    }

    private function totalJitter(array $points): float
    {
        $total = 0.0;
        for ($i = 2; $i < count($points); $i++) {
            $first = atan2($points[$i - 1]['y'] - $points[$i - 2]['y'], $points[$i - 1]['x'] - $points[$i - 2]['x']);
            $second = atan2($points[$i]['y'] - $points[$i - 1]['y'], $points[$i]['x'] - $points[$i - 1]['x']);
            $total += abs($second - $first);
        }

        return $total;
    }
}
