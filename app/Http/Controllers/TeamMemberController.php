<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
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
}
