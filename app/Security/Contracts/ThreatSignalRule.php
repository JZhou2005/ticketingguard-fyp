<?php

namespace App\Security\Contracts;

use Illuminate\Http\Request;

interface ThreatSignalRule
{
    /**
     * @return array{name: string, score: int, description: string, evidence: array<string, mixed>}|null
     */
    public function evaluate(Request $request): ?array;
}
