# Allos

The public website of Allos Company Limited and its internal office system, in one Laravel and React application.

- **Website** (`/`): Home, About, Services, Solutions, Industries, Projects, Technologies, Careers, Insights and Contact.
- **Office** (`/office`, staff only): see [What the office does](#what-the-office-does).
- **Website content** is edited in the office: articles, projects and job adverts.

## What you need

PHP 8.3, Composer, Node 20.19 or later, pnpm, and XAMPP installed in `/opt/lampp`.

## First run

```bash
cp .env.example .env
scripts/db.sh start        # MariaDB from XAMPP, on port 3307
composer run setup
php artisan db:seed        # roles, website projects and, locally, sample data
composer run dev           # http://localhost:8000
```

After that, start the project with `scripts/db.sh start` and `composer run dev`. Stop the database with `scripts/db.sh stop`.

### Sample accounts

All use the password `password`. They are created only when `APP_ENV=local`.

| Email | Role |
| --- | --- |
| `admin@allos.test` | Admin |
| `manager@allos.test` | Manager |
| `hr@allos.test` | HR |
| `finance@allos.test` | Finance |
| `staff@allos.test` | Staff |

## What the office does

| Module | Contents |
| --- | --- |
| Chat | Channels, direct messages, threads, mentions and groups (`@developers`, `@here`), formatting, any emoji, files by paste or drop, drafts, messages sent later, saved messages and reminders, status and do not disturb, search with filters, `/task`, voice and video calls with screen sharing, messages from other apps (GitHub or any webhook), notifications on phones and computers, installable as an app |
| Projects | Tasks to tick off from My tasks, the board or the list, a line on every project that says whether the work moves, is behind or stands still, progress of each person, board, list, timeline, sprints, subtasks, dependencies, risks, budget, time tracking, workload, templates |
| Employees | Employee files, contracts to sign, performance reviews, joining and leaving lists, departments, invitations, import from CSV |
| Attendance | Signed check-in and check-out, shifts, public holidays, corrections, signed monthly timesheets |
| Leave and overtime | Requests, approval, balances, days carried over |
| Payroll | Grades, allowances and deductions, salary planning, loans, monthly runs with approval, payslips, PAYE, NSSF, HESLB, SDL and WCF |
| Sales | Leads with a board and follow-ups, quotations that clients accept online, price list, targets, sales report, clients |
| Finance | Bank, cash and mobile money accounts with a bank check, expenses, purchases, supplier bills with approval, invoices, credit notes and refunds, recurring invoices and bills, client statements, who owes by age, budgets, income and spending with VAT and withholding tax, closing the books |
| Recruitment | Vacancies on the website, candidates on a board, interviews with rooms and calendars, scorecards that stay hidden until everybody has given theirs, job offers with approval and online signature, hiring into the employee file and payroll, report |
| Clients | Leads with value and next contact, clients, contacts |
| Office | Documents with versions and signatures, assets, stock, maintenance, audits, calendar, meetings, visitors, reports |

Roles are Admin, Director, Manager, HR, Finance and Staff. `config/office.php` lists what each may do. After changing it, run `php artisan db:seed --class=OfficeSeeder --force`.

### Payroll rules

- Whoever prepares a payroll or a salary cannot approve it, and nobody can change their own pay. At least two people are needed.
- Rates are under **Payroll → Tax and rates**. Check them against the current TRA, NSSF, HESLB and WCF rules before the first real payroll.

## Going live

1. Back up: `scripts/db.sh backup`. Backups are saved in `storage/backups`. Copy them to another machine and repeat this regularly: nothing makes backups by itself.
2. `php artisan office:go-live "Full Name" name@example.com` deletes all sample accounts and records and creates the first administrator. It refuses to run when real accounts exist.
3. Fill in **Settings**: company details, email server, bank details and social links.
4. Invite employees one by one, or many from a CSV file. Enter pay details, also possible from CSV.
5. Serve the site over https. Calls, device notifications and installing the office as an app do not work without it. Calls go straight between browsers and use a public STUN server (`STUN_URL`). For people behind strict office or phone networks, run a TURN server (for example coturn) and set `TURN_URL`, `TURN_USERNAME` and `TURN_PASSWORD`.
6. Keep the queue (`php artisan queue:work`), Reverb (`php artisan reverb:start`) and the scheduler (`php artisan schedule:work`, or cron) running. The scheduler sends the reminders and planned chat messages and makes the invoices and bills that repeat.

## Real accounts

There is no public registration. Create the first administrator from the command line, then invite everyone else from **Employees → Invite**:

```bash
php artisan office:admin "Full Name" name@example.com
```

Invitations are sent by email. With `MAIL_MAILER=log`, the default, they are written to `storage/logs/laravel.log` instead. Enter the email server under **Settings** to send real email.

## Database

`scripts/db.sh` runs its own copy of XAMPP's MariaDB, with its data in `storage/mariadb`, so it does not touch other databases. To use XAMPP's main MySQL and phpMyAdmin instead, start it, create a database called `allos`, set `DB_HOST`, `DB_PORT=3306`, `DB_USERNAME` and `DB_PASSWORD` in `.env`, clear `DB_SOCKET` if it is set, and run `php artisan migrate`.

## Checks

```bash
php artisan test           # uses the allos_test database
pnpm types:check
pnpm lint
pnpm build
```

## Where things are

| Path | Contents |
| --- | --- |
| `routes/web.php`, `routes/office.php` | Website and office routes |
| `routes/channels.php` | Who may listen to live updates |
| `config/office.php` | Roles, permissions, currencies, upload limit |
| `app/Http/Controllers/{Site,Office}` | Controllers |
| `resources/js/pages/{site,office}` | Pages |
| `resources/js/data/site.ts` | Website text, technologies, contact details and social links |
| `resources/js/components/icon.tsx` | Every icon used in the project |
| `docs/design` | The original Home page design |
