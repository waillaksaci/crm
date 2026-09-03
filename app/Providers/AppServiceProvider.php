<?php

namespace App\Providers;

use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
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

        // One password policy for every field that validates with
        // Password::defaults() — registration, reset and profile update.
        Password::defaults(fn () => Password::min(8)
            ->letters()
            ->mixedCase()
            ->numbers()
            ->uncompromised());
    }
}
