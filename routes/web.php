<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\PeopleController;
use App\Http\Controllers\TimezoneController;
use App\Modules\Analytics\Presentation\Http\Controllers\AnalyticsController;
use App\Modules\Analytics\Presentation\Http\Controllers\AnalyticsExportController;
use App\Modules\Deduplication\Presentation\Http\Controllers\ClusterSplitController;
use App\Modules\Deduplication\Presentation\Http\Controllers\DuplicateCandidateController;
use App\Modules\Matching\Application\PresetTermOptions;
use App\Modules\Matching\Presentation\Http\Controllers\ClusterController;
use App\Modules\Matching\Presentation\Http\Controllers\FeedController;
use App\Modules\Matching\Presentation\Http\Controllers\FeedExportController;
use App\Modules\Matching\Presentation\Http\Controllers\PresetActivationController;
use App\Modules\Matching\Presentation\Http\Controllers\PresetController;
use App\Modules\Matching\Presentation\Http\Controllers\PresetDuplicateController;
use App\Modules\Matching\Presentation\Http\Controllers\PresetEnabledController;
use App\Modules\Matching\Presentation\Http\Controllers\PresetExportController;
use App\Modules\Matching\Presentation\Http\Controllers\PresetPreviewController;
use App\Modules\Matching\Presentation\Http\Controllers\PresetTermController;
use App\Modules\Matching\Presentation\Http\Controllers\PresetVersionController;
use App\Modules\Notifications\Presentation\Http\Controllers\NotificationChannelController;
use App\Modules\Notifications\Presentation\Http\Controllers\NotificationOutboxController;
use App\Modules\Notifications\Presentation\Http\Controllers\NotificationRuleController;
use App\Modules\Notifications\Presentation\Http\Controllers\NotificationsController;
use App\Modules\Notifications\Presentation\Http\Controllers\TestAllChannelsController;
use App\Modules\Operations\Presentation\Http\Controllers\DashboardController;
use App\Modules\Operations\Presentation\Http\Controllers\ListingController;
use App\Modules\Operations\Presentation\Http\Controllers\QuarantineController;
use App\Modules\Operations\Presentation\Http\Controllers\SourceCircuitController;
use App\Modules\Operations\Presentation\Http\Controllers\SourceEnabledController;
use App\Modules\Operations\Presentation\Http\Controllers\SourceHealthController;
use App\Modules\Operations\Presentation\Http\Controllers\SourceRunAllController;
use App\Modules\Operations\Presentation\Http\Controllers\SourceRunController;
use App\Modules\Settings\Presentation\Http\Controllers\SettingsController;
use App\Modules\Summaries\Presentation\Http\Controllers\AiSettingsController;
use App\Modules\Summaries\Presentation\Http\Controllers\ListingSummaryController;
use App\Modules\Workflow\Presentation\Http\Controllers\ApplicationController;
use App\Modules\Workflow\Presentation\Http\Controllers\ApplicationKitController;
use App\Modules\Workflow\Presentation\Http\Controllers\BlockedCompanyController;
use App\Modules\Workflow\Presentation\Http\Controllers\BulkJobController;
use App\Modules\Workflow\Presentation\Http\Controllers\CvController;
use App\Modules\Workflow\Presentation\Http\Controllers\JobNoteController;
use App\Modules\Workflow\Presentation\Http\Controllers\JobStateController;
use App\Modules\Workflow\Presentation\Http\Controllers\JobTagController;
use App\Modules\Workflow\Presentation\Http\Controllers\SavedAnswerController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', LogoutController::class)->name('logout');

    // Every account: its own search over the shared market data.
    Route::middleware('can:use-sift')->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
        Route::get('/analytics/export', AnalyticsExportController::class)->name('analytics.export');

        Route::get('/feed', [FeedController::class, 'index'])->name('feed.index');
        Route::get('/feed/export', FeedExportController::class)->name('feed.export');
        Route::get('/clusters/{cluster}', [ClusterController::class, 'show'])->whereUuid('cluster')->name('clusters.show');
        Route::post('/workflow/bulk', [BulkJobController::class, 'store'])->name('workflow.bulk');
        Route::post('/workflow/undo', [BulkJobController::class, 'undo'])->name('workflow.undo');

        Route::prefix('applications')->name('applications.')->group(function (): void {
            Route::get('/', [ApplicationController::class, 'index'])->name('index');
            Route::post('/', [ApplicationController::class, 'store'])->name('store');
            Route::post('/vacancies', [ApplicationController::class, 'track'])->name('track');
            Route::prefix('kit')->name('kit.')->group(function (): void {
                Route::get('/', ApplicationKitController::class)->name('index');
                Route::post('/cvs', [CvController::class, 'store'])->name('cvs.store');
                Route::put('/cvs/{cv}', [CvController::class, 'update'])->whereUuid('cv')->name('cvs.update');
                Route::delete('/cvs/{cv}', [CvController::class, 'destroy'])->whereUuid('cv')->name('cvs.destroy');
                Route::post('/cvs/{cv}/offer', [CvController::class, 'offer'])->whereUuid('cv')->name('cvs.offer');
                Route::get('/cvs/{cv}/file', [CvController::class, 'file'])->whereUuid('cv')->name('cvs.file');
                Route::post('/answers', [SavedAnswerController::class, 'store'])->name('answers.store');
                Route::put('/answers/{answer}', [SavedAnswerController::class, 'update'])->whereUuid('answer')->name('answers.update');
                Route::delete('/answers/{answer}', [SavedAnswerController::class, 'destroy'])->whereUuid('answer')->name('answers.destroy');
            });
            Route::prefix('/{application}')->whereUuid('application')->group(function (): void {
                Route::put('/', [ApplicationController::class, 'update'])->name('update');
                Route::post('/stage', [ApplicationController::class, 'stage'])->name('stage');
                Route::put('/follow-up', [ApplicationController::class, 'followUp'])->name('follow-up');
                Route::delete('/', [ApplicationController::class, 'destroy'])->name('destroy');
            });
        });

        Route::prefix('/clusters/{cluster}/workflow')->whereUuid(['cluster', 'note', 'tag'])->name('workflow.')->group(function (): void {
            Route::post('/status', [JobStateController::class, 'transition'])->name('status');
            Route::post('/restore', [JobStateController::class, 'restore'])->name('restore');
            Route::put('/follow-up', [JobStateController::class, 'followUp'])->name('follow-up');
            Route::put('/cv', [JobStateController::class, 'cv'])->name('cv');
            Route::post('/notes', [JobNoteController::class, 'store'])->name('notes.store');
            Route::delete('/notes/{note}', [JobNoteController::class, 'destroy'])->name('notes.destroy');
            Route::post('/tags', [JobTagController::class, 'store'])->name('tags.store');
            Route::delete('/tags/{tag}', [JobTagController::class, 'destroy'])->name('tags.destroy');
        });

        Route::prefix('presets')->name('presets.')->group(function (): void {
            Route::get('/', [PresetController::class, 'index'])->name('index');
            Route::get('/create', [PresetController::class, 'create'])->name('create');
            Route::post('/', [PresetController::class, 'store'])->name('store');
            Route::post('/preview', [PresetPreviewController::class, 'draft'])->name('preview');
            Route::get('/terms/{type}', PresetTermController::class)->whereIn('type', PresetTermOptions::TYPES)->name('terms');

            Route::prefix('/{preset}')->whereUuid('preset')->group(function (): void {
                Route::get('/', [PresetController::class, 'show'])->name('show');
                Route::put('/', [PresetController::class, 'update'])->name('update');
                Route::delete('/', [PresetController::class, 'destroy'])->name('destroy');
                Route::patch('/enabled', [PresetEnabledController::class, 'update'])->name('enabled.update');
                Route::post('/duplicate', [PresetDuplicateController::class, 'store'])->name('duplicate');
                Route::get('/export', PresetExportController::class)->name('export');
                Route::get('/versions/create', [PresetVersionController::class, 'create'])->name('versions.create');
                Route::post('/versions', [PresetVersionController::class, 'store'])->name('versions.store');

                Route::prefix('/versions/{version}')->whereUuid('version')->group(function (): void {
                    Route::post('/preview', [PresetPreviewController::class, 'version'])->name('versions.preview');
                    Route::post('/activate', [PresetActivationController::class, 'store'])->name('versions.activate');
                });
            });
        });

        Route::prefix('notifications')->name('notifications.')->group(function (): void {
            Route::get('/', NotificationsController::class)->name('index');
            Route::post('/channels', [NotificationChannelController::class, 'store'])->name('channels.store');
            Route::prefix('/channels/{channel}')->whereUuid('channel')->name('channels.')->group(function (): void {
                Route::patch('/', [NotificationChannelController::class, 'update'])->name('update');
                Route::delete('/', [NotificationChannelController::class, 'destroy'])->name('destroy');
                Route::post('/verify', [NotificationChannelController::class, 'verify'])->name('verify');
                Route::post('/resend-verification', [NotificationChannelController::class, 'resendVerification'])->name('resend-verification');
                Route::post('/test', [NotificationChannelController::class, 'test'])->name('test');
            });
            Route::post('/rules', [NotificationRuleController::class, 'store'])->name('rules.store');
            Route::prefix('/rules/{rule}')->whereUuid('rule')->name('rules.')->group(function (): void {
                Route::patch('/', [NotificationRuleController::class, 'update'])->name('update');
                Route::delete('/', [NotificationRuleController::class, 'destroy'])->name('destroy');
            });
            Route::post('/outbox/{outbox}/retry', [NotificationOutboxController::class, 'retry'])
                ->whereUuid('outbox')
                ->name('outbox.retry');
        });

        Route::prefix('summaries')->name('summaries.')->group(function (): void {
            Route::get('/', [AiSettingsController::class, 'show'])->name('index');
            Route::put('/settings', [AiSettingsController::class, 'update'])->name('settings.update');
            Route::post('/listings/{listing}', [ListingSummaryController::class, 'store'])
                ->whereUuid('listing')
                ->name('generate');
        });

        Route::prefix('settings')->name('settings.')->group(function (): void {
            Route::put('/timezone', TimezoneController::class)->name('timezone');

            Route::prefix('blocked-companies')->name('blocked-companies.')->group(function (): void {
                Route::get('/', [BlockedCompanyController::class, 'index'])->name('index');
                Route::post('/', [BlockedCompanyController::class, 'store'])->name('store');
                Route::delete('/{block}', [BlockedCompanyController::class, 'destroy'])->whereUuid('block')->name('destroy');
            });
        });

        Route::prefix('account')->name('account.')->group(function (): void {
            Route::get('/', [AccountController::class, 'show'])->name('show');
            Route::put('/', [AccountController::class, 'update'])->name('update');
            Route::put('/password', [AccountController::class, 'password'])->middleware('throttle:6,1')->name('password');
        });
    });

    // The admin alone: sources, collected listings, duplicates, global settings and accounts.
    Route::middleware('can:operate-sources')->group(function (): void {
        Route::prefix('listings')->name('listings.')->group(function (): void {
            Route::get('/', [ListingController::class, 'index'])->name('index');
            Route::get('/{listing}', [ListingController::class, 'show'])
                ->whereUuid('listing')
                ->name('show');
        });

        Route::post('/clusters/{cluster}/split', [ClusterSplitController::class, 'store'])->whereUuid('cluster')->name('clusters.split');

        Route::prefix('duplicates')->name('duplicates.')->group(function (): void {
            Route::get('/', [DuplicateCandidateController::class, 'index'])->name('index');
            Route::prefix('/{candidate}')->whereUuid('candidate')->group(function (): void {
                Route::get('/', [DuplicateCandidateController::class, 'show'])->name('show');
                Route::post('/same', [DuplicateCandidateController::class, 'same'])->name('same');
                Route::post('/different', [DuplicateCandidateController::class, 'different'])->name('different');
                Route::post('/skip', [DuplicateCandidateController::class, 'skip'])->name('skip');
            });
        });

        Route::prefix('settings')->name('settings.')->group(function (): void {
            Route::get('/', [SettingsController::class, 'index'])->name('index');
            Route::post('/discord/test', TestAllChannelsController::class)->middleware('throttle:6,1')->name('discord.test');
            Route::put('/{group}', [SettingsController::class, 'update'])
                ->whereIn('group', ['collection', 'ai', 'discord'])
                ->name('update');
        });

        Route::prefix('people')->name('people.')->group(function (): void {
            Route::get('/', [PeopleController::class, 'index'])->name('index');
            Route::post('/', [PeopleController::class, 'store'])->name('store');
            Route::prefix('/{user}')->whereUuid('user')->group(function (): void {
                Route::post('/password', [PeopleController::class, 'resetPassword'])->name('password');
                Route::delete('/', [PeopleController::class, 'destroy'])->name('destroy');
            });
        });

        Route::prefix('operations')->name('operations.')->group(function (): void {
            Route::get('/sources', [SourceHealthController::class, 'index'])->name('sources.index');
            Route::post('/sources/runs', SourceRunAllController::class)->name('sources.runs.store-all');

            Route::get('/quarantine', [QuarantineController::class, 'index'])->name('quarantine.index');
            Route::post('/quarantine/{record}/discard', [QuarantineController::class, 'discard'])
                ->whereUuid('record')
                ->name('quarantine.discard');

            Route::prefix('/sources/{sourceCode}')
                ->where(['sourceCode' => '[a-z0-9_]{1,64}'])
                ->name('sources.')
                ->group(function (): void {
                    Route::get('/', [SourceHealthController::class, 'show'])->name('show');
                    Route::patch('/enabled', [SourceEnabledController::class, 'update'])->name('enabled.update');
                    Route::post('/runs', [SourceRunController::class, 'store'])->name('runs.store');
                    Route::post('/circuit/reset', [SourceCircuitController::class, 'reset'])->name('circuit.reset');
                });
        });
    });
});
