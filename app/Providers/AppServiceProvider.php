<?php

namespace App\Providers;

use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Services\MeetingNotes\AnthropicExtractor;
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
        //
        // scoped() rather than bind() so one instance, and one HTTP client,
        // serves a whole request instead of being rebuilt per resolution.
        $this->app->scoped(
            MeetingNotesExtractor::class,
            fn () => match (config('meeting-notes.extractor')) {
                'stub' => new StubExtractor,
                'anthropic' => new AnthropicExtractor(
                    apiKey: $this->requiredAnthropicKey(),
                    model: (string) config('services.anthropic.model'),
                    timeout: (int) config('services.anthropic.timeout'),
                    connectTimeout: (int) config('services.anthropic.connect_timeout'),
                    maxTokens: (int) config('services.anthropic.max_tokens'),
                ),
                default => throw new RuntimeException('Unknown meeting notes extractor: '.config('meeting-notes.extractor')),
            }
        );
    }

    /**
     * Selecting the anthropic extractor without a key is a misconfiguration,
     * so it is reported as one here rather than surfacing later as a 401 the
     * user sees as "the model is unavailable".
     */
    protected function requiredAnthropicKey(): string
    {
        $key = (string) config('services.anthropic.key');

        if ($key === '') {
            throw new RuntimeException('ANTHROPIC_API_KEY is not set, but the anthropic meeting-notes extractor is selected.');
        }

        return $key;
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
