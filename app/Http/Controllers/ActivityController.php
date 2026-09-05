<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreActivityRequest;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ActivityController extends Controller
{
    use AuthorizesRequests;

    /**
     * Log an activity against a customer, lead or deal.
     */
    public function store(StoreActivityRequest $request, string $type, string $id): RedirectResponse
    {
        $subject = $this->resolveSubject($type, $id);

        $this->authorize('create', [Activity::class, $subject]);

        $activity = $subject->activities()->make($request->validated());
        $activity->user()->associate($request->user());
        $activity->save();

        return redirect()
            ->route($this->showRouteFor($subject), $subject)
            ->with('success', 'Activity added.');
    }

    /**
     * Mark a follow-up as done.
     */
    public function complete(Request $request, Activity $activity): RedirectResponse|JsonResponse
    {
        $this->authorize('complete', $activity);

        // Already-completed follow-ups keep their original timestamp.
        if ($activity->completed_at === null) {
            $activity->completed_at = now();
            $activity->save();
        }

        // The header bell marks things done in place; a form post still
        // redirects to the record as before.
        if ($request->wantsJson()) {
            return response()->json(['completed_at' => $activity->completed_at]);
        }

        $subject = $activity->subject;

        return redirect()
            ->route($this->showRouteFor($subject), $subject)
            ->with('success', 'Follow-up completed.');
    }

    public function destroy(Activity $activity): RedirectResponse
    {
        $this->authorize('delete', $activity);

        $subject = $activity->subject;

        $activity->delete();

        return redirect()
            ->route($this->showRouteFor($subject), $subject)
            ->with('success', 'Activity deleted.');
    }

    /**
     * Turn the {type}/{id} pair from the URL into the subject model.
     */
    protected function resolveSubject(string $type, string $id): Model
    {
        $class = Relation::getMorphedModel($type);

        if ($class === null) {
            throw new NotFoundHttpException;
        }

        return $class::findOrFail($id);
    }

    /**
     * The show route a subject redirects back to.
     */
    protected function showRouteFor(Model $subject): string
    {
        return match (true) {
            $subject instanceof Customer => 'customers.show',
            $subject instanceof Lead => 'leads.show',
            $subject instanceof Deal => 'deals.show',
        };
    }
}
