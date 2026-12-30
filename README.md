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
| `director@allos.test` | Director |

## What the office does

| Module | Contents |
| --- | --- |
| Chat | Channels, direct messages, threads, mentions and groups (`@developers`, `@here`), formatting, any emoji, files by paste or drop, drafts, messages sent later, saved messages and reminders, status and do not disturb, search with filters, `/task`, voice and video calls with screen sharing, messages from other apps (GitHub or any webhook), notifications on phones and computers, installable as an app |
| Projects | Tasks to tick off from My tasks, the board or the list, a line on every project that says whether the work moves, is behind or stands still, progress of each person, board, list, timeline, sprints, subtasks, dependencies, risks, budget, time tracking, workload, templates |
| Employees | Employee files, contracts to sign, performance reviews, joining and leaving lists, departments, accounts with a first password that its owner replaces, import from CSV |
| Access | Which modules open for each role or for one person, what they may do there, roles of your own, new first passwords, history of changes |
| Attendance | Signed check-in and check-out, shifts, public holidays, corrections, signed monthly timesheets |
| Leave and overtime | Requests, approval, balances, days carried over |
| Payroll | Grades, allowances and deductions, salary planning, loans, monthly runs with approval, payslips, PAYE, NSSF, HESLB, SDL and WCF |
| Sales (CRM) | Leads that become clients and deals, deals in pipelines of your own, contacts and one history for each client, follow-ups, tags, own fields, saved segments, import, duplicates put together, quotations that clients accept online, price list, targets, overview with a forecast, sales report. Emails to leads and clients with their answers, ready texts, rules that give new leads to somebody and score them, sequences that follow up until somebody answers, campaigns with figures and a link to unsubscribe |
| Contracts | Service, maintenance and retainer contracts and NDAs from templates, approval and signature by a director, a secret link where the client reads and signs, paper contracts with their scan, renewals with reminders 90, 30 and 7 days before the last day of notice, ending with a reason, recurring invoices from a contract. A lawyer should read the four templates before they are used |
| Support | Tickets from the form at `/support`, from the support mailbox and from staff, with a page for the client, internal notes with mentions, ready answers, promised times for each priority that count working hours only, warnings before and after a promise is missed, merging, tasks from tickets, time against the monthly hours of a contract, stars and a report |
| Purchases | Requests with approval, letters that ask suppliers for prices, offers next to each other, purchase orders that are signed, sent as PDF or email, revised, closed or cancelled, deliveries with accepted and rejected goods that fill up the stock, bills compared with the order and with what came, blocked suppliers, how well suppliers deliver, rules for the number of offers, a report and reminders about late deliveries |
| Finance | Bank, cash and mobile money accounts with a bank check, expenses, supplier bills with approval, invoices, credit notes and refunds, recurring invoices and bills, client statements, who owes by age, budgets, income and spending with VAT and withholding tax, closing the books |
| Recruitment | Vacancies on the website, candidates on a board, interviews with rooms and calendars, scorecards that stay hidden until everybody has given theirs, assessment by the department (results entered one by one or uploaded as a table, with a pass mark), job offers with approval and online signature, the employee created in one step with account, contract and salary, report |
| Reception | Front desk with guests expected and in the building, badges, walk-ins that are recognised by phone number, hosts who answer from their own screen, calls and messages, letters and parcels in and out, who is in, visitor book, emergency list |
| Clients | Leads with value and next contact, clients, contacts |
| Office | Documents with versions and signatures, assets, stock, maintenance, audits, calendar, reports |
| Approvals | One inbox for everything that waits for a decision, levels for each kind of request (manager, role or person, from an amount on, with or without signature), a colleague who decides while somebody is away, saved signatures that need the password, a code and seal on every signature, a public page and QR codes that show whether a signature is genuine and whether the content was changed |
| Meetings | Week plan, invitations answered with yes, maybe or no, a check of who is busy or on leave with times that suit everybody, a day board of all rooms, meetings that repeat, guests announced to the reception, attendance, minutes sent to everybody, action points with a due date or as a task of a project, files, calendar file |

Roles start as Admin, Director, Manager, HR, Finance, Receptionist and Staff. Administrators change them, add new ones and choose modules for one person on the page **Access**. `config/office.php` lists the modules and what a new installation starts with. Later changes to that file do not touch roles that exist already.

### From candidate to employee

1. HR plans interviews, and the interviewers give their points.
2. HR sends the candidates to a department. Its head, or somebody HR chooses, sees them under **Candidates to assess**.
3. The department enters the results, or uploads them as a table. The pass mark decides who passes.
4. HR presses **Create employee** on the page of a candidate who passed. The account is open at once and the first password is shown one time. There are no invitations.

### Support by email

1. Create a mailbox, such as `support@allos.co.tz`, and enter it under **Support → Settings**. Press **Test**.
2. Enter the outgoing mail server under **Settings**, or clients get no answers by email. Until then, staff copy the link of a ticket.
3. The scheduler reads the mailbox every minute (`office:support --mailbox`) and watches the promised times (`office:support`). Unread emails from the day it is turned on become tickets. An answer goes to its ticket only when it belongs to the thread **and** comes from somebody of that ticket.

