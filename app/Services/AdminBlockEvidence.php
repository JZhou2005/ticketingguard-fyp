<?php

namespace App\Services;

use App\Models\RequestLog;
use App\Models\SecurityDevice;
use App\Models\SecurityEvent;
use App\Models\SecurityBlock;
use App\Models\User;

class AdminBlockEvidence
{
    public function forIp(string $ip): array
    {
        $since = now()->subDay();
        $requests = RequestLog::query()->where('ip_address', $ip)
            ->where('created_at', '>=', $since)->latest()->limit(5000)->get();
        $events = SecurityEvent::query()->where('ip_address', $ip)
            ->where('created_at', '>=', $since)->latest()->limit(5000)->get();
        $failures = $events->whereIn('event_type', ['login_failure', 'rate_limit_trigger']);
        $deviceIds = $requests->pluck('security_device_id')
            ->merge($events->pluck('security_device_id'))->filter()->unique()->values();
        $deviceBlocks = SecurityBlock::query()->effective()->whereIn('security_device_id', $deviceIds)
            ->get()->keyBy('security_device_id');
        $devices = SecurityDevice::query()->whereIn('id', $deviceIds)->get()
            ->map(function (SecurityDevice $device) use ($requests, $failures, $events, $deviceBlocks): array {
                return [
                    'model' => $device,
                    'block' => $deviceBlocks->get($device->id),
                    'requests' => $requests->where('security_device_id', $device->id)->count(),
                    'failures' => $failures->where('security_device_id', $device->id)->count(),
                    'successful_logins' => $events->where('security_device_id', $device->id)
                        ->where('event_type', 'login_success')->count(),
                ];
            })->sortByDesc('failures')->values();
        $userIds = $requests->pluck('user_id')->merge($events->pluck('user_id'))
            ->filter()->unique()->values();
        $accounts = User::query()->whereIn('id', $userIds)->get()->map(function (User $user) use ($events): array {
            return [
                'model' => $user,
                'successful_logins' => $events->where('user_id', $user->id)
                    ->where('event_type', 'login_success')->count(),
                'failures' => $events->where('user_id', $user->id)
                    ->where('event_type', 'login_failure')->count(),
            ];
        });
        $attemptedEmails = $events->where('event_type', 'login_failure')
            ->pluck('metadata')->map(fn ($metadata) => $metadata['email'] ?? null)
            ->filter()->countBy()->sortDesc()->take(10);

        $timeline = collect(range(11, 0))->map(function (int $hoursAgo) use ($requests): array {
            $start = now()->startOfHour()->subHours($hoursAgo);
            return [
                'label' => $start->format('H:i'),
                'count' => $requests->filter(fn ($log) => $log->created_at->gte($start)
                    && $log->created_at->lt($start->copy()->addHour()))->count(),
            ];
        });
        $maxBucket = max(1, (int) $timeline->max('count'));
        $timeline = $timeline->map(fn (array $bucket) => $bucket + [
            'height' => max(3, (int) round($bucket['count'] / $maxBucket * 100)),
        ]);

        $totalFailures = $failures->count();
        $topFailures = $devices->max('failures') ?? 0;
        $share = $totalFailures ? (int) round($topFailures / $totalFailures * 100) : 0;
        $newDeviceCount = $devices->filter(fn (array $row) => $row['model']->first_seen_at->gte(now()->subMinutes(10)))->count();
        $successfulAccounts = $accounts->filter(fn (array $row) => $row['successful_logins'] > 0)->count();
        $hint = match (true) {
            $devices->count() >= 4 && $share >= 80 && $successfulAccounts >= 2 => 'Likely shared network',
            $newDeviceCount >= 5 && $totalFailures >= 10 => 'Likely attack',
            $devices->count() <= 2 && $totalFailures >= 5 && $successfulAccounts === 0 => 'Likely attack',
            default => 'Needs review',
        };

        return compact('devices', 'accounts', 'attemptedEmails', 'timeline', 'totalFailures', 'share', 'newDeviceCount', 'hint') + [
            'requestCount' => $requests->count(),
            'sampleLimit' => 5000,
        ];
    }
}
