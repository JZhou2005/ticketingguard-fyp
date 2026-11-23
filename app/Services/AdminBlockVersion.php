<?php

namespace App\Services;

use App\Models\BlacklistedIp;
use App\Models\SecurityBlock;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

class AdminBlockVersion
{
    public static function of(BlacklistedIp|SecurityBlock $block): string
    {
        $fields = $block instanceof BlacklistedIp
            ? [$block->id, $block->updated_at, $block->is_active, $block->ends_at, $block->reason]
            : [$block->id, $block->updated_at, $block->released_at, $block->blocked_until, $block->admin_note];

        return hash('sha256', implode('|', array_map(fn ($value) => (string) $value, $fields)));
    }

    public static function requireFresh(Request $request, BlacklistedIp|SecurityBlock $block): void
    {
        if (! $request->expectsJson()) {
            return;
        }

        $current = $block->fresh();
        $active = $current instanceof BlacklistedIp
            ? $current->is_active && (! $current->ends_at || $current->ends_at->isFuture())
            : ! $current->released_at && $current->blocked_until->isFuture();
        if (! $active || ! hash_equals(self::of($current), (string) $request->input('_version', ''))) {
            throw new HttpResponseException(response()->json([
                'ok' => false,
                'message' => 'This block changed after you opened it. Refresh the page before deciding again.',
            ], 409));
        }
    }
}
