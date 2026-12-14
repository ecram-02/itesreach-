<?php

use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\ReportExportController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\UnsubscribeController;
use App\Livewire\Analytics;
use App\Livewire\Audit;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\ResetPassword;
use App\Livewire\Campaigns;
use App\Livewire\Contacts;
use App\Livewire\Dashboard\Index as Dashboard;
use App\Livewire\EmailAccounts;
use App\Livewire\FollowUps;
use App\Livewire\Profile\Edit as Profile;
use App\Livewire\Reports;
use App\Livewire\Responses;
use App\Livewire\Roles;
use App\Livewire\Settings;
use App\Livewire\Suppressions;
use App\Livewire\Users;
use App\Models\Campaign;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::get('/robots.txt', fn () => response()
    ->view('seo.robots')
    ->header('Content-Type', 'text/plain; charset=UTF-8'))
    ->name('robots');

Route::get('/sitemap.xml', fn () => response()
    ->view('seo.sitemap')
    ->header('Content-Type', 'application/xml; charset=UTF-8'))
    ->name('sitemap');

Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
    Route::get('/forgot-password', ForgotPassword::class)->name('password.request');
    Route::get('/reset-password/{token}', ResetPassword::class)->name('password.reset');
});

Route::post('/logout', LogoutController::class)->middleware('auth')->name('logout');

Route::get('/unsubscribe/{token}', [UnsubscribeController::class, 'show'])->name('unsubscribe.show');
Route::post('/unsubscribe/{token}', [UnsubscribeController::class, 'confirm'])->name('unsubscribe.confirm');

Route::get('/t/open/{message:tracking_token}', [TrackingController::class, 'open'])
    ->middleware('signed')
    ->name('tracking.open');
Route::get('/t/click/{message:tracking_token}', [TrackingController::class, 'click'])
    ->middleware('signed')
    ->name('tracking.click');

Route::middleware(['auth', 'active', 'mailbox'])->group(function () {
    Route::get('/dashboard', Dashboard::class)->name('dashboard');
    Route::get('/profile', Profile::class)->name('profile.edit');

    Route::prefix('campaigns')->name('campaigns.')->group(function () {
        Route::get('/', Campaigns\Index::class)->name('index');
        Route::get('/create', Campaigns\Form::class)->name('create');

        Route::get('/{campaignId}', function (string $campaignId) {
            return redirect()->route('campaigns.show', Campaign::query()->findOrFail($campaignId));
        })->whereNumber('campaignId');

        Route::get('/{campaign}', Campaigns\Show::class)->name('show');

        Route::get('/{campaignId}/edit', function (string $campaignId) {
            return redirect()->route('campaigns.edit', Campaign::query()->findOrFail($campaignId));
        })->whereNumber('campaignId');

        Route::get('/{campaign}/edit', Campaigns\Form::class)->name('edit');
    });

    Route::prefix('contacts')->name('contacts.')->group(function () {
        Route::get('/', Contacts\Index::class)->name('index');
        Route::get('/create', Contacts\Form::class)->name('create');
        Route::get('/{contact}', Contacts\Show::class)->name('show');
        Route::get('/{contact}/edit', Contacts\Form::class)->name('edit');
    });

    Route::get('/follow-ups', FollowUps\Index::class)->name('follow-ups.index');
    Route::get('/responses', Responses\Index::class)->name('responses.index');
    Route::get('/suppressions', Suppressions\Index::class)->name('suppressions.index');

    Route::get('/reports', Reports\Index::class)->name('reports.index');
    Route::get('/reports/daily/{dailyReport}/pdf', [ReportExportController::class, 'dailyPdf'])->name('reports.daily.pdf');
    Route::get('/reports/daily/{dailyReport}/excel', [ReportExportController::class, 'dailyExcel'])->name('reports.daily.excel');
    Route::get('/reports/weekly/{weeklyReport}/pdf', [ReportExportController::class, 'weeklyPdf'])->name('reports.weekly.pdf');
    Route::get('/reports/weekly/{weeklyReport}/excel', [ReportExportController::class, 'weeklyExcel'])->name('reports.weekly.excel');
    Route::get('/reports/campaigns/{campaign}/pdf', [ReportExportController::class, 'campaignPdf'])->name('reports.campaign.pdf');

    Route::get('/analytics', Analytics\Index::class)->name('analytics.index');

    Route::get('/email-accounts', EmailAccounts\Index::class)->name('email-accounts.index');
    Route::get('/users', Users\Index::class)->name('users.index');
    Route::get('/roles', Roles\Index::class)->name('roles.index');
    Route::get('/settings', Settings\Index::class)->name('settings.index');
    Route::get('/audit-log', Audit\Index::class)->name('audit.index');
});
