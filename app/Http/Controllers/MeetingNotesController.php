<?php

namespace App\Http\Controllers;

use App\Http\Requests\ApplyMeetingNotesRequest;
use App\Models\Deal;
use App\Services\MeetingNotes\ApplyMeetingNotes;
use App\Services\MeetingNotes\ExtractionFailed;
use App\Services\MeetingNotes\ExtractionResult;
use App\Services\MeetingNotes\MeetingNotesExtractor;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MeetingNotesController extends Controller
{
    use AuthorizesRequests;

    public function __construct(protected MeetingNotesExtractor $extractor) {}

    /**
     * Turn pasted notes into suggestions and show them for review.
     *
     * Deliberately read-only: nothing here writes to the database. The
     * extractor's output is untrusted, so it only ever reaches a form the
     * user confirms — never the deal itself.
     */
    public function review(Request $request, Deal $deal): View
    {
        $this->authorize('view', $deal);

        $data = $request->validate([
            'notes' => ['required', 'string', 'max:'.config('meeting-notes.max_notes_length')],
        ]);

        // A model that never answered is not a model that found nothing. The
        // notes are handed back either way, so the user can retry or log them
        // as an activity without retyping.
        try {
            $result = $this->extractor->extract($data['notes'], $deal);
            $failed = false;
        } catch (ExtractionFailed) {
            $result = new ExtractionResult;
            $failed = true;
        }

        return view('deals.meeting-notes.review', [
            'deal' => $deal,
            'notes' => $data['notes'],
            'result' => $result,
            'failed' => $failed,
            // Captured as the user saw them, so apply() can tell whether the
            // deal moved on in another tab between review and submit and
            // refuse a suggestion that is now stale. Null is possible: the
            // column is nullable and only stamped once the stage moves.
            'seenStage' => $deal->stage->value,
            'seenStageChangedAt' => $deal->stage_changed_at?->toIso8601String(),
        ]);
    }

    /**
     * Write the suggestions the user accepted.
     *
     * Ownership is authorized by the form request; the won/lost freeze is
     * checked inside the action, against the locked row.
     */
    public function apply(ApplyMeetingNotesRequest $request, Deal $deal, ApplyMeetingNotes $action): RedirectResponse
    {
        $outcome = $action->apply($deal, $request->validated(), $request->user());

        return redirect()
            ->route('deals.show', $deal)
            ->with($outcome->level(), $outcome->message());
    }
}
