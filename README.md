# Allos

The public website of Allos Company Limited and its internal office system, in one Laravel and React application.

- **Website** (`/`): Home, About, Services, Solutions, Industries, Projects, Technologies, Careers, Insights and Contact.
- **Office** (`/office`, staff only): chat, projects and tasks, employees, attendance, leave, expenses, purchases, invoices, leads, clients, documents, assets, calendar, meetings, visitors, announcements and reports.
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

## Real accounts

There is no public registration. Create the first administrator from the command line, then invite everyone else from **Employees → Invite**:

```bash
php artisan office:admin "Full Name" name@example.com
```

Invitations are sent by email. With `MAIL_MAILER=log`, the default, they are written to `storage/logs/laravel.log` instead. Set the `MAIL_*` values in `.env` to send real email.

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
| `resources/js/lang/sw.json` | Swahili translations of the office, still empty |
| `docs/design` | The original Home page design |
