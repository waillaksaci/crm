<?php

namespace App\Http\Controllers;

use App\Models\Deal;
use App\Services\MeetingNotes\MeetingNotesExtractor;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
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

        $result = $this->extractor->extract($data['notes'], $deal);

        return view('deals.meeting-notes.review', [
            'deal' => $deal,
            'notes' => $data['notes'],
            'result' => $result,
            // Captured as the user saw them, so apply() can tell whether the
            // deal moved on in another tab between review and submit and
            // refuse a suggestion that is now stale. Null is possible: the
            // column is nullable and only stamped once the stage moves.
            'seenStage' => $deal->stage->value,
            'seenStageChangedAt' => $deal->stage_changed_at?->toIso8601String(),
        ]);
    }

    /**
     * Apply the accepted suggestions. Not implemented yet — the route exists
     * so the review form has somewhere to post to.
     */
    public function apply(Request $request, Deal $deal): never
    {
        $this->authorize('update', $deal);

        abort(501, 'Applying meeting-note suggestions is not implemented yet.');
    }
}
