<?php

namespace App\Services;

use App\Models\AccessRecoveryRequest;
use App\Models\AdminAlert;
use App\Models\BlacklistedIp;
use App\Models\Order;
use App\Models\RequestLog;
use App\Models\SecurityBlock;
use App\Models\SecurityChallenge;
use App\Models\SecurityEvent;
use App\Models\SecuritySetting;
use App\Models\ThreatAssessment;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AdminDashboardSnapshot
{
    public function build(string $range): array
    {
        $now = now();
        $start = match ($range) {
            'today' => $now->copy()->startOfDay(),
            '7d' => $now->copy()->subDays(6)->startOfDay(),
            default => $now->copy()->subHours(23)->startOfHour(),
        };
        $offsetDays = $range === '7d' ? 7 : 1;
        $previousStart = $start->copy()->subDays($offsetDays);
        $previousEnd = $now->copy()->subDays($offsetDays);
        $highRiskScore = SecuritySetting::number('risk_challenge_threshold', 6);
        $deviceBlocks = SecurityBlock::effective()->count();
        $ipBlocks = BlacklistedIp::effective()->count();

        $windowCount = fn (string $event, $from, $to): int => SecurityEvent::query()
            ->where('event_type', $event)->whereBetween('created_at', [$from, $to])->count();
        $assessmentCount = fn ($from, $to): int => ThreatAssessment::query()
            ->where('score', '>=', $highRiskScore)->whereBetween('created_at', [$from, $to])->count();
        $failed = $windowCount('login_failure', $start, $now);
        $rateLimited = $windowCount('rate_limit_trigger', $start, $now);
        $highRisk = $assessmentCount($start, $now);

        $events = SecurityEvent::query()->whereBetween('created_at', [$start, $now])
            ->latest()->limit(20)->get()->map(function (SecurityEvent $event): array {
                $subjectId = data_get($event->metadata, 'security_block_id');
                $ipId = data_get($event->metadata, 'blacklisted_ip_id');
                return [
                    'id' => $event->id,
                    'time' => $event->created_at->format('d M, H:i'),
                    'ip' => $event->ip_address ?? 'Unknown IP',
                    'device_id' => $event->security_device_id,
                    'rule' => str_replace('_', ' ', data_get($event->metadata, 'rule_code') ?? $event->event_type),
                    'severity' => $event->severity ?? 'low',
                    'block_url' => $subjectId ? route('admin.blocks.show', $subjectId)
                        : ($ipId ? route('admin.blacklist.show', $ipId) : null),
                ];
            })->values();

        $alerts = AdminAlert::query()->actionable()->with('blacklistedIp', 'securityBlock')
            ->latest()->limit(3)->get()->map(function (AdminAlert $alert): array {
                return [
                    'label' => $alert->failed_attempts.' failed login attempt(s)',
                    'detail' => ($alert->securityBlock ? 'Device #'.$alert->securityBlock->security_device_id
                        : ($alert->blacklistedIp?->ip_address ?? 'Unknown source')),
                    'url' => $alert->securityBlock ? route('admin.blocks.show', $alert->securityBlock)
                        : ($alert->blacklistedIp ? route('admin.blacklist.show', $alert->blacklistedIp)
                            : route('admin.alerts.index')),
                ];
            })->values();
        $unreviewedAlerts = AdminAlert::query()->unreviewed()->count();
        $unreviewedRecovery = AccessRecoveryRequest::query()->unreviewed()->count();

        return [
            'range' => $range,
            'updated_at' => $now->toIso8601String(),
            'kpis' => [
                'active_blocks' => ['value' => $deviceBlocks + $ipBlocks, 'previous' => null,
                    'breakdown' => ['device_account' => $deviceBlocks, 'ip' => $ipBlocks]],
                'failed_logins' => ['value' => $failed,
                    'previous' => $windowCount('login_failure', $previousStart, $previousEnd)],
                'rate_limits' => ['value' => $rateLimited,
                    'previous' => $windowCount('rate_limit_trigger', $previousStart, $previousEnd)],
                'high_risk' => ['value' => $highRisk, 'previous' => $assessmentCount($previousStart, $previousEnd)],
            ],
            'chart' => $this->chart($start, $now, $range),
            'event_mix' => SecurityEvent::query()->whereBetween('created_at', [$start, $now])
                ->selectRaw('severity, COUNT(*) AS total')->groupBy('severity')
                ->pluck('total', 'severity')->map(fn ($count) => (int) $count)->all(),
            'recent_events' => $events,
            'attention' => [
                'count' => $unreviewedAlerts + $unreviewedRecovery,
                'device_account_blocks' => $deviceBlocks,
                'ip_blocks' => $ipBlocks,
                'recovery_requests' => $unreviewedRecovery,
                'alerts' => $alerts,
            ],
            'more_metrics' => [
                'Transaction rollbacks' => Order::query()->where('status', 'rolled_back')->count(),
                'Completed challenges' => SecurityChallenge::query()->whereNotNull('completed_at')->count(),
                'Requests in last hour' => RequestLog::query()->where('created_at', '>=', $now->copy()->subHour())->count(),
                'Valid e-tickets' => Ticket::query()->where('status', 'valid')->count(),
                'Registered users' => User::query()->where('role', 'user')->count(),
            ],
            'suspicious_today' => SecurityEvent::query()->whereIn('severity', ['high', 'critical'])
                ->whereDate('created_at', $now->toDateString())->count(),
        ];
    }

    private function chart($start, $now, string $range): array
    {
        $daily = $range === '7d';
        $driver = DB::connection()->getDriverName();
        $bucketSql = $daily ? 'DATE(created_at)' : ($driver === 'sqlite'
            ? "strftime('%Y-%m-%d %H:00:00', created_at)"
            : "DATE_FORMAT(created_at, '%Y-%m-%d %H:00:00')");
        $counts = SecurityEvent::query()->whereBetween('created_at', [$start, $now])
            ->selectRaw($bucketSql.' AS bucket, COUNT(*) AS total')
            ->groupBy('bucket')->pluck('total', 'bucket');
        $cursor = $daily ? $start->copy()->startOfDay() : $start->copy()->startOfHour();
        $points = [];
        while ($cursor <= $now && count($points) < 25) {
            $key = $cursor->format($daily ? 'Y-m-d' : 'Y-m-d H:00:00');
            $points[] = ['label' => $cursor->format($daily ? 'd M' : 'H:i'),
                'count' => (int) ($counts[$key] ?? 0)];
            $daily ? $cursor->addDay() : $cursor->addHour();
        }
        return $points;
    }
}
