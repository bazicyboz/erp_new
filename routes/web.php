<?php

use App\Http\Controllers\Accounting\AccountController;
use App\Http\Controllers\Accounting\JournalEntryController;
use App\Http\Controllers\Accounting\OverviewController;
use App\Http\Controllers\Accounting\ReportController;
use App\Http\Controllers\Accounting\SettingsController;
use App\Http\Controllers\Accounting\VatReturnController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\NumberSeriesController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:20,1');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/modules/{module}', ModuleController::class)->name('modules.show');

    Route::get('/account', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/account/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    Route::prefix('accounting')->name('accounting.')->group(function () {
        Route::middleware('permission:accounting.view')->group(function () {
            Route::get('/', OverviewController::class)->name('overview');
            Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
            Route::get('journals', [JournalEntryController::class, 'index'])->name('journals.index');
            Route::get('reports/trial-balance', [ReportController::class, 'trialBalance'])->name('reports.trial-balance');
            Route::get('reports/profit-and-loss', [ReportController::class, 'profitAndLoss'])->name('reports.profit-and-loss');
            Route::get('reports/balance-sheet', [ReportController::class, 'balanceSheet'])->name('reports.balance-sheet');
            Route::get('vat', [VatReturnController::class, 'index'])->name('vat.index');
            Route::get('vat/export', [VatReturnController::class, 'export'])->name('vat.export');
            Route::get('settings', [SettingsController::class, 'edit'])->name('settings');
        });

        Route::middleware('permission:accounting.post')->group(function () {
            Route::get('accounts/create', [AccountController::class, 'create'])->name('accounts.create');
            Route::post('accounts', [AccountController::class, 'store'])->name('accounts.store');
            Route::get('accounts/{account}/edit', [AccountController::class, 'edit'])->name('accounts.edit');
            Route::put('accounts/{account}', [AccountController::class, 'update'])->name('accounts.update');
            Route::get('journals/create', [JournalEntryController::class, 'create'])->name('journals.create');
            Route::post('journals', [JournalEntryController::class, 'store'])->name('journals.store');
            Route::get('journals/{journal}/edit', [JournalEntryController::class, 'edit'])->name('journals.edit');
            Route::put('journals/{journal}', [JournalEntryController::class, 'update'])->name('journals.update');
            Route::delete('journals/{journal}', [JournalEntryController::class, 'destroy'])->name('journals.destroy');
            Route::post('journals/{journal}/post', [JournalEntryController::class, 'post'])->name('journals.post');
            Route::post('journals/{journal}/reverse', [JournalEntryController::class, 'reverse'])->name('journals.reverse');
        });

        Route::middleware('permission:vat.file')->group(function () {
            Route::post('vat', [VatReturnController::class, 'store'])->name('vat.store');
            Route::put('settings/lock', [SettingsController::class, 'lock'])->name('settings.lock');
        });

        // After the fixed paths above, so "create" isn't read as an id.
        Route::middleware('permission:accounting.view')->group(function () {
            Route::get('accounts/{account}', [AccountController::class, 'show'])->name('accounts.show');
            Route::get('journals/{journal}', [JournalEntryController::class, 'show'])->name('journals.show');
        });
    });

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('users', [UserController::class, 'index'])->middleware('permission:users.view')->name('users.index');
        Route::middleware('permission:users.manage')->group(function () {
            Route::get('users/create', [UserController::class, 'create'])->name('users.create');
            Route::post('users', [UserController::class, 'store'])->name('users.store');
            Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
            Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
        });

        Route::get('roles', [RoleController::class, 'index'])->middleware('permission:roles.view')->name('roles.index');
        Route::middleware('permission:roles.manage')->group(function () {
            Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
            Route::get('roles/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit');
            Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
            Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
        });

        Route::get('company', [CompanyController::class, 'edit'])->middleware('permission:company.view')->name('company.edit');
        Route::put('company', [CompanyController::class, 'update'])->middleware('permission:company.manage')->name('company.update');

        Route::get('departments', [DepartmentController::class, 'index'])->middleware('permission:users.view')->name('departments.index');
        Route::middleware('permission:users.manage')->group(function () {
            Route::post('departments', [DepartmentController::class, 'store'])->name('departments.store');
            Route::put('departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');
            Route::delete('departments/{department}', [DepartmentController::class, 'destroy'])->name('departments.destroy');
        });

        Route::get('numbering', [NumberSeriesController::class, 'index'])->middleware('permission:company.view')->name('series.index');
        Route::put('numbering', [NumberSeriesController::class, 'update'])->middleware('permission:company.manage')->name('series.update');

        Route::get('audit', AuditLogController::class)->middleware('permission:audit.view')->name('audit.index');
    });
});
