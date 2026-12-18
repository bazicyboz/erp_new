<?php

/*
| ERP-wide settings: emirates, modules, permissions and the default roles.
| Roles and permissions are synced into the database by RolesAndPermissionsSeeder,
| so changes here take effect after `php artisan db:seed --class=RolesAndPermissionsSeeder`.
*/

return [

    'emirates' => [
        'Abu Dhabi', 'Dubai', 'Sharjah', 'Ajman', 'Umm Al Quwain', 'Ras Al Khaimah', 'Fujairah',
    ],

    // Modules in build order. "phase" matches the build plan doc.
    'modules' => [
        'projects' => ['label' => 'Projects & timesheets', 'phase' => 4, 'route' => 'projects.home', 'summary' => 'Projects, tasks, weekly timesheets with approval, billable hours and project profit.'],
        'sales' => ['label' => 'Sales & invoices', 'phase' => 3, 'route' => 'sales.overview', 'summary' => 'Customers, quotations, VAT invoices with QR-ready layout, credit notes and receivables.'],
        'purchases' => ['label' => 'Purchases & expenses', 'phase' => 5, 'route' => 'purchases.home', 'summary' => 'Suppliers, purchase orders with an approval limit, supplier bills with reverse-charge VAT, payments and staff expense claims.'],
        'accounting' => ['label' => 'Accounting & VAT', 'phase' => 2, 'route' => 'accounting.overview', 'summary' => 'Chart of accounts, journals, bank accounts, P&L and balance sheet, VAT 201 return by emirate.'],
        'hr' => ['label' => 'HR & payroll', 'phase' => 6, 'route' => 'hr.home', 'summary' => 'Staff records, UAE leave rules, monthly payroll, WPS SIF file and end-of-service gratuity.'],
    ],

    // Permission groups shown on the roles screen.
    'permissions' => [
        'Administration' => [
            'users.view' => 'See users',
            'users.manage' => 'Add and change users',
            'roles.view' => 'See roles',
            'roles.manage' => 'Change roles and permissions',
            'company.view' => 'See company settings',
            'company.manage' => 'Change company settings and numbering',
            'audit.view' => 'See the audit log',
        ],
        'Projects & timesheets' => [
            'projects.view' => 'See projects, their profit and the hours report',
            'projects.manage' => 'Create and change projects, and bill approved hours',
            'timesheets.submit' => 'Fill in own timesheet',
            'timesheets.approve' => 'Approve timesheets',
        ],
        'Sales & invoices' => [
            'customers.manage' => 'Add and change customers',
            'invoices.view' => 'See customers, quotations and invoices',
            'invoices.create' => 'Create quotations, and create and issue invoices',
            'invoices.void' => 'Void invoices and issue credit notes',
            'payments.receive' => 'Record customer payments',
        ],
        'Purchases & expenses' => [
            'purchases.view' => 'See purchases',
            'purchases.create' => 'Raise purchase orders and bills',
            'purchases.approve' => 'Approve purchase orders above the approval limit',
            'payments.make' => 'Pay suppliers and expense claims',
            'expenses.submit' => 'Submit own expense claims',
            'expenses.approve' => 'Approve expense claims',
        ],
        'Accounting & VAT' => [
            'accounting.view' => 'See accounts and reports',
            'accounting.post' => 'Post journal entries and change accounts',
            'vat.file' => 'File VAT returns and lock the books',
        ],
        'HR & payroll' => [
            'hr.view' => 'See staff records',
            'hr.manage' => 'Change staff records',
            'leave.request' => 'Request own leave',
            'leave.approve' => 'Approve leave',
            'payroll.run' => 'Prepare payroll',
            'payroll.approve' => 'Approve payroll',
        ],
    ],

    // Default roles. "*" means every permission. Director cannot be edited, so nobody can lock themselves out.
    'roles' => [
        'Director' => ['*'],
        'Finance' => [
            'users.view', 'company.view', 'audit.view',
            'projects.view', 'customers.manage', 'invoices.view', 'invoices.create', 'invoices.void', 'payments.receive',
            'purchases.view', 'purchases.create', 'payments.make', 'expenses.approve', 'expenses.submit',
            'accounting.view', 'accounting.post', 'vat.file',
            'payroll.approve', 'leave.request', 'timesheets.submit',
        ],
        'HR' => [
            'users.view', 'users.manage', 'company.view',
            'hr.view', 'hr.manage', 'leave.approve', 'leave.request', 'payroll.run',
            'expenses.submit', 'timesheets.submit',
        ],
        'Project Lead' => [
            'projects.view', 'projects.manage', 'timesheets.submit', 'timesheets.approve',
            'leave.approve', 'leave.request', 'expenses.approve', 'expenses.submit', 'invoices.view',
        ],
        'Sales' => [
            'customers.manage', 'invoices.view', 'invoices.create', 'projects.view',
            'timesheets.submit', 'leave.request', 'expenses.submit',
        ],
        'Staff' => [
            'timesheets.submit', 'leave.request', 'expenses.submit',
        ],
    ],

    'protected_role' => 'Director',

    'number_series' => [
        'sales_invoice' => ['label' => 'Sales invoice', 'prefix' => 'INV'],
        'customer_payment' => ['label' => 'Customer payment', 'prefix' => 'RCPT'],
        'credit_note' => ['label' => 'Credit note', 'prefix' => 'CN'],
        'quotation' => ['label' => 'Quotation', 'prefix' => 'QT'],
        'project' => ['label' => 'Project', 'prefix' => 'PRJ', 'include_year' => false, 'padding' => 4],
        'purchase_order' => ['label' => 'Purchase order', 'prefix' => 'PO'],
        'supplier_bill' => ['label' => 'Supplier bill', 'prefix' => 'BILL'],
        'supplier_payment' => ['label' => 'Supplier payment', 'prefix' => 'PV'],
        'expense_claim' => ['label' => 'Expense claim', 'prefix' => 'EXP'],
        'journal_entry' => ['label' => 'Journal entry', 'prefix' => 'JV'],
        'payroll_run' => ['label' => 'Payroll run', 'prefix' => 'PAY'],
        'employee' => ['label' => 'Employee code', 'prefix' => 'EMP', 'include_year' => false, 'padding' => 4],
    ],
];