### Payroll rules

- Whoever prepares a payroll or a salary cannot approve it, and nobody can change their own pay. At least two people are needed.
- Rates are under **Payroll → Tax and rates**. Check them against the current TRA, NSSF, HESLB and WCF rules before the first real payroll.

## Going live

1. Back up, and choose a second place for the copies under **System → Backups** (see [Backups](#backups)).
2. `php artisan office:go-live "Full Name" name@example.com` deletes all sample accounts and records and creates the first administrator. It refuses to run when real accounts exist.
3. Fill in **Settings**: company details, email server, bank details and social links.
4. Add employees one by one, or many from a CSV file. Enter pay details, also possible from CSV.
5. Serve the site over https. Calls, device notifications and installing the office as an app do not work without it. Calls go straight between browsers and use a public STUN server (`STUN_URL`). For people behind strict office or phone networks, run a TURN server (for example coturn) and set `TURN_URL`, `TURN_USERNAME` and `TURN_PASSWORD`.
6. Keep the queue (`php artisan queue:work`), Reverb (`php artisan reverb:start`) and the scheduler (`php artisan schedule:work`, or cron) running. The scheduler sends the reminders and planned chat messages and makes the invoices and bills that repeat.

## Deploying

`scripts/deploy.sh` builds the last commit here and sends it over SSH; the server needs PHP 8.3, MariaDB and SSH, but no Node or Composer. Copy `.deploy.example` to `.deploy` and make `shared/.env` on the server first. Each release is a folder of its own, a backup is made before the database changes, and a release that does not answer is replaced by the one before it. `scripts/deploy.sh rollback` goes back by hand.

On shared hosting, where nothing may run all the time, use these values and one cron line:

```
BROADCAST_CONNECTION=poll       # pages ask for news every few seconds, instead of Reverb
QUEUE_CONNECTION=deferred       # emails and notifications go out right after each answer, instead of a worker
*/5 * * * * cd <home>/current && php artisan schedule:run
```

## Real accounts

There is no public registration. Create the first administrator from the command line, then add everyone else from **Employees → New employee**, or through recruitment:

```bash
php artisan office:admin "Full Name" name@example.com
```

The first password of a new account is shown once, to whoever opened it. Its owner has to choose another one at the first sign-in. If it gets lost, make a new one under **Access**.

With `MAIL_MAILER=log`, the default, email is written to `storage/logs/laravel.log`. Enter the email server under **Settings** to send real email.

## Database

`scripts/db.sh` runs its own copy of XAMPP's MariaDB, with its data in `storage/mariadb`, so it does not touch other databases. To use XAMPP's main MySQL and phpMyAdmin instead, start it, create a database called `allos`, set `DB_HOST`, `DB_PORT=3306`, `DB_USERNAME` and `DB_PASSWORD` in `.env`, clear `DB_SOCKET` if it is set, and run `php artisan migrate`.

## Backups

The scheduler copies the database and the files every day into `storage/backups`, and makes a missed copy as soon as the computer is on again. Under **System → Backups** choose the time, how long copies are kept, and a second place: a folder on another disk, or a storage service that works like Amazon S3. Copies that leave the computer are encrypted with the backup password. Keep that password somewhere else too, because nobody can open them without it.

```bash
php artisan office:backup           # make one now
php artisan office:backup --check   # restore the newest one into an empty database and count the records
php artisan office:restore storage/backups/<date>        # or an .allosbackup file, which asks for the password
```

The test runs by itself every Monday. An encrypted copy also holds `.env`: without its `APP_KEY`, saved passwords and signature seals cannot be read after a restore.

## Security

- Staff sign in at `/login-management` (the address is in `config/fortify.php`; run `pnpm build` after a change). `/login` does not exist, and a browser that never signed in gets "page not found" at every office address.
- **System → Login** shows who is blocked after wrong tries, blocks an address by hand and sets the limits. Tries from strangers never lock people out of a browser that they already use. If every administrator is blocked: `php artisan office:unblock`.
- **System → Security** decides who must sign in with a code from the phone too. `office:go-live` sets it to people with access to money, pay, staff files or accounts.
- **Audit log** shows every change to a record, every export and every sign-in. Changes made directly in the database are not in it.
- **System → Errors** collects mistakes from the server and from browsers, and **System → Health** shows whether the scheduler, the queue and Reverb run.

## Checks

```bash
composer test              # all tests in 4 processes, each with its own database allos_test_1 to 4
php artisan test --filter=SalesTest
pnpm types:check
pnpm lint
pnpm build
```

## Where things are

| Path | Contents |
| --- | --- |
| `routes/web.php`, `routes/office.php` | Website and office routes |
| `routes/channels.php` | Who may listen to live updates |
| `config/office.php` | Modules, starting roles, currencies, upload limit |
| `app/Http/Controllers/{Site,Office}` | Controllers |
| `resources/js/pages/{site,office}` | Pages |
| `resources/js/data/site.ts` | Website text, technologies, contact details and social links |
| `resources/js/components/icon.tsx` | Every icon used in the project |
| `docs/design` | The original Home page design |
