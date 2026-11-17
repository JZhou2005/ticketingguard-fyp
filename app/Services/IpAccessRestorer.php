<?php

namespace App\Services;

use App\Models\AccessRecoveryRequest;
use App\Models\AdminAlert;
use App\Models\BlacklistedIp;
use App\Models\RequestLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IpAccessRestorer
{
    public function restore(BlacklistedIp $block, string $actor, ?Request $request = null, ?string $note = null): void
    {
        DB::transaction(function () use ($block, $actor, $request, $note): void {
            $event = AuditLogger::record('blacklist_removed', 'medium', 'A blocked IP address was allowed to try again.', [
                'target_ip' => $block->ip_address,
                'actor' => $actor,
                'admin_note' => $note,
            ], $request);
            $block->update([
                'is_active' => false,
                'ends_at' => now(),
                'login_failure_reset_event_id' => $event->id,
                'login_request_reset_id' => RequestLog::query()->where('ip_address', $block->ip_address)->max('id'),
            ]);
            AdminAlert::query()->where('blacklisted_ip_id', $block->id)
                ->whereNull('resolved_at')->update(['resolved_at' => now()]);
            AccessRecoveryRequest::query()->where('blacklisted_ip_id', $block->id)
                ->whereNull('resolved_at')->update(['reviewed_at' => now(), 'resolved_at' => now()]);
        });
    }
}
