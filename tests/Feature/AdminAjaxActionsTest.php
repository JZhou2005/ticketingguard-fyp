<?php

namespace Tests\Feature;

use App\Models\SecurityBlock;
use App\Models\SecuritySetting;
use App\Models\TicketCategory;
use App\Models\Event;
use App\Models\Venue;
use App\Models\User;
use App\Services\AdminBlockVersion;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAjaxActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_ajax_block_action_requires_a_note_and_rejects_a_stale_version(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'user']);
        $block = SecurityBlock::create([
            'scope' => 'account', 'user_id' => $customer->id, 'rule_code' => 'manual',
            'reason' => 'Test', 'starts_at' => now(), 'blocked_until' => now()->addHour(),
        ]);
        $url = route('admin.blocks.destroy', $block);

        $this->actingAs($admin)->deleteJson($url, ['note' => 'short'])
            ->assertUnprocessable()->assertJsonPath('ok', false);
        $this->assertNull($block->fresh()->released_at);

        $this->deleteJson($url, ['note' => 'Reviewed and approved', '_version' => 'stale'])
            ->assertStatus(409)->assertJsonPath('ok', false);
        $this->assertNull($block->fresh()->released_at);

        $version = AdminBlockVersion::of($block);
        Carbon::setTestNow(now()->addHours(2));
        try {
            $this->deleteJson($url, ['note' => 'Reviewed and approved', '_version' => $version])
                ->assertStatus(409)->assertJsonPath('ok', false);
        } finally {
            Carbon::setTestNow();
        }

        $this->deleteJson($url, [
            'note' => 'Reviewed and approved', '_version' => AdminBlockVersion::of($block),
        ])->assertOk()->assertJsonPath('ok', true)->assertJsonPath('data.state', 'released');
        $this->assertNotNull($block->fresh()->released_at);
        $this->assertDatabaseHas('security_events', ['event_type' => 'security_block_removed']);
    }

    public function test_threshold_and_ticket_limit_json_updates_keep_validation_and_audit(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $setting = SecuritySetting::create([
            'key' => 'failed_login_limit', 'label' => 'Failed login limit', 'value' => 5,
            'unit' => 'attempts', 'is_editable' => true,
        ]);
        $venue = Venue::create(['name' => 'Demo Venue', 'location' => 'Kuala Lumpur']);
        $event = Event::create([
            'venue_id' => $venue->id, 'title' => 'Demo Event',
            'starts_at' => now()->addWeek(), 'status' => 'on_sale',
        ]);
        $category = TicketCategory::create([
            'event_id' => $event->id, 'name' => 'VIP', 'purchase_limit' => 8,
        ]);

        $this->actingAs($admin)->putJson(route('admin.settings.update'), [
            'settings' => [$setting->id => 6],
        ])->assertOk()->assertJsonPath('ok', true)
            ->assertJsonPath('data.changed.failed_login_limit.to', 6);
        $this->assertSame(6, $setting->fresh()->value);
        $this->assertDatabaseHas('security_events', ['event_type' => 'security_settings_updated']);

        $this->putJson(route('admin.ticket-limits.update', $category), ['purchase_limit' => 21])
            ->assertUnprocessable()->assertJsonPath('ok', false);
        $this->assertSame(8, $category->fresh()->purchase_limit);
        $this->putJson(route('admin.ticket-limits.update', $category), ['purchase_limit' => 7])
            ->assertOk()->assertJsonPath('data.purchase_limit', 7);
        $this->assertSame(7, $category->fresh()->purchase_limit);
        $this->assertDatabaseHas('security_events', ['event_type' => 'ticket_limit_updated']);
    }
}
