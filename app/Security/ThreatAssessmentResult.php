<?php

namespace App\Security;

final readonly class ThreatAssessmentResult
{
    /**
     * @param array<int, array{name: string, score: int, description: string, evidence: array<string, mixed>}> $signals
     */
    public function __construct(
        public int $score,
        public string $riskLevel,
        public string $recommendedAction,
        public array $signals,
    ) {}
}
