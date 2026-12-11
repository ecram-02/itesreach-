# ITES Reach

ITES Reach is a Laravel + Livewire outreach platform for managing contacts, running
email campaigns through SOGo, tracking replies, scheduling follow-ups and producing
daily and weekly performance reports.

## Stack

| Layer | Technology |
| --- | --- |
| Framework | Laravel 12, PHP 8.5 |
| UI | Livewire 3, Blade, Tailwind CSS 4, ApexCharts |
| Database | MySQL 8 |
| Queue / cache | Redis (Predis client) |
| Sending | SMTP via the configured SOGo sending accounts |
| Response tracking | IMAP via `webklex/php-imap` (no `ext-imap` dependency) |
| Reports | Dompdf (PDF), PhpSpreadsheet (Excel) |
| Access control | `spatie/laravel-permission` with policies and scoped queries |

## Modules

| Area | Route | What it does |
| --- | --- | --- |
| Dashboard | `/dashboard` | Delivery, response and follow-up metrics for visible campaigns |
| Campaigns | `/campaigns` | Create, edit, launch, pause, resume, cancel and delete campaigns; manage recipients |
| Contacts | `/contacts` | Contact records, CSV import/export, notes, conversations, suppression controls |
| Organisations | `/organisations` | Company records used to group contacts |
| Templates | `/templates` | Reusable HTML templates with variable substitution and sanitisation |
| Follow-ups | `/follow-ups` | Multi-step rules, scheduled follow-up queue, cancellation |
| Responses | `/responses` | Incoming replies, manual campaign matching, dismiss/needs-review |
| Reports | `/reports` | Daily and versioned weekly reports; PDF and Excel exports |
| Analytics | `/analytics` | Period comparisons, sending and response charts |
| Sending accounts | `/email-accounts` | Shared SOGo server settings plus per-user sender identities, connection tests and mailbox sync |
| Suppressions | `/suppressions` | Global suppression list with contact status synchronisation |
| Users | `/users` | User administration with self-protection rules |
| Roles | `/roles` | Role and granular permission editor |
| Settings | `/settings` | Application, automation, sending, reporting and compliance settings |
| Audit log | `/audit-log` | Redacted audit trail with filters |
| Profile | `/profile` | Name, email, password and timezone |

Public routes: signed tracking pixels/clicks (`/t/open/{message}`, `/t/click/{message}`),
unsubscribe confirmation (`/unsubscribe/{token}`), login and password reset.

## Business rules enforced in code

- A contact who unsubscribes, bounces or is suppressed is never sent another campaign email.
- Replies cancel pending follow-ups only for the campaign they are matched to.
  Unmatched or ambiguous replies from campaign recipients are queued for manual
  review instead of guessing.
- IMAP sync only records inbound mail that is a reply to a sent campaign message or
  comes from a contact already contacted from that mailbox. Other inbox mail is
  ignored, so newsletters and unrelated correspondence do not appear as responses.
- Follow-up volume is limited by the campaign, the follow-up rule and the global
  maximum; the lowest limit wins.
- Automatic sends respect per-account daily/per-minute limits and the configured
  sending window in the business timezone.
- `Message-ID` de-duplication prevents a queued message from being sent twice.
- Weekly reports cover Monday 00:00 to Friday 13:00 (business time) and are generated
  once per period. Administrators can create a new version explicitly.
- Report figures only count successful sends and received replies; no delivery or
  response numbers are fabricated.

## Local setup

Requirements: PHP 8.5 with `pdo_mysql`, `mbstring`, `openssl`, `curl`, `zip`, `gd`;
Composer; Node 20+; MySQL 8; Redis.

```bash
composer install
cp .env.example .env
php artisan key:generate
# Edit .env: database credentials, Redis, ITES_ADMIN_PASSWORD
mysql -e "CREATE DATABASE ites_reach CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -e "CREATE USER 'ites_reach'@'127.0.0.1' IDENTIFIED BY '...';"
mysql -e "GRANT ALL ON ites_reach.* TO 'ites_reach'@'127.0.0.1';"

php artisan migrate --seed
npm install
npm run build
```

Run the application:

