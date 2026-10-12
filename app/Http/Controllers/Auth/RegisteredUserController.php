<?php

namespace App\Http\Controllers\Auth;

use App\Enums\TeamRole;
use App\Http\Controllers\Controller;
use App\Models\Invitation;
use App\Models\Team;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * The one message for every way an invitation can fail to be usable:
     * unknown, used, revoked or expired. Nothing tells them apart.
     */
    private const INVALID_INVITATION = 'This invitation link is not valid.';

    /**
     * Display the registration view.
     *
     * With an invitation token in the query it shows the form for joining that
     * team, or, when the token is not usable, a page saying so and no form: a
     * bad link never falls back to a solo signup.
     */
    public function create(Request $request): View|Response
    {
        $token = $request->query('invitation');

        if ($token === null && ! $this->failedInvitationFlashed($request)) {
            return view('auth.register');
        }

        $invitation = is_string($token) ? Invitation::findByToken($token) : null;

        $response = $invitation?->isUsable()
            ? response()->view('auth.register', ['invitation' => $invitation, 'token' => $token])
            : response()->view('auth.invitation-invalid');

        // The page carries the token in the clear, and the font host it loads
        // would otherwise be told the address it was loaded from.
        return $response
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        // Anything other than an absent or empty field is an invitation, and an
        // unusable one fails; it never takes the solo path below.
        $token = $request->input('invitation');

        if ($token !== null && $token !== '') {
            return $this->registerWithInvitation($request, $token);
        }

        // The team and the user succeed or fail together, so a failed signup
        // cannot leave an orphan team behind. team_id is not fillable; the
        // team is attached through the relation.
        $user = DB::transaction(function () use ($request) {
            $team = Team::create(['name' => Team::nameFor($request->name)]);

            $user = new User([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
            ]);

            $user->team()->associate($team);
            $user->role = TeamRole::Owner;
            $user->save();

            return $user;
        });

        // After the commit, so a rolled-back signup sends no verification mail.
        event(new Registered($user));

        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }

    /**
     * Join the invitation's team. The user is created on that team and the
     * invitation marked used in one transaction, with the invitation locked and
     * checked there and nowhere else: whatever the page showed, only the row as
     * it is under the lock decides.
     *
     * @throws ValidationException
     */
    private function registerWithInvitation(Request $request, mixed $token): RedirectResponse
    {
        if (! is_string($token)) {
            throw $this->invalidInvitation();
        }

        // Three attempts: an account deletion or a member removal can deadlock this.
        $user = DB::transaction(function () use ($request, $token) {
            $invitation = Invitation::findByTokenForUpdate($token);

            if ($invitation === null || ! $invitation->isUsable()) {
                throw $this->invalidInvitation();
            }

            $user = new User([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
            ]);

            $user->team()->associate($invitation->team_id);
            $user->role = TeamRole::Member;
            $user->save();

            $invitation->forceFill(['used_at' => now(), 'used_by' => $user->id])->save();

            return $user;
        }, attempts: 3);

        // After the commit, and to the dashboard: no redirect carries the token.
        event(new Registered($user));

        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }

    /**
     * Redirected to the plain register address, so the token is not in the
     * Location; create() then shows the invalid-link page for the flashed error.
     */
    private function invalidInvitation(): ValidationException
    {
        return ValidationException::withMessages(['invitation' => self::INVALID_INVITATION])
            ->redirectTo(route('register'));
    }

    private function failedInvitationFlashed(Request $request): bool
    {
        $errors = $request->session()->get('errors');

        return $errors instanceof ViewErrorBag && $errors->has('invitation');
    }
}
