<?php

namespace Tests\Feature;

use App\Models\CartItem;
use App\Models\CheckoutHold;
use App\Models\Item;
use App\Models\SecurityChallenge;
use App\Models\Ticket;
use App\Models\User;
use App\Services\CheckoutHoldService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PendingCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_unfinished_challenge_holds_then_releases_stock_at_expiry(): void
    {
        [$user, $item] = $this->cart();
        $this->actingAs($user)->post('/checkout', ['demo_challenge' => '1']);

        $hold = CheckoutHold::firstOrFail();
        $this->assertSame('pending', $hold->status);
        $this->assertSame(1, $item->fresh()->stock);
        $this->get(route('pending.index'))->assertOk()->assertSee('Pending verification');

        $this->travel(11)->minutes();
        $this->get(route('pending.index'))->assertOk()->assertSee('No pending allocations');
        $this->assertSame('expired', $hold->fresh()->status);
        $this->assertSame(2, $item->fresh()->stock);
        $this->assertSame(0, Ticket::count());
        $this->postJson(route('security.challenge.verify', $hold->challenge), [])->assertStatus(410);
    }

    public function test_pending_allocation_can_be_released_manually_only_by_its_owner(): void
    {
        [$user, $item] = $this->cart();
        $this->actingAs($user)->post('/checkout', ['demo_challenge' => '1']);
        $hold = CheckoutHold::firstOrFail();

        $other = User::factory()->create();
        $this->actingAs($other)->delete(route('pending.cancel', $hold))->assertForbidden();
        $this->actingAs($user)->delete(route('pending.cancel', $hold))->assertRedirect(route('pending.index'));
        $this->assertSame(2, $item->fresh()->stock);
        $this->assertSame('expired', $hold->fresh()->status);
        app(CheckoutHoldService::class)->release($hold->id);
        $this->assertSame(2, $item->fresh()->stock);
    }

    public function test_thirty_second_challenge_can_be_retried_without_resetting_ten_minute_hold(): void
    {
        [$user, $item] = $this->cart();
        $this->actingAs($user)->post('/checkout', ['demo_challenge' => '1']);
        $hold = CheckoutHold::firstOrFail();
        $firstChallenge = $hold->challenge;
        $holdDeadline = $hold->expires_at->toDateTimeString();

        $this->travel(31)->seconds();
        $this->get(route('security.challenge.show', $firstChallenge))
            ->assertRedirect(route('pending.index'));
        $this->assertSame('pending', $hold->fresh()->status);
        $this->assertSame(1, $item->fresh()->stock);

        $this->post(route('pending.retry', $hold))->assertRedirect();
        $hold->refresh();
        $this->assertNotSame($firstChallenge->id, $hold->challenge_id);
        $this->assertSame($holdDeadline, $hold->expires_at->toDateTimeString());
        $this->assertSame(1, $item->fresh()->stock);
        $this->get(route('security.challenge.show', $hold->challenge))
            ->assertOk()->assertSee('Verification attempt')->assertSee('Ticket hold');
    }

    public function test_retry_after_ten_minute_hold_expiry_returns_to_saved_cart(): void
    {
        [$user, $item] = $this->cart();
        $this->actingAs($user)->post('/checkout', ['demo_challenge' => '1']);
        $hold = CheckoutHold::firstOrFail();

        $this->travel(11)->minutes();

        $this->actingAs($user)->post(route('pending.retry', $hold))
            ->assertRedirect(route('cart.index'))
            ->assertSessionHasErrors('checkout');

        $this->assertDatabaseHas('cart_items', [
            'user_id' => $user->id,
            'item_id' => $item->id,
            'quantity' => 1,
        ]);
        $this->assertSame('expired', $hold->fresh()->status);
        $this->travelBack();
    }

    public function test_completed_verification_consumes_hold_without_double_decrement(): void
    {
        [$user, $item] = $this->cart();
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
        ])->assertOk();
        $this->post('/checkout')->assertRedirect();
        $this->assertSame(1, $item->fresh()->stock);
        $this->assertSame('completed', CheckoutHold::firstOrFail()->status);
        $this->assertSame(1, Ticket::count());
    }

    private function cart(): array
    {
        $user = User::factory()->create();
        $item = Item::create(['name' => 'Concert Test Ticket', 'price' => 50,
            'stock' => 2, 'is_active' => true]);
        CartItem::create(['user_id' => $user->id, 'item_id' => $item->id, 'quantity' => 1]);
        return [$user, $item];
    }
}
