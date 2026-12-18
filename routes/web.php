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
use App\Http\Controllers\Hr\EmployeeController;
use App\Http\Controllers\Hr\HolidayController;
use App\Http\Controllers\Hr\HomeController as HrHomeController;
use App\Http\Controllers\Hr\LeaveController;
use App\Http\Controllers\Hr\PayrollController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Projects\BillingController;
use App\Http\Controllers\Projects\HomeController as ProjectsHomeController;
use App\Http\Controllers\Projects\HoursReportController;
use App\Http\Controllers\Projects\ProjectController;
use App\Http\Controllers\Projects\TimesheetController;
use App\Http\Controllers\Purchases\BillController;
use App\Http\Controllers\Purchases\ExpenseController;
use App\Http\Controllers\Purchases\HomeController as PurchasesHomeController;
use App\Http\Controllers\Purchases\OrderController;
use App\Http\Controllers\Purchases\PayablesController;
use App\Http\Controllers\Purchases\PaymentController as SupplierPaymentController;
use App\Http\Controllers\Purchases\SupplierController;
use App\Http\Controllers\Sales\CreditNoteController;
use App\Http\Controllers\Sales\CustomerController;
use App\Http\Controllers\Sales\InvoiceController;
use App\Http\Controllers\Sales\OverviewController as SalesOverviewController;
use App\Http\Controllers\Sales\PaymentController;
use App\Http\Controllers\Sales\QuotationController;
use App\Http\Controllers\Sales\ReceivablesController;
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

    Route::prefix('projects')->name('projects.')->group(function () {
        Route::get('/', ProjectsHomeController::class)->name('home');

        Route::middleware('permission:timesheets.submit')->group(function () {
            Route::get('timesheet', [TimesheetController::class, 'mine'])->name('timesheet');
            Route::put('timesheet', [TimesheetController::class, 'save'])->name('timesheet.save');
            Route::post('timesheets/{timesheet}/recall', [TimesheetController::class, 'recall'])->name('timesheets.recall');
        });
        Route::get('timesheets/{timesheet}', [TimesheetController::class, 'show'])->name('timesheets.show');

        Route::middleware('permission:timesheets.approve')->group(function () {
            Route::get('approvals', [TimesheetController::class, 'approvals'])->name('approvals');
            Route::post('timesheets/{timesheet}/approve', [TimesheetController::class, 'approve'])->name('timesheets.approve');
            Route::post('timesheets/{timesheet}/reject', [TimesheetController::class, 'reject'])->name('timesheets.reject');
            Route::post('timesheets/{timesheet}/unapprove', [TimesheetController::class, 'unapprove'])->name('timesheets.unapprove');
        });

        Route::middleware('permission:projects.manage')->group(function () {
            Route::get('new', [ProjectController::class, 'create'])->name('create');
            Route::post('list', [ProjectController::class, 'store'])->name('store');
            Route::get('{project}/edit', [ProjectController::class, 'edit'])->whereNumber('project')->name('edit');
            Route::put('{project}', [ProjectController::class, 'update'])->whereNumber('project')->name('update');
            Route::post('{project}/tasks', [ProjectController::class, 'storeTask'])->whereNumber('project')->name('tasks.store');
            Route::post('{project}/tasks/{task}/toggle', [ProjectController::class, 'toggleTask'])->whereNumber('project')->name('tasks.toggle');
            Route::middleware('permission:invoices.create')->group(function () {
                Route::get('{project}/bill', [BillingController::class, 'create'])->whereNumber('project')->name('bill');
                Route::post('{project}/bill', [BillingController::class, 'store'])->whereNumber('project')->name('bill.store');
            });
        });

        Route::middleware('permission:projects.view')->group(function () {
            Route::get('list', [ProjectController::class, 'index'])->name('index');
            Route::get('hours', HoursReportController::class)->name('hours');
            Route::get('{project}', [ProjectController::class, 'show'])->whereNumber('project')->name('show');
        });
    });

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

    Route::prefix('sales')->name('sales.')->group(function () {
        Route::middleware('permission:customers.manage')->group(function () {
            Route::get('customers/create', [CustomerController::class, 'create'])->name('customers.create');
            Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');
            Route::get('customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
            Route::put('customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
        });

        Route::middleware('permission:invoices.create')->group(function () {
            foreach (['invoices' => InvoiceController::class, 'quotations' => QuotationController::class] as $path => $controller) {
                Route::get("$path/create", [$controller, 'create'])->name("$path.create");
                Route::post($path, [$controller, 'store'])->name("$path.store");
                Route::get("$path/{document}/edit", [$controller, 'edit'])->name("$path.edit");
                Route::put("$path/{document}", [$controller, 'update'])->name("$path.update");
                Route::delete("$path/{document}", [$controller, 'destroy'])->name("$path.destroy");
            }
            Route::post('invoices/{document}/issue', [InvoiceController::class, 'issue'])->name('invoices.issue');
            Route::post('invoices/{document}/sent', [InvoiceController::class, 'markSent'])->name('invoices.sent');
            Route::post('quotations/{document}/status', [QuotationController::class, 'status'])->name('quotations.status');
            Route::post('quotations/{document}/convert', [QuotationController::class, 'convert'])->name('quotations.convert');
        });

        Route::middleware('permission:invoices.void')->group(function () {
            Route::post('invoices/{document}/void', [InvoiceController::class, 'void'])->name('invoices.void');
            Route::get('invoices/{document}/credit', [InvoiceController::class, 'creditForm'])->name('invoices.credit');
            Route::post('invoices/{document}/credit', [InvoiceController::class, 'credit'])->name('invoices.credit.store');
        });

        Route::middleware('permission:payments.receive')->group(function () {
            Route::get('payments/create', [PaymentController::class, 'create'])->name('payments.create');
            Route::post('payments', [PaymentController::class, 'store'])->name('payments.store');
            Route::post('payments/{payment}/reverse', [PaymentController::class, 'reverse'])->name('payments.reverse');
        });

        // After the fixed paths above, so "create" isn't read as an id.
        Route::middleware('permission:invoices.view')->group(function () {
            Route::get('/', SalesOverviewController::class)->name('overview');
            Route::get('receivables', ReceivablesController::class)->name('receivables');
            Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
            Route::get('customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
            foreach (['invoices' => InvoiceController::class, 'quotations' => QuotationController::class, 'credit-notes' => CreditNoteController::class] as $path => $controller) {
                Route::get($path, [$controller, 'index'])->name("$path.index");
                Route::get("$path/{document}", [$controller, 'show'])->name("$path.show");
                Route::get("$path/{document}/print", [$controller, 'print'])->name("$path.print");
            }
            Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
            Route::get('payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
        });
    });

    Route::prefix('purchases')->name('purchases.')->group(function () {
        Route::get('/', PurchasesHomeController::class)->name('home');

        // Expense claims: everyone with expenses.submit keeps their own.
        Route::middleware('permission:expenses.submit')->group(function () {
            Route::get('expenses', [ExpenseController::class, 'mine'])->name('expenses.mine');
            Route::get('expenses/new', [ExpenseController::class, 'create'])->name('expenses.create');
            Route::post('expenses', [ExpenseController::class, 'store'])->name('expenses.store');
            Route::get('expenses/{claim}/edit', [ExpenseController::class, 'edit'])->whereNumber('claim')->name('expenses.edit');
            Route::put('expenses/{claim}', [ExpenseController::class, 'update'])->whereNumber('claim')->name('expenses.update');
            Route::delete('expenses/{claim}', [ExpenseController::class, 'destroy'])->whereNumber('claim')->name('expenses.destroy');
            Route::post('expenses/{claim}/submit', [ExpenseController::class, 'submit'])->whereNumber('claim')->name('expenses.submit');
            Route::post('expenses/{claim}/recall', [ExpenseController::class, 'recall'])->whereNumber('claim')->name('expenses.recall');
        });
        Route::middleware('permission:expenses.approve')->group(function () {
            Route::get('expenses/approvals', [ExpenseController::class, 'approvals'])->name('expenses.approvals');
            Route::post('expenses/{claim}/approve', [ExpenseController::class, 'approve'])->whereNumber('claim')->name('expenses.approve');
            Route::post('expenses/{claim}/reject', [ExpenseController::class, 'reject'])->whereNumber('claim')->name('expenses.reject');
        });
        Route::middleware('permission:payments.make')->group(function () {
            Route::get('expenses/to-pay', [ExpenseController::class, 'toPay'])->name('expenses.to-pay');
            Route::post('expenses/pay', [ExpenseController::class, 'pay'])->name('expenses.pay');
        });
        // Owner, approvers and Finance; checked in the controller.
        Route::get('expenses/{claim}', [ExpenseController::class, 'show'])->whereNumber('claim')->name('expenses.show');
        Route::get('expenses/{claim}/receipts/{line}', [ExpenseController::class, 'receipt'])->whereNumber(['claim', 'line'])->name('expenses.receipt');

        Route::middleware('permission:purchases.create')->group(function () {
            Route::get('suppliers/create', [SupplierController::class, 'create'])->name('suppliers.create');
            Route::post('suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
            Route::get('suppliers/{supplier}/edit', [SupplierController::class, 'edit'])->name('suppliers.edit');
            Route::put('suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
            foreach (['orders' => OrderController::class, 'bills' => BillController::class] as $path => $controller) {
                Route::get("$path/create", [$controller, 'create'])->name("$path.create");
                Route::post($path, [$controller, 'store'])->name("$path.store");
                Route::get("$path/{document}/edit", [$controller, 'edit'])->name("$path.edit");
                Route::put("$path/{document}", [$controller, 'update'])->name("$path.update");
                Route::delete("$path/{document}", [$controller, 'destroy'])->name("$path.destroy");
            }
            Route::post('orders/{document}/submit', [OrderController::class, 'submit'])->name('orders.submit');
            Route::post('orders/{document}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
            Route::post('orders/{document}/bill', [OrderController::class, 'makeBill'])->name('orders.bill');
            Route::post('bills/{document}/post', [BillController::class, 'post'])->name('bills.post');
            Route::post('bills/{document}/void', [BillController::class, 'void'])->name('bills.void');
        });

        Route::middleware('permission:purchases.approve')->group(function () {
            Route::get('orders/approvals', [OrderController::class, 'approvals'])->name('orders.approvals');
            Route::post('orders/{document}/approve', [OrderController::class, 'approve'])->name('orders.approve');
            Route::post('orders/{document}/reject', [OrderController::class, 'reject'])->name('orders.reject');
        });

        Route::middleware('permission:payments.make')->group(function () {
            Route::get('payments/create', [SupplierPaymentController::class, 'create'])->name('payments.create');
            Route::post('payments', [SupplierPaymentController::class, 'store'])->name('payments.store');
            Route::post('payments/{payment}/reverse', [SupplierPaymentController::class, 'reverse'])->name('payments.reverse');
        });

        // After the fixed paths above, so "create" isn't read as an id.
        Route::middleware('permission:purchases.view')->group(function () {
            Route::get('payables', PayablesController::class)->name('payables');
            Route::get('suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
            Route::get('suppliers/{supplier}', [SupplierController::class, 'show'])->name('suppliers.show');
            foreach (['orders' => OrderController::class, 'bills' => BillController::class] as $path => $controller) {
                Route::get($path, [$controller, 'index'])->name("$path.index");
                Route::get("$path/{document}", [$controller, 'show'])->whereNumber('document')->name("$path.show");
            }
            Route::get('payments', [SupplierPaymentController::class, 'index'])->name('payments.index');
            Route::get('payments/{payment}', [SupplierPaymentController::class, 'show'])->name('payments.show');
        });
    });

    Route::prefix('hr')->name('hr.')->group(function () {
        Route::get('/', HrHomeController::class)->name('home');

        // Own leave and payslips.
        Route::middleware('permission:leave.request')->group(function () {
            Route::get('leave', [LeaveController::class, 'mine'])->name('leave.mine');
            Route::post('leave', [LeaveController::class, 'store'])->name('leave.store');
        });
        Route::post('leave/{leave}/cancel', [LeaveController::class, 'cancel'])->name('leave.cancel');
        Route::get('payslips', [PayrollController::class, 'mine'])->name('payslips.mine');
        Route::get('payroll/{run}/payslips/{line}', [PayrollController::class, 'payslip'])->whereNumber(['run', 'line'])->name('payslips.show');

        Route::middleware('permission:leave.approve')->group(function () {
            Route::get('leave/approvals', [LeaveController::class, 'approvals'])->name('leave.approvals');
            Route::post('leave/{leave}/approve', [LeaveController::class, 'approve'])->name('leave.approve');
            Route::post('leave/{leave}/reject', [LeaveController::class, 'reject'])->name('leave.reject');
        });

        Route::get('holidays', [HolidayController::class, 'index'])->middleware('permission:leave.request|hr.view')->name('holidays.index');
        Route::middleware('permission:hr.manage')->group(function () {
            Route::post('holidays', [HolidayController::class, 'store'])->name('holidays.store');
            Route::delete('holidays/{holiday}', [HolidayController::class, 'destroy'])->name('holidays.destroy');
            Route::get('staff/create', [EmployeeController::class, 'create'])->name('staff.create');
            Route::post('staff', [EmployeeController::class, 'store'])->name('staff.store');
            Route::get('staff/{employee}/edit', [EmployeeController::class, 'edit'])->name('staff.edit');
            Route::put('staff/{employee}', [EmployeeController::class, 'update'])->name('staff.update');
            Route::post('staff/{employee}/leave', [LeaveController::class, 'record'])->name('staff.leave');
        });
        Route::middleware('permission:hr.view')->group(function () {
            Route::get('staff', [EmployeeController::class, 'index'])->name('staff.index');
            Route::get('staff/{employee}', [EmployeeController::class, 'show'])->name('staff.show');
        });

        Route::middleware('permission:payroll.run')->group(function () {
            Route::post('payroll', [PayrollController::class, 'store'])->name('payroll.store');
            Route::post('payroll/{run}/refresh', [PayrollController::class, 'refresh'])->name('payroll.refresh');
            Route::get('payroll/{run}/lines/{line}/edit', [PayrollController::class, 'editLine'])->name('payroll.lines.edit');
            Route::put('payroll/{run}/lines/{line}', [PayrollController::class, 'updateLine'])->name('payroll.lines.update');
            Route::delete('payroll/{run}', [PayrollController::class, 'destroy'])->name('payroll.destroy');
        });
        Route::middleware('permission:payroll.approve')->group(function () {
            Route::post('payroll/{run}/approve', [PayrollController::class, 'approve'])->name('payroll.approve');
            Route::post('payroll/{run}/reopen', [PayrollController::class, 'reopen'])->name('payroll.reopen');
        });
        Route::post('payroll/{run}/pay', [PayrollController::class, 'pay'])->middleware('permission:payments.make')->name('payroll.pay');
        Route::middleware('permission:payroll.run|payroll.approve|payments.make')->group(function () {
            Route::get('payroll', [PayrollController::class, 'index'])->name('payroll.index');
            Route::get('payroll/{run}', [PayrollController::class, 'show'])->whereNumber('run')->name('payroll.show');
            Route::get('payroll/{run}/wps', [PayrollController::class, 'sif'])->whereNumber('run')->name('payroll.sif');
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
