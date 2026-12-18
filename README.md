# Company ERP

A Laravel 13 ERP for a 25-person technology company in the UAE, built to run on Hostinger shared hosting.

**Phase 1: core app.** Sign-in, users, six roles with a permission matrix, departments and managers,
company settings (TRN, emirate, MOHRE employer ID, WPS routing code), document numbering and an audit log.

**Phase 2: Accounting & VAT.** UAE chart of accounts, journal entries with automatic VAT lines (5%, zero rated,
exempt, reverse charge), drafts and posting, reversals instead of edits, a lock date, profit & loss, balance sheet,
trial balance, account ledgers and the VAT 201 return by emirate with a CSV download.

**Phase 3: Sales & invoices.** Customers with TRN and place of supply, quotations that turn into invoices,
UAE tax invoices you can print or save as PDF, credit notes, customer payments set against invoices, a statement
per customer and an aged list of who owes what. Every invoice, credit note and payment posts to the books.

**Phase 4: Projects & timesheets.** Projects per customer (time and materials, fixed price or internal) with
tasks, team members and their own hourly rates, a weekly timesheet for everyone, approval by project leads,
approved hours billed onto a draft invoice in one step, profit per project from invoices less labour cost, and
an hours report by person and month.

**Phase 5: Purchases & expenses.** Suppliers, purchase orders with an approval limit, supplier bills with
standard and reverse-charge VAT, supplier payments, an aged list of who we owe, and staff expense claims with
receipt photos, approval and batch payment. Bills and approved claims can be set against a project, so its profit
counts them.

**Phase 6: HR & payroll.** Staff records linked to users, with pay, WPS bank details and visa and ID expiry
dates. Leave requests with approval by the manager or HR, balances under UAE Labour Law and public holidays.
Monthly payroll with extra pay, deductions, advance recovery and unpaid leave, approval by someone other than
the preparer, posting to the books, the WPS salary file (SIF), payslips, and end-of-service gratuity both as a
monthly provision and as a final settlement.

All six planned modules are built. The full plan is in the "Company ERP on Laravel" doc.

## Stack

- PHP 8.4 (8.3 minimum), Laravel 13, MySQL on the server, SQLite for local work and tests
- Blade views with Tailwind CSS 4, built with Vite. **`public/build` is committed** because the server has no Node.
- spatie/laravel-permission for roles and permissions
- No Redis and no long-running workers: database queue, cache and sessions; cron runs the scheduler every minute

## Run it locally

`.env.example` holds the live Hostinger settings. For your own computer, copy it and change five lines in `.env`:
`APP_ENV=local`, `APP_DEBUG=true`, `APP_URL=http://localhost:8000`, `DB_CONNECTION=sqlite` and `SESSION_SECURE_COOKIE=false`.

```bash
composer install
cp .env.example .env                  # then change the five lines above
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed            # roles, permissions, company, numbering, chart of accounts, VAT codes
php artisan db:seed --class=DemoSeeder  # optional sample people, customers, invoices and Oct to Dec 2026 entries; every password is "password"
php artisan serve
```

Sign in as `admin@example.com` / `password` with the demo data. Run the tests with `php artisan test`.
After changing CSS or views, run `npm install && npm run build` and commit `public/build`.

## Deploy to Hostinger shared hosting

The live address is **https://erp.gulfitinnovations.com**, a subdomain on the gulfitinnovations.com Hostinger plan.
The code sits outside the web folder, in `~/erp`, and only its `public` folder is served.

1. **hPanel > Domains > Subdomains:** create `erp` on gulfitinnovations.com if it isn't there yet.
2. **hPanel > Advanced > PHP Configuration:** pick PHP 8.4 for the subdomain.
3. **hPanel > Databases > MySQL Databases:** create a database and a user. Keep the names and password for step 6.
   They go only in `.env` on the server, never in this repository, which is public.
4. **Get the code** over SSH:
   ```bash
   cd ~ && git clone https://github.com/bazicyboz/erp_new.git erp
   ```
5. **Point the subdomain at `~/erp/public`.** First find the subdomain's web folder:
   ```bash
   ls -d ~/domains/erp.gulfitinnovations.com/public_html ~/domains/gulfitinnovations.com/public_html/erp 2>/dev/null
   ```
   Hostinger shows one of these two, depending on how the subdomain was made. Use the one it printed as `WEBROOT`:
   ```bash
   WEBROOT=~/domains/erp.gulfitinnovations.com/public_html   # or ~/domains/gulfitinnovations.com/public_html/erp
   mv "$WEBROOT" "$WEBROOT.old"                               # keeps Hostinger's placeholder page, just in case
   ln -s ~/erp/public "$WEBROOT"
   ```
6. **Settings:** `.env.example` already has the live address, production mode and MySQL on localhost.
   ```bash
   cd ~/erp && cp .env.example .env
   nano .env    # fill in DB_DATABASE, DB_USERNAME and DB_PASSWORD="..." (password in double quotes)
   chmod 600 .env
   ```
