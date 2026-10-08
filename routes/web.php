<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DealController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\MeetingNotesController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\TeamMemberController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/search', [SearchController::class, 'index'])->name('search');
    Route::get('/health', [HealthController::class, 'index'])->name('health');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Registered before the resources: customers/{customer} would otherwise
    // match "customers/export" and try to resolve it as a model.
    Route::get('customers/export', [CustomerController::class, 'export'])->name('customers.export');
    Route::get('leads/export', [LeadController::class, 'export'])->name('leads.export');
    Route::get('deals/export', [DealController::class, 'export'])->name('deals.export');

    Route::post('customers/bulk', [CustomerController::class, 'bulk'])->name('customers.bulk');
    Route::post('leads/bulk', [LeadController::class, 'bulk'])->name('leads.bulk');
    Route::post('deals/bulk', [DealController::class, 'bulk'])->name('deals.bulk');

    Route::resource('customers', CustomerController::class);

    Route::get('customers/{customer}/contacts/create', [ContactController::class, 'create'])->name('contacts.create');
    Route::post('customers/{customer}/contacts', [ContactController::class, 'store'])->name('contacts.store');

    Route::get('contacts/{contact}/edit', [ContactController::class, 'edit'])->name('contacts.edit');
    Route::put('contacts/{contact}', [ContactController::class, 'update'])->name('contacts.update');
    Route::delete('contacts/{contact}', [ContactController::class, 'destroy'])->name('contacts.destroy');

    Route::resource('leads', LeadController::class);
    Route::post('leads/{lead}/convert', [LeadController::class, 'convert'])->name('leads.convert');

    // Activities hang off a customer, lead or deal via the morph map alias.
    Route::post('{type}/{id}/activities', [ActivityController::class, 'store'])
        ->whereIn('type', ['customers', 'leads', 'deals'])
        ->whereNumber('id')
        ->name('activities.store');
    Route::patch('activities/{activity}/complete', [ActivityController::class, 'complete'])->name('activities.complete');
    Route::delete('activities/{activity}', [ActivityController::class, 'destroy'])->name('activities.destroy');

    Route::get('/pipeline', [DealController::class, 'pipeline'])->name('deals.pipeline');
    Route::patch('deals/{deal}/stage', [DealController::class, 'updateStage'])->name('deals.stage');

    // Above the resource route: a literal segment after {deal} would
    // otherwise never be reached.
    Route::post('deals/{deal}/meeting-notes', [MeetingNotesController::class, 'review'])->name('deals.meeting-notes.review');
    Route::post('deals/{deal}/meeting-notes/apply', [MeetingNotesController::class, 'apply'])->name('deals.meeting-notes.apply');

    Route::resource('deals', DealController::class);

    Route::get('team/members', [TeamMemberController::class, 'index'])->name('team.members.index');
    Route::delete('team/members/{member}', [TeamMemberController::class, 'destroy'])
        ->where('member', '[0-9]{1,18}')
        ->name('team.members.destroy');

    // Its own counter ("invitations"): an unprefixed throttle is keyed by user
    // alone, so it would share one with every other unprefixed throttle.
    Route::get('team/invitations', [InvitationController::class, 'index'])->name('team.invitations.index');
    Route::post('team/invitations', [InvitationController::class, 'store'])
        ->middleware('throttle:10,1,invitations')
        ->name('team.invitations.store');
    Route::delete('team/invitations/{invitation}', [InvitationController::class, 'destroy'])->name('team.invitations.destroy');
});

require __DIR__.'/auth.php';
