<?php

use App\Http\Controllers\Admin\AnalyticsEventController;
use App\Http\Controllers\Admin\AppConfigController;
use App\Http\Controllers\Admin\AppVersionController;
use App\Http\Controllers\Admin\ContentItemController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FeatureController;
use App\Http\Controllers\Admin\FeedbackController;
use App\Http\Controllers\Admin\InstallationController;
use App\Http\Controllers\Admin\LogActivityController;
use App\Http\Controllers\Admin\MobileUserController;
use App\Http\Controllers\Admin\PackageController;
use App\Http\Controllers\Admin\MaterialSuggestionController;
use App\Http\Controllers\Admin\PricebookEntryController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\ProjectController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SwitchRoleController;
use App\Http\Controllers\Admin\TransactionController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WhatsappSettingController;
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
    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])->name('password.email');
    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('reset-password', [NewPasswordController::class, 'store'])->name('password.update');
});

Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

/*
 * Public landing page; the admin panel lives under /backend.
 */
Route::get('/', [LandingController::class, 'index'])->name('landing');
Route::get('/privacy', [LegalController::class, 'privacy'])->name('privacy');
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

    /* No has_access on purpose: a role without permissions must still be able to switch away. */
    Route::post('switch-role', [SwitchRoleController::class, 'store'])->name('switch-role');

    // User & Device
    $crud('mobile-users', MobileUserController::class, 'mobile-users', 'user');
    Route::controller(MobileUserController::class)->prefix('mobile-users')->name('mobile-users.')->group(function () {
        Route::post('/{user}/assign-package', 'assignPackage')->name('assign-package')->middleware('has_access:module.packages.assign');
        Route::post('/{user}/toggle-active', 'toggleActive')->name('toggle-active')->middleware('has_access:module.mobile-users.edit');
    });
    $crud('installations', InstallationController::class, 'installations', 'installation', ['index', 'delete']);
    $crud('analytics-events', AnalyticsEventController::class, 'analytics-events', 'analyticsEvent', ['index']);

    // Monetization
    $crud('packages', PackageController::class, 'packages', 'package');
    Route::post('packages/run-expire', [PackageController::class, 'runExpire'])->name('packages.run-expire')
        ->middleware('has_access:module.packages.run-expire');
    $crud('features', FeatureController::class, 'features', 'feature');
    $crud('transactions', TransactionController::class, 'transactions', 'transaction', ['index']);

    // App Management
    $crud('app-configs', AppConfigController::class, 'app-configs', 'appConfig');
    Route::controller(AppConfigController::class)->prefix('app-configs')->name('app-configs.')
        ->middleware('has_access:module.app-configs.publish')->group(function () {
            Route::post('/{appConfig}/publish', 'publish')->name('publish');
            Route::post('/{appConfig}/rollback/{version}', 'rollback')->name('rollback');
        });
    $crud('content-items', ContentItemController::class, 'content-items', 'contentItem');
    $crud('feedback', FeedbackController::class, 'feedback', 'feedback', ['index', 'delete']);
    Route::controller(FeedbackController::class)->prefix('feedback')->name('feedback.')->group(function () {
        Route::get('/{feedback}', 'show')->name('show')->middleware('has_access:module.feedback.index');
        Route::put('/{feedback}/status', 'updateStatus')->name('status')->middleware('has_access:module.feedback.edit');
        Route::post('/{feedback}/toggle-hidden', 'toggleHidden')->name('toggle-hidden')->middleware('has_access:module.feedback.edit');
        Route::post('/{feedback}/reports/resolve', 'resolveReports')->name('reports.resolve')->middleware('has_access:module.feedback.edit');
        Route::post('/{feedback}/comments', 'storeComment')->name('comments.store')->middleware('has_access:module.feedback.edit');
        Route::post('/{feedback}/comments/{comment}/toggle-hidden', 'toggleCommentHidden')->name('comments.toggle-hidden')->middleware('has_access:module.feedback.edit');
    });

    // Master Data
    $crud('projects', ProjectController::class, 'projects', 'project', ['index', 'delete']);
    Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show')
        ->middleware('has_access:module.projects.index');
    $crud('pricebook', PricebookEntryController::class, 'pricebook', 'pricebookEntry');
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
