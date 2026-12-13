# ITES Reach

ITES Reach is a Laravel + Livewire outreach platform for managing contacts, running
email campaigns through SOGo, tracking replies, scheduling repeat emails and producing
live campaign performance plus daily and weekly reports.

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
| Dashboard | `/dashboard` | Delivery, response and repeat email metrics for visible campaigns |
| Campaigns | `/campaigns` | Create, edit, launch, pause, resume, cancel and delete campaigns; manage recipients |
| Contacts | `/contacts` | Contact records, CSV import/export, notes, conversations, suppression controls |
| Templates | `/templates` | Reusable HTML templates with variable substitution and sanitisation |
| Repeat emails | `/follow-ups` | Multi-step repeat email rules, scheduled queue, cancellation |
| Responses | `/responses` | Incoming replies, manual campaign matching, dismiss/needs-review |
| Reports | `/reports` | Live campaign performance; daily, weekly and per-campaign PDF/Excel exports |
| Analytics | `/analytics` | Period comparisons, sending and response charts |
| Sending accounts | `/email-accounts` | Personal mailbox identities on a centrally configured SOGo server, optional shared central channel, connection tests and mailbox sync |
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
- Replies cancel pending repeat emails only for the campaign they are matched to.
  Unmatched or ambiguous replies from campaign recipients are queued for manual
  review instead of guessing.
- IMAP sync only records inbound mail that is a reply to a sent campaign message or
  comes from a contact already contacted from that mailbox. Other inbox mail is
  ignored, so newsletters and unrelated correspondence do not appear as responses.
- Repeat email volume is limited by the campaign, the repeat email rule and the global
  maximum; the lowest limit wins.
- Automatic sends respect per-account daily/per-minute limits and the configured
  sending window in the business timezone.
- `Message-ID` de-duplication prevents a queued message from being sent twice.
- Weekly reports cover Monday 00:00 to Friday 13:00 (business time) and are generated
  once per period. Administrators can create a new version explicitly.
- Report figures only count successful sends and received replies; no delivery or
  response numbers are fabricated. The Reports page separates live campaign figures
  from frozen daily/weekly snapshots, and every campaign has a downloadable recipient
  response PDF.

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
php artisan queue:work --queue=emails,follow-ups,mail-sync,default   # required for sending, repeat emails and IMAP sync
php artisan schedule:work        # required for the automation schedule
```

The worker must listen to all four queues. Campaign sends are dispatched to
`emails`, repeat emails to the `follow-ups` queue and mailbox syncs to `mail-sync`; omitting
them leaves work stuck in Redis even though the worker appears to be running.

For production use, run `queue:work` under a process supervisor and add the
one-minute scheduler cron entry (`* * * * * php artisan schedule:run`). See
`docs/DEPLOYMENT.md`.

## Roles

The seeder installs four roles:

- **System Administrator** — full access including users, roles, settings, sending
  accounts and audit log. This role cannot be deleted or have permissions removed.
- **Outreach Manager** — campaigns, templates, contacts, repeat emails, responses and reports.
- **Outreach Officer** — works with assigned contacts and can create and send their own
  campaigns; cannot see or administer other team members' work.
- **Report Viewer** — read-only access to reports, analytics, contacts and campaigns.

Permissions are granular (`campaigns.*`, `contacts.*`, `reports.*`, `settings.*`,
`users.*`, `roles.*`, `email_accounts.*`, `suppressions.*`, `follow_ups.*`,
`responses.*`, `audit.view`, ...). Adjust them under `/roles`.

## Inviting colleagues

Administrators open **Users → Invite colleagues**, paste one or more email addresses,
choose a role and send. Each colleague receives a branded, single-use link to set their
own password. Invitations expire after **120 minutes** by default; change the default
under **Settings → Access** or override it for a single batch in the invite dialog.
New accounts receive the selected role and confirm their display name while setting
their password; they can change it later from **My profile**. Existing accounts keep
their current role.

## Sending identities

The mail server is configured once by an administrator under **Settings > Mail server**
(SMTP/IMAP host, ports, encryption and IMAP folder). Each colleague then connects their
own mailbox under `/email-accounts` using their own email address and password. The
setup first opens webmail in a new tab and explains how to create an app password, then
returns the colleague to the identity form. Email is sent from that address and replies
are read from the same inbox, so campaign replies are matched correctly. Passwords are
stored with Laravel's `encrypted` cast and are never echoed back to the browser.

The name recipients see comes from the colleague’s one **Display name** on their user
account. Colleagues confirm it when accepting an invitation and can change it under
**My profile**; administrators can change it under **Users**. Personal sender
identities use it automatically, including existing identities when it changes, so the
name never has to be retyped for each mailbox.

Administrators can also prepare a colleague’s identity in advance by choosing the
colleague under **Mailbox owner**, then entering their mailbox email and app password
once. Server addresses come from the central mail settings, and the sender display name
comes from the colleague’s profile; the administrator never types SMTP or IMAP hosts
for an individual mailbox. Administrators
manage every sender account but can send campaigns only from their own mailbox or an
enabled central channel, never from a colleague’s mailbox. Administrators can offer one
active, unassigned mailbox as the **central channel** using **Offer to team**; while it
is enabled every colleague can choose it when sending a campaign, but only
administrators can view, edit, test or sync its credentials. Switching the channel off
immediately removes it from the wizard without deleting or disabling the account.
If no central server address is configured, Reach falls back to the server used by the
default sending account. Each identity has SMTP and IMAP connection tests, status
timestamps and per-account limits.

Campaigns keep an audit-friendly record of **who created them, when, who owns them, the
audience and the sending mailbox**. These details appear on the campaign page, campaign
list and campaign PDF report.

Campaign creation is a three-step wizard: campaign details, recipient selection, then
review. At the review step you can either **Create & send now**, which creates the
campaign and queues every selected recipient immediately, or **Save draft** for later.
A campaign cannot be created without at least one eligible recipient.

CSV contact imports ask for a category in the same wizard. Every valid row is assigned
to that category, so imported contacts stay grouped instead of being scattered. The
contacts list and the campaign recipient picker can both filter by category.

> **Verification status (12 Dec 2026):** SMTP sending, IMAP reading, delivery to the
> mailbox inbox, open tracking and reply matching were verified end-to-end against
> `mail.itesmw.com` using the configured ITES mailbox. Each colleague still needs
> their own mailbox app password under `/email-accounts`; run "Test SMTP" and
> "Test IMAP" before their first campaign. The shared central channel becomes
> available to the team only after an administrator adds it with the central
> mailbox's app password. A personal identity authenticates as the same mailbox
> address it sends from, so no From-alias permission is required from the mail server.

## Scheduled automation

`routes/console.php` registers three commands:

| Command | Cadence | Purpose |
| --- | --- | --- |
| `automation:dispatch-follow-ups` | every minute | Queues due repeat emails after checking rules, suppression and sending windows |
| `automation:sync-mailboxes` | every five minutes | Queues IMAP sync for active accounts |
| `reports:run-scheduled` | every minute | Generates due daily/weekly reports once per period |

Each command re-checks the switches under Settings > Automation/Reporting on every run,
so pausing automation takes effect without restarting the scheduler.

## Tests

```bash
php artisan test
```

Feature coverage includes weekly period boundaries and versioning, duplicate report
protection, verified-only report metrics, repeat email limits and cancellation, suppression
cancellation before SMTP, manual reply matching, sending windows/rate limits and RBAC.

## Documentation

- [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) — layers, data flow, key services
- [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) — production checklist, workers, backups
- [`docs/SECURITY.md`](docs/SECURITY.md) — secrets, permissions, compliance controls
