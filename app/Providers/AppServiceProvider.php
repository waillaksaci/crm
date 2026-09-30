<?php

namespace App\Providers;

use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Services\MeetingNotes\MeetingNotesExtractor;
use App\Services\MeetingNotes\StubExtractor;
use App\Support\OverdueFollowUps;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One instance per request, so the header and the dashboard share a
        // single COUNT rather than each issuing their own. scoped() rather
        // than singleton() so the memoised value is flushed between requests
        // on a long-lived container (Octane) instead of going stale.
        $this->app->scoped(OverdueFollowUps::class);

        // Which extractor backs the meeting-notes feature is configuration,
        // not a code change. An unrecognised value fails loudly at resolve
        // time rather than silently doing nothing.
        $this->app->bind(
            MeetingNotesExtractor::class,
            fn () => match (config('meeting-notes.extractor')) {
                'stub' => new StubExtractor,
                default => throw new RuntimeException('Unknown meeting notes extractor: '.config('meeting-notes.extractor')),
            }
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Store readable subject_type values ("customers" rather than the
        // FQCN), which also gives the activity routes their {type} segment.
        Relation::enforceMorphMap([
            'customers' => Customer::class,
            'leads' => Lead::class,
            'deals' => Deal::class,
        ]);

        // The bell renders on every authenticated page, not just the dashboard.
        View::composer(['layouts.header', 'layouts.navigation'], function ($view) {
            $overdue = $this->app->make(OverdueFollowUps::class);

            $view->with([
                'overdueCount' => $overdue->count(),
                'overdueActivities' => $overdue->recent(),
            ]);
        });

        // One password policy for every field that validates with
        // Password::defaults() — registration, reset and profile update.
        Password::defaults(fn () => Password::min(8)
            ->letters()
            ->mixedCase()
            ->numbers()
            ->uncompromised());
    }
}
