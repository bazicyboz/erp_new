# Company ERP

A Laravel 13 ERP for a 25-person technology company in the UAE, built to run on Hostinger shared hosting.

**Phase 1 (this code): core app.** Sign-in, users, six roles with a permission matrix, departments and managers,
company settings (TRN, emirate, MOHRE employer ID, WPS routing code), document numbering and an audit log.

**Next phases:** 2 Accounting & VAT, 3 Sales & invoices, 4 Projects & timesheets, 5 Purchases & expenses, 6 HR & payroll.
The modules show as "Phase N" in the menu until they are built. The full plan is in the "Company ERP on Laravel" doc.

## Stack

- PHP 8.4 (8.3 minimum), Laravel 13, MySQL on the server, SQLite for local work and tests
- Blade views with Tailwind CSS 4, built with Vite. **`public/build` is committed** because the server has no Node.
- spatie/laravel-permission for roles and permissions
- No Redis and no long-running workers: database queue, cache and sessions; cron runs the scheduler every minute

## Run it locally

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed            # roles, permissions, company record, numbering
php artisan db:seed --class=DemoSeeder  # optional sample people; every password is "password"
php artisan serve
```

Sign in as `admin@example.com` / `password` with the demo data. Run the tests with `php artisan test`.
After changing CSS or views, run `npm install && npm run build` and commit `public/build`.

## Deploy to Hostinger shared hosting

1. **hPanel > Advanced > PHP Configuration:** pick PHP 8.4.
2. **hPanel > Databases > MySQL Databases:** create a database and user, and note the names and password.
3. **Upload the code above `public_html`**, for example to `~/erp` (Git in hPanel, or `git clone` over SSH).
4. Point the web root at the app's `public` folder. Over SSH:
   ```bash
   mv ~/domains/YOURDOMAIN/public_html ~/domains/YOURDOMAIN/public_html.old
   ln -s ~/erp/public ~/domains/YOURDOMAIN/public_html
   ```
5. In `~/erp`, create `.env` from `.env.example` with `APP_ENV=production`, `APP_DEBUG=false`, your `APP_URL`,
   `DB_CONNECTION=mysql` and the database details. Then run:
   ```bash
   composer install --no-dev --optimize-autoloader
   php artisan key:generate
   php artisan migrate --force --seed
   php artisan erp:make-admin you@yourcompany.ae "Your Name"   # prints a one-time password
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```
6. **hPanel > Advanced > Cron Jobs:** every minute, run
   `cd ~/erp && php artisan schedule:run >> /dev/null 2>&1`
   This also works through queued jobs for up to 50 seconds each minute.
7. **hPanel > Security > SSL:** turn on the free certificate and force HTTPS.
8. Turn on hPanel backups, and add a nightly `mysqldump` cron if your plan has no daily backups.

### Updating later

```bash
cd ~/erp && git pull && composer install --no-dev --optimize-autoloader \
  && php artisan migrate --force && php artisan optimize
```

## Roles

| Role | Can do |
|---|---|
| Director | Everything. This role can't be edited, and the last active Director can't be removed. |
| Finance | Accounts, VAT, invoices, purchases, approves expenses and payroll |
| HR | Users and staff records, approves leave, prepares payroll |
| Project Lead | Projects, approves timesheets, leave and expenses for their team |
| Sales | Customers and invoices |
| Staff | Own timesheet, leave and expense claims |

Permissions live in `config/erp.php`. After adding new ones, run
`php artisan db:seed --class=RolesAndPermissionsSeeder --force`. Changes made on the Roles screen are kept.
