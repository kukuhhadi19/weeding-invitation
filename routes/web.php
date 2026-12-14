<?php

use App\Http\Controllers\Admin\AdminTemplatePreviewController;
use App\Http\Controllers\Auth\MagicLoginController;
use App\Http\Controllers\InvitationPreviewController;
use App\Http\Controllers\PublicInvitationController;
use App\Http\Controllers\SubscriptionCheckoutController;
use App\Http\Controllers\TemplatePreviewController;
use App\Services\InvitationDraftService;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::view('/', 'welcome');

Route::get('login/magic/{user}', MagicLoginController::class)
    ->middleware(['signed', 'throttle:6,1'])
    ->name('login.magic');

Route::view('dashboard', 'dashboard')
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Volt::route('templates', 'pages.templates.index')
    ->middleware(['auth', 'verified'])
    ->name('templates.index');

Volt::route('templates/{template:slug}/preview', 'pages.templates.preview')
    ->middleware(['auth', 'verified'])
    ->name('templates.preview');

Route::get('templates/{template:slug}/render', TemplatePreviewController::class)
    ->middleware(['auth', 'verified'])
    ->name('templates.render');

Volt::route('invitations', 'pages.invitations.index')
    ->middleware(['auth', 'verified'])
    ->name('invitations.index');

Volt::route('invitations/create', 'pages.invitations.create')
    ->middleware(['auth', 'verified'])
    ->name('invitations.create');

Volt::route('invitations/{invitation}/edit', 'pages.invitations.edit')
    ->middleware(['auth', 'verified'])
    ->name('invitations.edit');

Route::get('invitations/{invitation}/render', InvitationPreviewController::class)
    ->middleware(['auth', 'verified'])
    ->name('invitations.render');

Volt::route('subscription', 'pages.subscription')
    ->middleware(['auth', 'verified'])
    ->name('subscription.index');

Route::post('subscription/checkout', SubscriptionCheckoutController::class)
    ->middleware(['auth', 'verified'])
    ->name('subscription.checkout');

Volt::route('transactions', 'pages.transactions')
    ->middleware(['auth', 'verified'])
    ->name('transactions.index');

Route::middleware(['auth', 'verified', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::view('dashboard', 'admin.dashboard')->name('dashboard');
    Volt::route('categories', 'pages.admin.categories')->name('categories.index');
    Volt::route('templates', 'pages.admin.templates')->name('templates.index');
    Route::get('templates/{template}/preview', AdminTemplatePreviewController::class)->name('templates.preview');
});

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

require __DIR__.'/auth.php';

// Catch-all public wedding invitation route MUST remain last to avoid shadowing system routes.
Route::get('{slug}', PublicInvitationController::class)
    ->where('slug', InvitationDraftService::reservedSlugExclusionRegex())
    ->name('invitations.public');
