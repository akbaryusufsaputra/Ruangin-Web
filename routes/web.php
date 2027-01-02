<?php

use App\Http\Controllers\Admin\AhspLibraryController;
use App\Http\Controllers\Admin\AnalyticsEventController;
use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\AppConfigController;
use App\Http\Controllers\Admin\AppErrorController;
use App\Http\Controllers\Admin\AppVersionController;
use App\Http\Controllers\Admin\ContentItemController;
use App\Http\Controllers\Admin\ContestController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FeatureController;
use App\Http\Controllers\Admin\FeedbackController;
use App\Http\Controllers\Admin\InstallationController;
use App\Http\Controllers\Admin\LogActivityController;
use App\Http\Controllers\Admin\MaterialSuggestionController;
use App\Http\Controllers\Admin\MobileUserController;
use App\Http\Controllers\Admin\PackageController;
use App\Http\Controllers\Admin\PricebookEntryController;
use App\Http\Controllers\Admin\PriceListController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\ProjectController;
use App\Http\Controllers\Admin\ReferralCodeController;
use App\Http\Controllers\Admin\RegionController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SwitchRoleController;
use App\Http\Controllers\Admin\TicketController;
use App\Http\Controllers\Admin\TransactionController;
use App\Http\Controllers\Admin\TwoFactorController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WhatsappSettingController;
use App\Http\Controllers\ContestPageController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\LegalController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\NewPasswordController;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;

/*
 * Authentication — Fortify routes are ignored (FortifyServiceProvider) and declared here, as in med-expo.
 */
Route::middleware('guest:'.config('fortify.guard'))->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:login');

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])->name('password.email')->middleware('throttle:auth-strict');
    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('reset-password', [NewPasswordController::class, 'store'])->name('password.update')->middleware('throttle:auth-strict');
});

Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

/*
 * Public landing page; the admin panel lives under /backend.
 */
Route::get('/', [LandingController::class, 'index'])->name('landing');
Route::get('/event', ContestPageController::class)->name('event');
Route::get('/privacy', [LegalController::class, 'privacy'])->name('privacy');
Route::get('/syarat-ketentuan', [LegalController::class, 'terms'])->name('terms');
Route::get('/password-diganti', [LegalController::class, 'passwordChanged'])->name('password.changed');
Route::get('/hapus-akun', [LegalController::class, 'deleteAccountPage'])->name('account-deletion');
Route::post('/hapus-akun', [LegalController::class, 'deleteAccount'])->name('account-deletion.store')->middleware('throttle:5,1');

/*
 * Standard med-expo resource block: index/table/create/store/edit/update/destroy,
 * each gated with has_access:module.<perm>.<action>. $only trims the actions.
 */
$crud = function (string $prefix, string $controller, string $perm, string $param, array $only = ['index', 'create', 'edit', 'delete']) {
    Route::controller($controller)->prefix($prefix)->name("{$prefix}.")->group(function () use ($perm, $param, $only) {
        if (in_array('index', $only, true)) {
            Route::get('/', 'index')->name('index')->middleware("has_access:module.{$perm}.index");
            Route::get('/table', 'table')->name('table')->middleware("has_access:module.{$perm}.index");
        }
        if (in_array('create', $only, true)) {
            Route::get('/create', 'create')->name('create')->middleware("has_access:module.{$perm}.create");
            Route::post('/', 'store')->name('store')->middleware("has_access:module.{$perm}.create");
        }
        if (in_array('edit', $only, true)) {
            Route::get("/{{$param}}/edit", 'edit')->name('edit')->middleware("has_access:module.{$perm}.edit");
            Route::match(['put', 'patch'], "/{{$param}}", 'update')->name('update')->middleware("has_access:module.{$perm}.edit");
        }
        if (in_array('delete', $only, true)) {
            Route::delete("/{{$param}}", 'destroy')->name('destroy')->middleware("has_access:module.{$perm}.delete");
        }
    });
};