```bash
php artisan serve                # web
php artisan queue:work --queue=emails,follow-ups,mail-sync,default   # required for sending, follow-ups and IMAP sync
php artisan schedule:work        # required for the automation schedule
```

The worker must listen to all four queues. Campaign sends are dispatched to
`emails`, follow-ups to `follow-ups` and mailbox syncs to `mail-sync`; omitting them
leaves work stuck in Redis even though the worker appears to be running.

For production use, run `queue:work` under a process supervisor and add the
one-minute scheduler cron entry (`* * * * * php artisan schedule:run`). See
`docs/DEPLOYMENT.md`.

## Roles

The seeder installs four roles:

- **System Administrator** — full access including users, roles, settings, sending
  accounts and audit log. This role cannot be deleted or have permissions removed.
- **Outreach Manager** — campaigns, templates, contacts, follow-ups, responses and reports.
- **Outreach Officer** — works with assigned contacts and can create and send their own
  campaigns; cannot see or administer other team members' work.
- **Report Viewer** — read-only access to reports, analytics, contacts and campaigns.

Permissions are granular (`campaigns.*`, `contacts.*`, `reports.*`, `settings.*`,
`users.*`, `roles.*`, `email_accounts.*`, `suppressions.*`, `follow_ups.*`,
`responses.*`, `audit.view`, ...). Adjust them under `/roles`.

## Sending identities

Mail server details are configured once by an administrator under
**Settings → Mail server** (SMTP/IMAP host, ports, encryption and IMAP folder). The
administrator can also enter a central authenticated SMTP/IMAP username and password.
When those central credentials are present, team members with `email_accounts.use`
only choose their **sender email** and **display name** under `/email-accounts`; the
administrator-managed mailbox credentials are applied automatically and refreshed when
the central password is rotated. If no central credentials are configured, each member
enters their own mailbox password and the sender address becomes their SMTP/IMAP
username.

System administrators can still create fully configured shared accounts and mark one
as the default. A campaign can only use an active account that is shared or owned by
the current user. Passwords are stored with Laravel's `encrypted` cast and are never
echoed back to the browser. Each account has SMTP and IMAP connection tests, status
timestamps and per-account limits.

Campaign creation is a three-step wizard: campaign details, recipient selection, then
review. At the review step you can either **Create & send now**, which creates the
campaign and queues every selected recipient immediately, or **Save draft** for later.
A campaign cannot be created without at least one eligible recipient.

CSV contact imports ask for a category in the same wizard. Every valid row is assigned
to that category, so imported contacts stay grouped instead of being scattered. The
contacts list and the campaign recipient picker can both filter by category.

> **Verification status:** the SMTP/IMAP integration is implemented and covered by
> application tests with mocked transports, but it has **not** been verified against a
> live SOGo server. Supply real hostnames and credentials under `/settings` and
> `/email-accounts`, then run "Test SMTP" / "Test IMAP" before launching a campaign.
> Do not treat a campaign as delivered until the message status is `sent`. Sending from
> a per-user address depends on the SOGo server permitting that authenticated mailbox
> to use the address as a From identity; confirm this with the mail administrator.

## Scheduled automation

`routes/console.php` registers three commands:

| Command | Cadence | Purpose |
| --- | --- | --- |
| `automation:dispatch-follow-ups` | every minute | Queues due follow-ups after checking rules, suppression and sending windows |
| `automation:sync-mailboxes` | every five minutes | Queues IMAP sync for active accounts |
| `reports:run-scheduled` | every minute | Generates due daily/weekly reports once per period |

Each command re-checks the switches under Settings → Automation/Reporting on every run,
so pausing automation takes effect without restarting the scheduler.

## Tests

```bash
php artisan test
```

Feature coverage includes weekly period boundaries and versioning, duplicate report
protection, verified-only report metrics, follow-up limits and cancellation, suppression
cancellation before SMTP, manual reply matching, sending windows/rate limits and RBAC.

## Documentation

- [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) — layers, data flow, key services
- [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) — production checklist, workers, backups
- [`docs/SECURITY.md`](docs/SECURITY.md) — secrets, permissions, compliance controls
