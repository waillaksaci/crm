<?php

namespace App\Services\MeetingNotes;

use App\Enums\ActivityType;
use App\Enums\DealStage;
use App\Models\Deal;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ApplyMeetingNotes
{
    /**
     * Write the suggestions the user accepted, and log the notes they came
     * from. The only write path in the meeting-notes feature.
     *
     * @param  array<string, mixed>  $data  validated request data
     */
    public function apply(Deal $deal, array $data, User $user): ApplyOutcome
    {
        return DB::transaction(function () use ($deal, $data, $user) {
            // Re-read under a lock. The staleness check below has to compare
            // against the row as it is now, not as the request remembered it,
            // and the won/lost freeze has to be judged on the same reading.
            $deal = Deal::query()->lockForUpdate()->findOrFail($deal->id);

            $applied = [];
            $skipped = [];

            // Logged on every apply, accepted suggestions or not: the notes are
            // the record of the call, and the evidence for anything changed
            // below. A meeting is what they are.
            $this->logActivity($deal, $user, ActivityType::Meeting, $data['notes']);

            $stageRows = $this->accepted($data['stage_changes'] ?? []);

            if (count($stageRows) > 1) {
                $skipped[] = __('Only one stage change can be applied, so the extra ones were ignored.');
            }

            if ($stageRows !== []) {
                // update() does not carry the won/lost freeze — changeStage
                // does — so a closed deal is refused here even though the
                // request itself was authorized.
                Gate::forUser($user)->authorize('changeStage', $deal);

                $target = DealStage::from($stageRows[0]['to']);

                if (! $this->matchesSeen($deal, $data)) {
                    $skipped[] = __('The stage change was skipped because the deal has moved since you reviewed it.');
                } elseif ($target === $deal->stage) {
                    $skipped[] = __('The stage change was skipped because the deal is already in that stage.');
                } else {
                    $deal->stage = $target;
                    $applied[] = 'stage';
                }
            }

            $budgetRows = $this->accepted($data['budget_changes'] ?? []);

            if (count($budgetRows) > 1) {
                $skipped[] = __('Only one value change can be applied, so the extra ones were ignored.');
            }

            if ($budgetRows !== []) {
                $deal->value = (float) $budgetRows[0]['amount'];
                $applied[] = 'value';
            }

            // One save, so the observer makes a single pass and stamps the
            // lifecycle columns once.
            if ($deal->isDirty()) {
                $deal->save();
            }

            foreach ($this->accepted($data['next_steps'] ?? []) as $row) {
                $this->logActivity($deal, $user, ActivityType::Note, $row['body'], $row['due_at'] ?? null);

                $applied[] = 'next step';
            }

            return new ApplyOutcome($applied, $skipped);
        });
    }

    /**
     * user_id and the subject are not mass-assignable on Activity, so both are
     * set through their relations.
     */
    protected function logActivity(Deal $deal, User $user, ActivityType $type, string $body, ?string $dueAt = null): void
    {
        $activity = $deal->activities()->make([
            'type' => $type,
            'body' => $body,
            'due_at' => $dueAt,
        ]);

        $activity->user()->associate($user);
        $activity->save();
    }

    /**
     * The rows the user ticked. An unchecked box sends no accepted key at all,
     * so absence is the signal rather than a falsy value.
     *
     * @param  array<int, mixed>  $rows
     * @return array<int, array<string, mixed>>
     */
    protected function accepted(array $rows): array
    {
        return array_values(array_filter(
            $rows,
            fn ($row) => is_array($row) && filled($row['accepted'] ?? null),
        ));
    }

    /**
     * Whether the deal still looks the way it did when the suggestions were
     * made. A null stage_changed_at is a legitimate state — the column is only
     * stamped once the stage moves — so null on both sides is a match, not a
     * mismatch to be treated as tampering.
     *
     * @param  array<string, mixed>  $data
     */
    protected function matchesSeen(Deal $deal, array $data): bool
    {
        if ($deal->stage->value !== $data['seen_stage']) {
            return false;
        }

        $seen = $data['seen_stage_changed_at'] ?? null;
        $current = $deal->stage_changed_at;

        if ($seen === null || $current === null) {
            return $seen === null && $current === null;
        }

        return $current->equalTo(Carbon::parse($seen));
    }
}
