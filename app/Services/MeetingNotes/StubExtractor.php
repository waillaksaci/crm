<?php

namespace App\Services\MeetingNotes;

use App\Models\Deal;
use App\Services\MeetingNotes\Suggestions\BudgetChange;
use App\Services\MeetingNotes\Suggestions\NextStep;
use App\Services\MeetingNotes\Suggestions\StageChange;
use Carbon\Carbon;

class StubExtractor implements MeetingNotesExtractor
{
    public function extract(string $notes, Deal $deal): ExtractionResult
    {
        $stageChanges = [];
        $budgetChanges = [];
        $nextSteps = [];

        // Look for stage change keywords
        if (preg_match('/\b(close|won|deal done|closed|winning)\b/i', $notes, $matches)) {
            $stage = StageChange::tryFrom(
                $deal->stage,
                'won',
                "Detected: \"{$matches[1]}\""
            );
            if ($stage) {
                $stageChanges[] = $stage;
            }
        }

        // Look for budget keywords: "budget: $5000" or "budget $5000"
        if (preg_match('/budget[:\s]+\$?([\d,]+(?:\.\d{2})?)/i', $notes, $matches)) {
            $amount = str_replace(',', '', $matches[1]);
            $budget = BudgetChange::tryFrom(
                $amount,
                "Detected: \"budget {$matches[1]}\""
            );
            if ($budget) {
                $budgetChanges[] = $budget;
            }
        }

        // Always suggest a next step with a due date 7 days out
        $nextStep = NextStep::tryFrom(
            'Follow up on call details',
            Carbon::now()->addDays(7)->format('Y-m-d H:i:s'),
            'Standard follow-up recommendation'
        );
        if ($nextStep) {
            $nextSteps[] = $nextStep;
        }

        return new ExtractionResult(
            stageChanges: $stageChanges,
            budgetChanges: $budgetChanges,
            nextSteps: $nextSteps,
        );
    }
}
