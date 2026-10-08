<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\MemberRemovalService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TeamMemberController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', User::class);

        // The order UserDeletionService locks members in, so the list reads
        // longest-standing first, the order succession follows.
        $members = User::query()
            ->where('team_id', $request->user()->team_id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(25);

        return response()->view('team.members.index', compact('members'));
    }

    /**
     * The member is taken as an id, not bound to a model: the service finds
     * them among the team's locked rows, so a user on another team is a 404
     * like one who does not exist.
     */
    public function destroy(Request $request, int $member, MemberRemovalService $removal): RedirectResponse
    {
        $removed = $removal->remove($request->user(), $member);

        return redirect()
            ->route('team.members.index')
            ->with('success', __(':name was removed from the team.', ['name' => $removed->name]));
    }
}
