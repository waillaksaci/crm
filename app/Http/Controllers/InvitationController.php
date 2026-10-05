<?php

namespace App\Http\Controllers;

use App\Models\Invitation;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class InvitationController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Invitation::class);

        $link = $this->flashedLink($request);

        // Created and then id, so invitations made in the same second still
        // fall in a stable order across pages.
        $invitations = Invitation::visibleTo($request->user())
            ->with('creator')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25);

        $response = response()->view('team.invitations.index', compact('invitations', 'link'));

        // The page carries the link in the clear, so nothing may keep a copy.
        if ($link !== null) {
            $response->header('Cache-Control', 'no-store');
        }

        return $response;
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Invitation::class);

        $data = $request->validate([
            'label' => ['nullable', 'string', 'max:255'],
        ]);

        [, $raw] = Invitation::issue($request->user(), $data['label'] ?? null);

        // Encrypted before it goes into the session: the session store may be
        // a table or a file that is readable, and a flashed raw token would sit
        // there in plain text. The redirect URL does not carry it either.
        return redirect()
            ->route('team.invitations.index')
            ->with('invitation_link', Crypt::encryptString(url('/register').'?invitation='.$raw));
    }

    public function destroy(Invitation $invitation): RedirectResponse
    {
        $this->authorize('revoke', $invitation);

        DB::transaction(function () use ($invitation) {
            // Locked and checked again: between the check above and here the
            // invitation may have been accepted or revoked by someone else.
            $locked = Invitation::query()->lockForUpdate()->findOrFail($invitation->id);

            $this->authorize('revoke', $locked);

            $locked->forceFill(['revoked_at' => now()])->save();
        });

        return redirect()
            ->route('team.invitations.index')
            ->with('success', 'Invitation revoked.');
    }

    /**
     * The link flashed by store(), decrypted. Nothing usable in the session
     * (no value, or one that will not decrypt) means no link is shown.
     */
    protected function flashedLink(Request $request): ?string
    {
        $encrypted = $request->session()->get('invitation_link');

        if (! is_string($encrypted) || $encrypted === '') {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            return null;
        }
    }
}
