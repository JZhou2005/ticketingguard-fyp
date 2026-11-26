<?php

namespace App\Http\Controllers;

use App\Models\CheckoutHold;
use App\Services\CheckoutHoldService;
use App\Services\SecurityChallengeManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PendingCheckoutController extends Controller
{
    public function __construct(private readonly CheckoutHoldService $holds, private readonly SecurityChallengeManager $challenges) {}

    public function index(Request $request): View
    {
        $this->holds->releaseExpired();
        return view('checkout.pending', [
            'holds' => CheckoutHold::query()->where('user_id', $request->user()->id)
                ->where('status', 'pending')->where('expires_at', '>', now())
                ->with('challenge')->latest()->get(),
        ]);
    }

    public function cancel(Request $request, CheckoutHold $hold): RedirectResponse
    {
        abort_unless($hold->user_id === $request->user()->id, 403);
        $this->holds->release($hold->id);
        $request->session()->forget(['security_challenge', 'security_challenge_required',
            'active_security_challenge_id', 'security_challenge_passed_id', 'pending_payment_method']);
        return redirect()->route('pending.index')->with('success', 'Pending allocation removed and its tickets released.');
    }

    public function retry(Request $request, CheckoutHold $hold): RedirectResponse
    {
        abort_unless($hold->user_id === $request->user()->id, 403);
        $this->holds->releaseExpired();
        $hold->refresh();
        if ($hold->status !== 'pending' || $hold->expires_at->isPast()) {
            $request->session()->forget(['security_challenge', 'security_challenge_required',
                'active_security_challenge_id', 'security_challenge_passed_id', 'pending_payment_method']);
            return redirect()->route('cart.index')->withErrors([
                'checkout' => 'Your ten-minute ticket hold expired. Your cart and seat choices were kept; review them and start a new protected checkout.',
            ]);
        }
        abort_unless($this->challenges->belongsToRequest($hold->challenge, $request), 403);
        $challenge = $this->challenges->issue($request);
        $this->holds->reserve($request->user(), $challenge, []);
        return redirect()->route('security.challenge.show', $challenge);
    }

    public function expire(Request $request, CheckoutHold $hold): RedirectResponse
    {
        abort_unless($hold->user_id === $request->user()->id, 403);
        if ($hold->expires_at->isPast()) {
            $this->holds->release($hold->id);
            $request->session()->forget(['security_challenge', 'security_challenge_required',
                'active_security_challenge_id', 'security_challenge_passed_id', 'pending_payment_method']);
            return redirect()->route('cart.index')->with('success', 'Your ticket hold expired and the seats were released. Review your cart to start a new protected checkout.');
        }
        return redirect()->route('pending.index');
    }
}