7. **Install and set up the database:**
   ```bash
   composer install --no-dev --optimize-autoloader
   php artisan key:generate
   php artisan migrate --force --seed
   php artisan erp:make-admin you@gulfitinnovations.com "Your Name"   # prints a one-time password
   php artisan optimize
   ```
8. **hPanel > Advanced > Cron Jobs:** every minute, run
   `cd ~/erp && php artisan schedule:run >> /dev/null 2>&1`
   This also works through queued jobs for up to 50 seconds each minute.
9. **hPanel > Security > SSL:** turn on the free certificate for erp.gulfitinnovations.com and force HTTPS.
   The app expects HTTPS: sign-in cookies are only sent over it.
10. Turn on hPanel backups, and add a nightly `mysqldump` cron if your plan has no daily backups.
11. **Company settings** in the app: legal name, TRN, emirate, and the bank details printed on invoices.

### Updating later

```bash
cd ~/erp && git pull && composer install --no-dev --optimize-autoloader \
  && php artisan migrate --force && php artisan db:seed --force && php artisan optimize
```

`db:seed` is safe to run again. It adds new permissions and document numbers (such as `PRJ` for projects, and
`PV` for supplier payments with the new `payments.make` permission for Finance), and never changes the chart of
accounts or roles you edited. The Phase 5 migration adds the account 2120 Staff expense claims payable if your
chart doesn't have one. The Phase 6 migration adds the payroll accounts (1150 Employee advances, 2110 Salaries
payable, 2300 End-of-service gratuity provision, 6010 Salaries, 6020 Allowances, 6030 Gratuity expense) the same way,
or marks your own accounts with those codes for payroll.

After the Phase 6 update, before the first payroll:

1. Under Company settings, fill in the WPS employer ID (MOHRE establishment number) and the company's bank routing
   code, and choose how leave days are counted.
2. Under HR & payroll, Staff, add a record for each person. For people who joined before the app, set the opening
   leave balance and the date it was counted on, so the app doesn't count their leave from their joining date.
3. Add the year's public holidays under Holidays.
4. The first approved payroll books the gratuity provision for everyone's service so far in one go. That is
   expected. Check the amount with your accountant before you approve.
5. Send the first WPS file to your bank as a test before you rely on it. Banks differ a little in what they accept.

Expense claim receipts are kept in `storage/app/private/receipts`, outside `public_html`, so only signed-in people
with the right permission can open them. Include that folder in your backups.

## How the books work

- Money is stored as whole fils (1 AED = 100 fils) in integer columns, never as decimals or floats.
- `App\Services\Ledger` is the only code that writes to the books. Every entry must balance, VAT lines are worked
  out from the VAT code on each line, and nothing can be posted on or before the lock date.
- A draft has no number and doesn't count anywhere. Posting gives it the next `JV` number. A posted entry is never
  edited or deleted: reversing it posts a mirror entry, so both stay on record.
- VAT codes: `S-SR` 5% sales (box 1, by emirate), `S-ZR` zero rated (box 4), `S-EX` exempt (box 5), `P-SR` 5% purchases
  (box 9), `P-RC` imported services with reverse charge (boxes 3 and 10, VAT posted both ways), and out-of-scope codes.
- The app doesn't file with the FTA. After submitting on EmaraTax, **Record as filed** keeps the figures, moves the
  VAT balances to 2210 VAT payable to FTA and locks the books to the end of the period.
- The chart of accounts is only seeded into an empty table, so the accountant's changes are never overwritten.

## How sales work