Route::prefix('backend')->name('admin.')->middleware(['auth:sanctum', 'active'])->group(function () use ($crud) {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard.index')
        ->middleware('has_access:module.dashboard.index');

    Route::controller(ProfileController::class)->prefix('user')->name('profile.')->group(function () {
        Route::get('/profile', 'show')->name('show');
        Route::put('/profile', 'update')->name('update');
        Route::get('/password', 'showPassword')->name('password');
        Route::put('/password', 'updatePassword')->name('password-update');
    });
    Route::controller(TwoFactorController::class)->prefix('user/two-factor')->name('profile.two-factor')->group(function () {
        Route::get('/', 'show');
        Route::middleware('throttle:5,1')->group(function () {
            Route::post('/', 'store')->name('.store');
            Route::post('/confirm', 'confirm')->name('.confirm');
            Route::post('/verify', 'verify')->name('.verify');
            Route::delete('/', 'destroy')->name('.destroy');
        });
    });

    /* No has_access on purpose: a role without permissions must still be able to switch away. */
    Route::post('switch-role', [SwitchRoleController::class, 'store'])->name('switch-role');

    // User & Device
    $crud('mobile-users', MobileUserController::class, 'mobile-users', 'user');
    Route::controller(MobileUserController::class)->prefix('mobile-users')->name('mobile-users.')->group(function () {
        Route::post('/{user}/assign-package', 'assignPackage')->name('assign-package')->middleware('has_access:module.packages.assign');
        Route::post('/{user}/toggle-active', 'toggleActive')->name('toggle-active')->middleware('has_access:module.mobile-users.edit');
        Route::get('/{user}', 'show')->name('show')->middleware('has_access:module.mobile-users.index');
    });
    $crud('installations', InstallationController::class, 'installations', 'installation', ['index', 'delete']);
    $crud('analytics-events', AnalyticsEventController::class, 'analytics-events', 'analyticsEvent', ['index']);

    // Monetization
    $crud('packages', PackageController::class, 'packages', 'package');
    Route::post('packages/run-expire', [PackageController::class, 'runExpire'])->name('packages.run-expire')
        ->middleware('has_access:module.packages.run-expire');
    $crud('features', FeatureController::class, 'features', 'feature');
    $crud('transactions', TransactionController::class, 'transactions', 'transaction', ['index']);

    Route::controller(ReferralCodeController::class)->prefix('referral-codes')->name('referral-codes.')->group(function () {
        Route::middleware('has_access:module.referral-codes.index')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/table', 'table')->name('table');
        });
        Route::middleware(['has_access:module.referral-codes.create', 'two_factor'])->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
        });
        Route::middleware(['has_access:module.referral-codes.edit', 'two_factor'])->group(function () {
            Route::post('/switch', 'switch')->name('switch');
            Route::get('/{referralCode}/edit', 'edit')->name('edit')->whereNumber('referralCode');
            Route::put('/{referralCode}', 'update')->name('update')->whereNumber('referralCode');
            Route::post('/{referralCode}/toggle', 'toggle')->name('toggle')->whereNumber('referralCode');
        });
    });

    // App Management
    $crud('app-configs', AppConfigController::class, 'app-configs', 'appConfig');
    Route::controller(AppConfigController::class)->prefix('app-configs')->name('app-configs.')
        ->middleware('has_access:module.app-configs.publish')->group(function () {
            Route::post('/{appConfig}/publish', 'publish')->name('publish');
            Route::post('/{appConfig}/rollback/{version}', 'rollback')->name('rollback');
        });
    $crud('announcements', AnnouncementController::class, 'content-items', 'announcement');
    Route::post('announcements/test', [AnnouncementController::class, 'test'])->name('announcements.test')
        ->middleware('has_access:module.content-items.create');
    $crud('content-items', ContentItemController::class, 'content-items', 'contentItem');
    Route::controller(ContestController::class)->prefix('contest')->name('contest.')->group(function () {
        Route::middleware('has_access:module.contest.index')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{entry}/files/{slot}', 'file')->name('file');
        });
        Route::middleware('has_access:module.contest.edit')->group(function () {
            Route::post('/status', 'status')->name('status');
            Route::post('/visibility', 'visibility')->name('visibility');
            Route::post('/finish', 'finish')->name('finish');
            Route::put('/{entry}', 'judge')->name('judge');
        });
    });
    $crud('tickets', TicketController::class, 'feedback', 'feedback', ['index']);
    $crud('feedback', FeedbackController::class, 'feedback', 'feedback', ['index', 'delete']);
    Route::controller(FeedbackController::class)->prefix('feedback')->name('feedback.')->group(function () {
        Route::get('/{feedback}', 'show')->name('show')->middleware('has_access:module.feedback.index');
        Route::put('/{feedback}/status', 'updateStatus')->name('status')->middleware('has_access:module.feedback.edit');
        Route::put('/{feedback}/triage', 'triage')->name('triage')->middleware('has_access:module.feedback.edit');
        Route::post('/{feedback}/toggle-hidden', 'toggleHidden')->name('toggle-hidden')->middleware('has_access:module.feedback.edit');
        Route::post('/{feedback}/reports/resolve', 'resolveReports')->name('reports.resolve')->middleware('has_access:module.feedback.edit');
        Route::post('/{feedback}/comments', 'storeComment')->name('comments.store')->middleware('has_access:module.feedback.edit');
        Route::post('/{feedback}/comments/{comment}/toggle-hidden', 'toggleCommentHidden')->name('comments.toggle-hidden')->middleware('has_access:module.feedback.edit');
    });
    Route::controller(AppErrorController::class)->prefix('app-errors')->name('app-errors.')
        ->middleware('has_access:module.app-errors.index')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{analyticsEvent}', 'show')->name('show');
        });

    // Master Data
    $crud('projects', ProjectController::class, 'projects', 'project', ['index', 'delete']);
    Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show')
        ->middleware('has_access:module.projects.index');
    Route::get('projects/{project}/scene', [ProjectController::class, 'scene'])->name('projects.scene')
        ->middleware('has_access:module.projects.index');
    $crud('pricebook', PricebookEntryController::class, 'pricebook', 'pricebookEntry');

    // AHSP per daerah: regions, AHSP libraries, HSPK price lists (published = frozen)
    $crud('regions', RegionController::class, 'regions', 'region', ['index']);
    Route::post('regions/{region}/toggle-active', [RegionController::class, 'toggleActive'])->name('regions.toggle-active')
        ->middleware('has_access:module.regions.edit');

    $crud('ahsp', AhspLibraryController::class, 'ahsp', 'ahspLibrary');
    Route::controller(AhspLibraryController::class)->prefix('ahsp/{ahspLibrary}')->name('ahsp.')->group(function () {
        Route::middleware('has_access:module.ahsp.edit')->group(function () {
            Route::post('/items', 'storeItem')->name('items.store');
            Route::put('/items/{item}', 'updateItem')->name('items.update');
            Route::delete('/items/{item}', 'destroyItem')->name('items.destroy');
            Route::post('/import/preview', 'importPreview')->name('import.preview');
            Route::post('/import', 'import')->name('import');
            Route::post('/toggle-active', 'toggleActive')->name('toggle-active');
        });
        Route::post('/publish', 'publish')->name('publish')->middleware('has_access:module.ahsp.publish');
        Route::post('/new-version', 'newVersion')->name('new-version')->middleware('has_access:module.ahsp.create');
    });

    $crud('price-lists', PriceListController::class, 'price-lists', 'priceList');
    Route::controller(PriceListController::class)->prefix('price-lists/{priceList}')->name('price-lists.')->group(function () {
        Route::middleware('has_access:module.price-lists.edit')->group(function () {
            Route::post('/entries', 'storeEntry')->name('entries.store');
            Route::put('/entries/{entry}', 'updateEntry')->name('entries.update');
            Route::delete('/entries/{entry}', 'destroyEntry')->name('entries.destroy');
            Route::post('/import/preview', 'importPreview')->name('import.preview');
            Route::post('/import', 'import')->name('import');
            Route::post('/toggle-active', 'toggleActive')->name('toggle-active');
        });
        Route::post('/publish', 'publish')->name('publish')->middleware('has_access:module.price-lists.publish');
        Route::post('/duplicate', 'duplicate')->name('duplicate')->middleware('has_access:module.price-lists.create');
    });

    $crud('material-suggestions', MaterialSuggestionController::class, 'material-suggestions', 'materialSuggestion', ['index']);
    Route::controller(MaterialSuggestionController::class)->prefix('material-suggestions')->name('material-suggestions.')->group(function () {
        Route::get('/{materialSuggestion}', 'show')->name('show')->middleware('has_access:module.material-suggestions.index');
        Route::middleware('has_access:module.material-suggestions.edit')->group(function () {
            Route::post('/{materialSuggestion}/approve', 'approve')->name('approve');
            Route::post('/{materialSuggestion}/reject', 'reject')->name('reject');
            Route::post('/{materialSuggestion}/withdraw', 'withdraw')->name('withdraw');
        });
    });

    // System
    $crud('users', UserController::class, 'users', 'user');
    Route::controller(UserController::class)->prefix('users')->name('users.')->group(function () {
        Route::post('/{user}/assign-package', 'assignPackage')->name('assign-package')->middleware('has_access:module.packages.assign');
        Route::post('/{user}/toggle-active', 'toggleActive')->name('toggle-active')->middleware('has_access:module.users.edit');
    });
    $crud('roles', RoleController::class, 'roles', 'role');
    Route::controller(LogActivityController::class)->prefix('log-activity')->name('log-activity.')
        ->middleware('has_access:module.log-activity.index')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/table', 'table')->name('table');
            Route::get('/{activityLog}', 'detail')->name('detail');
        });
    Route::controller(AppVersionController::class)->prefix('app-version')->name('app-version.')->group(function () {
        Route::get('/', 'index')->name('index')->middleware('has_access:module.app-version.index');
        Route::put('/', 'update')->name('update')->middleware('has_access:module.app-version.edit');
    });
    Route::controller(WhatsappSettingController::class)->prefix('whatsapp-settings')->name('whatsapp-settings.')->group(function () {
        Route::get('/', 'index')->name('index')->middleware('has_access:module.whatsapp-settings.index');
        Route::put('/', 'update')->name('update')->middleware('has_access:module.whatsapp-settings.edit');
        Route::post('/test-email', 'testEmail')->name('test-email')->middleware('has_access:module.whatsapp-settings.edit');
    });
});
