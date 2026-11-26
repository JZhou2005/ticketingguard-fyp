<?php

namespace Tests\Feature;

use App\Models\CartItem;
use App\Models\Item;
use App\Models\Order;
use App\Models\SecurityChallenge;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CombinedTicketingSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_challenge_is_bound_to_session_and_cannot_be_bypassed_with_client_risk_score(): void
    {
        [$user] = $this->cartWithOneTicket();

        $response = $this->actingAs($user)->post('/checkout', [
            'demo_challenge' => '1',
            'riskScore' => 0,
        ]);

        $challenge = SecurityChallenge::firstOrFail();
        $response->assertRedirect(route('security.challenge.show', $challenge));

        $this->post('/checkout', ['riskScore' => 0])
            ->assertRedirect(route('security.challenge.show', $challenge));

        $this->assertSame(0, Order::count());
        $this->assertTrue(session()->get('security_challenge_required'));
    }

    public function test_completed_challenge_allows_checkout_and_issues_verifiable_ticket(): void
    {
        [$user, $item] = $this->cartWithOneTicket();
        $this->actingAs($user)->post('/checkout', ['demo_challenge' => '1']);
        $challenge = SecurityChallenge::firstOrFail();
        $nonce = session()->get("security_challenge_nonces.{$challenge->id}");

        $this->postJson(route('security.challenge.verify', $challenge), [
            'nonce' => $nonce,
            'duration_ms' => 1100,
            'points' => [
                ['x' => 95, 'y' => 190, 't' => 0],
                ['x' => 155, 'y' => 155, 't' => 220],
                ['x' => 225, 'y' => 215, 't' => 440],
                ['x' => 315, 'y' => 175, 't' => 700],
                ['x' => $challenge->target_x, 'y' => $challenge->target_y, 't' => 1100],
            ],
        ])->assertOk()->assertJsonPath('checkout', route('checkout.process'));

        $this->assertTrue($challenge->fresh()->expires_at->isFuture());

        // The proof must survive the delay between the popup and automatic checkout.
        $this->travel(2)->seconds();
        $checkoutResponse = $this->post('/checkout');

        $ticket = Ticket::firstOrFail();
        $checkoutResponse->assertRedirect(route('checkout.success', $ticket->orderItem->order));
        $this->assertSame(0, $item->fresh()->stock);
        $this->assertNotNull($challenge->fresh()->consumed_at);
        $this->get(route('tickets.verify', [$ticket, $ticket->verification_hash]))
            ->assertOk()
            ->assertSee('Valid e-ticket');
        $this->get(route('tickets.verify', [$ticket, str_repeat('0', 64)]))
            ->assertOk()
            ->assertSee('Ticket not valid');
    }

    public function test_suspicious_browser_telemetry_creates_challenge_without_trusting_a_browser_risk_score(): void
    {
        [$user] = $this->cartWithOneTicket();
        $payload = json_encode([
            'isHeadless' => true,
            'dwellTimeMs' => 300,
            'clickCount' => 0,
            'points' => [
                ['x' => 10, 'y' => 10, 't' => 0],
                ['x' => 20, 'y' => 20, 't' => 50],
            ],
        ]);

        $response = $this->actingAs($user)->post('/checkout', [
            'telemetry_payload' => $payload,
            'riskScore' => 0,
        ]);

        $challenge = SecurityChallenge::firstOrFail();
        $response->assertRedirect(route('security.challenge.show', $challenge));
        $this->assertDatabaseHas('threat_assessments', [
            'user_id' => $user->id,
            'score' => 6,
            'recommended_action' => 'challenge',
        ]);
        $this->assertSame(0, Order::count());
    }

    public function test_challenge_page_exposes_touch_and_keyboard_friendly_controls(): void
    {
        [$user] = $this->cartWithOneTicket();

        $this->actingAs($user)->post('/checkout', ['demo_challenge' => '1']);
        $challenge = SecurityChallenge::firstOrFail();

        $this->get(route('security.challenge.show', $challenge))
            ->assertOk()
            ->assertSee('challenge-accessible-controls', false)
            ->assertSee('Move pass up', false)
            ->assertSee('Verify current pass position', false)
            ->assertSee('challenge-retry-form', false)
            ->assertSee('Retry verification', false)
            ->assertSee('data-challenge-move="up"', false);
    }

    private function cartWithOneTicket(): array
    {
        $user = User::factory()->create();
        $item = Item::create([
            'name' => 'Combined Test Ticket',
            'description' => 'Test ticket',
            'price' => 50,
            'stock' => 1,
            'is_active' => true,
        ]);
        CartItem::create(['user_id' => $user->id, 'item_id' => $item->id, 'quantity' => 1]);

        return [$user, $item];
    }
}