- A draft invoice has no number and isn't in the books. **Issue** gives it the next `INV` number and posts it:
  Accounts receivable is debited with the total, each line's income account is credited, and the VAT goes to
  2200 with the place of supply (the customer's emirate) for box 1 of the VAT return.
- Customers outside the UAE get zero-rated lines (`S-ZR`, box 4) unless you set another VAT code on the customer.
- An issued invoice is never edited. A **credit note** takes back some or all of its lines and lowers both what the
  customer owes and the VAT. An invoice with nothing paid or credited can be **voided**, which reverses its entry.
- A **payment** debits the bank account it went into and credits Accounts receivable. It's set against invoices,
  oldest first unless you choose. Reversing it (for a bounced cheque) reopens those invoices.
- Entries made by Sales can't be reversed from the Accounting screens, so the two always agree.
- Quotations don't touch the books. **Make an invoice** copies one into a draft invoice.
- Printed invoices say "Tax Invoice" and carry both TRNs, the date, the place of supply, and VAT per line.
  Use the browser's print dialog to save a PDF. FTA e-invoicing (due from July 2027) is a later phase.

## How projects and timesheets work

- Everyone fills in one timesheet per week, Monday to Sunday, in hours (`7.5`, `7,5` and `7:30` all work). A day
  can't go over 24 hours, and you can only book to planned or active projects you're on (or that have no team set).
- **Send for approval** locks the week. You can take it back until it's approved. A project lead or the Director
  approves it or sends it back with a note. Nobody approves their own week except the Director.
- Only approved hours count for cost, profit and billing. An approved week can be reopened until its hours are billed.
- **Bill hours** on a time and materials project puts approved, billable, unbilled hours up to a date onto a draft
  invoice, one line per task and rate. The rate is the person's rate on the project, or else the project's rate.
  Deleting that draft or voiding the invoice frees the hours to be billed again.
- Profit is invoices issued for the project (less credit notes, before VAT) minus approved hours times each
  person's cost per hour, set on their user record, minus posted supplier bills and approved expense claims
  set against the project (before VAT). Fixed-price projects also show how much of the contract is left.
- Hours don't post to the books. Labour cost already reaches them through payroll, so the project view is for
  management only.

## How purchases and expenses work

- **Purchase orders** don't touch the books. Sending one for approval approves it straight away when it's within
  the limit (AED 5,000 before VAT by default, set under Company settings). Larger orders wait for someone with
  approval rights, who approves or sends it back with a note. Nobody approves their own order except the Director.
  **Enter the bill** turns an approved order into a draft bill.
- **Bills** need the supplier's invoice number, and the same number can't be entered twice for one supplier.
  Posting debits each line's account, puts the VAT in VAT recoverable and credits Accounts payable for the total.
  A posted bill can't be edited. Void it (once any payment on it is reversed) and enter it again. Credit notes
  from suppliers aren't built yet: void and re-enter the bill, or post the credit in Accounting.
- **Reverse charge** (P-RC) is for services bought from abroad. The supplier is owed the net only, and the VAT goes
  on the return in box 3 and box 10, so it cancels out. Suppliers outside the UAE get P-RC on new lines by default,
  UAE suppliers with a TRN get 5%, and others get out of scope.
- **Payments** record money already paid from the bank. They don't send money. A payment is set against bills,
  the ones due first unless you split it yourself, and can be reversed if it bounced.
- **Expense claims**: each line is one receipt with the total paid. Lines with VAT need a receipt photo or PDF, and
  the VAT is worked out from the total. Approving a claim posts it to the books, owed to the person under Staff
  expense claims payable. Finance then ticks approved claims and records one payment for them all.

## How HR and payroll work

- **Staff records** sit next to the user account. Pay is basic salary plus housing, transport and other fixed
  allowances. Only HR and payroll see pay and bank details. Visa, Emirates ID and passport expiry dates show on
  the staff list when they're within 60 days. Document numbers aren't stored.
- **Leave**: staff ask on My leave, and their manager, their department's manager or HR approves. Nobody approves
  their own except the Director. Annual leave follows UAE Labour Law: none in the first 6 months, then 2 days a
  month, then the yearly allowance (30 days by default) from the first year on. Days are calendar days unless
  Company settings says working days, which skips weekends and holidays. A request can't take annual leave below
  zero, counting other requests still waiting. HR can also record leave that's already been approved, such as
  sick leave. Leave in a month whose payroll is approved can't be changed.
- **Payroll**: HR makes one run a month, and the app fills a line for everyone employed in that month. People who
  join or leave mid-month are paid for their days out of 30. Unpaid leave is taken off at monthly pay ÷ 30 a day.
  Extra pay and deductions need a note, and advances paid earlier are recovered as a deduction. **Refresh from
  staff records** picks up changes before approval.
- **Approval** is by Finance or the Director, never the person who prepared it, unless they're the Director.
  Approving posts one entry dated the last day of the month: salaries, allowances and extra pay as expenses, less
  deductions and advances recovered, owed to staff under Salaries payable. It also moves the gratuity provision to
  match what everyone is owed at that date. **Reopen** reverses the entry if it hasn't been paid.
- **Paying** records the bank payment, once the money has gone through WPS. It doesn't send money. **WPS file**
  makes the SIF for the bank. It holds people paid through WPS, and it won't make one until every one of them has
  a 14-digit personal number, a 9-digit routing code and a valid UAE IBAN.
- **Gratuity** is worked out on basic salary: 21 days a year for the first 5 years and 30 days a year after, pro
  rata, capped at 2 years' basic, with unpaid leave taken out of service. Nothing is paid under 1 year of service.
  When someone leaves, their last payroll adds their gratuity and pays out their unused annual leave at basic ÷ 30.
- **Payslips** open for staff under My payslips once the payroll is approved, and print to PDF from the browser.
- **Not automatic yet**: sick leave beyond 15 days at half pay or unpaid (add a deduction on the payroll line),
  a cap on leave carried over, and overtime. Check gratuity and final settlements with your accountant, as
  contracts can differ from the law's defaults.

## Roles

| Role | Can do |
|---|---|
| Director | Everything, including approving purchase orders above the limit. This role can't be edited, and the last active Director can't be removed. |
| Finance | Accounts, VAT, invoices, credit notes, customer payments, supplier bills and orders, pays suppliers and expense claims, approves expenses and payroll |
| HR | Users and staff records, approves leave, prepares payroll |
| Project Lead | Projects, tasks and teams, approves timesheets, leave and expense claims |
| Sales | Customers, quotations, and creating and issuing invoices |
| Staff | Own timesheet, leave and expense claims |

Permissions live in `config/erp.php`. After adding new ones, run
`php artisan db:seed --class=RolesAndPermissionsSeeder --force`. A new permission goes to the default roles that list
it, once, when it first appears. Other changes made on the Roles screen are kept.
