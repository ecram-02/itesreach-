# Architecture

## Overview

ITES Reach is a server-rendered Laravel application. Livewire components handle
interaction; business rules live in services, jobs and scheduled commands so the same
logic is reusable from the UI, the queue and the console.

```
Browser ── Livewire/Blade ── Services ── Eloquent ── MySQL
                                │
                                ├── Jobs ── SMTP (SOGo) / IMAP (SOGo)
                                └── Commands ── Laravel Scheduler (every minute)
```

## Layers

### Presentation

- `app/Livewire/*` — full-page components grouped by module. Components validate
  input, authorise via policies, call a service and flash a toast. They do not contain
  sending or reporting rules.
- `resources/views/livewire/*` — one Blade view per component.
- `resources/views/components/*` — design-system components: layout, sidebar, topbar,
  page header, stat cards, modals, badges, empty states, charts.
- `resources/css/app.css` — ITES design tokens and component styles (navy `#123B5D`,
  blue `#2563EB`, teal `#14B8A6`, background `#F8FAFC`, ink `#172033`).

### Domain services (`app/Services`)

| Service | Responsibility |
| --- | --- |
| `CampaignSendingService` | Launch validation, recipient queueing, campaign counters and state transitions |
| `EmailRenderer` | Variable substitution, unsubscribe footer, HTML sanitisation |
| `SmtpMailer` | SOGo SMTP transport, headers, Message-ID, tracking injection |
| `SendingGuard` | Sending windows, daily limits, per-minute limits, retry timestamps |
| `FollowUpScheduler` | Creates/cancels scheduled repeat emails with limit and working-day rules |
| `ImapSyncService` | IMAP fetch, auto-reply filtering, thread matching, reply classification |
| `TrackingService` | Open/click events, signed tracking URLs |
| `ReportService` | Daily/weekly period calculation, summary, versioning, exports |
| `ContactImportService` | CSV validation, mapping, duplicate handling |
| `DashboardMetrics` | Visibility-scoped dashboard aggregates |
| `ApplicationSettingsService` | Typed settings access with caching and validation |
| `AuditLogger` / `ActivityLogger` | Redacted audit trail and per-record activity feeds |

### Jobs (`app/Jobs`)

| Job | Trigger | Notes |
| --- | --- | --- |
| `QueueCampaignEmails` | Launch/resume | Fans out one `SendEmailMessage` per recipient |
| `SendEmailMessage` | Queue | Re-checks suppression, window, limits and duplicate state before SMTP; records failure/bounce |
| `DispatchDueFollowUps` | Every minute | Dispatches due repeat emails, re-checks eligibility |
| `SyncEmailAccount` | Every five minutes | Runs `ImapSyncService` for an account |

Jobs are queued on Redis. Sending is deliberately not batched inside a single long
request, so campaign launch returns immediately and progress is visible in the UI.

### Scheduled commands (`app/Console/Commands`)

- `automation:dispatch-follow-ups`
- `automation:sync-mailboxes`
- `reports:run-scheduled`

`routes/console.php` schedules them every minute / five minutes with
`withoutOverlapping(10)`. Each command checks the live settings switches, so pausing
automation in the UI takes effect on the next run.

## Data model

Core tables:

- `users`, `roles`, `permissions` (Spatie), `application_settings`, `audit_logs`, `activity_logs`
- `contacts`, `suppressions`
- `email_accounts` (server configuration, credential source and optional owning user),
  `email_templates`
- `campaigns`, `campaign_contacts`, `campaign_assignments`
- `follow_up_rules`, `follow_up_steps`, `scheduled_follow_ups`, `follow_up_attempts`
- `email_messages`, `email_conversations`, `email_events`
- `daily_reports`, `weekly_reports`, `report_items`

Key relationships:

```
Contact 1─* CampaignContact *─1 Campaign
User 1─* EmailAccount (nullable owner; shared accounts have no owner)
Campaign *─1 EmailAccount
Campaign has an optional EmailTemplate (legacy) and a pasted body_html
Campaign *─1 FollowUpRule 1─* FollowUpStep
CampaignContact 1─* ScheduledFollowUp
CampaignContact 1─* EmailMessage 1─* EmailEvent
EmailConversation *─1 Campaign, *─1 Contact
```

Invariants enforced by services and tests:

- `campaign_contacts` is unique per campaign/contact.
- `scheduled_follow_ups` is unique per campaign contact/sequence.
- `email_conversations` is unique per campaign/contact.
- Incoming messages are de-duplicated by `Message-ID`.
- Weekly reports are versioned per week; one row is current.

## Campaign creation and sending flow

1. A user creates a campaign through a three-step Livewire wizard:
   details > recipients > review. The draft is only created once at least one eligible
   contact is selected.
2. Campaign email is sent through the active `EmailAccount` selected in step one.
   Non-administrators can select an identity they own or the administrator-enabled
   central channel. Email is sent from the selected mailbox with that mailbox’s SMTP
   credentials, and replies are read from the same mailbox over IMAP.
3. A user launches a campaign (`CampaignSendingService::launch`).
4. Validation: account active, pasted email body present, subject present, recipients exist.
5. Campaign moves to `sending`; `QueueCampaignEmails` is queued.
6. The job creates an `EmailMessage` per eligible `CampaignContact` and queues
   `SendEmailMessage`.
7. `SendEmailMessage` re-loads the message and checks:
   - message still queued (no duplicate send),
   - campaign not paused/cancelled,
   - contact not suppressed/unsubscribed/bounced,
   - sending window and daily/per-minute limits.
8. On success: status `sent`, `sent_at` recorded, counters refreshed, repeat emails
   scheduled from the campaign's rule.
9. On failure: `failed` or `bounced`, reason stored, repeat emails not scheduled for the
   failed initial message.

## Response flow

1. `SyncEmailAccount` fetches recent messages from the account's IMAP folder.
2. messages already imported (same `Message-ID`) are skipped.
3. Auto-replies are flagged and do not count as human responses.
4. The service matches `In-Reply-To`/`References` headers and sender address to an
   outgoing message and campaign.
5. A confident match: conversation updated, campaign contact marked responded,
   pending repeat emails cancelled for that campaign only.
6. An ambiguous or unmatched reply: `needs_review` set; staff resolve it under
   `/responses` with a manual campaign match or dismiss.

## Reporting flow

1. `reports:run-scheduled` checks `reports.daily_enabled` / `reports.weekly_enabled`.
2. Daily reports cover the previous business day after `reports.daily_time`.
3. Weekly reports are due on `reports.weekly_day` after `reports.weekly_time`;
   the period is Monday 00:00 to the cutoff (Friday 13:00 by default), in the
   application timezone.
4. Duplicate generation is rejected unless an administrator explicitly requests a new
   version. Weekly versions increment and exactly one is current.
5. PDF/Excel exports are generated from the stored report snapshot, not live queries.

## Access control

- Spatie roles + granular permissions seeded by `RoleCatalogue` / `PermissionCatalogue`.
- Policies in `app/Policies` guard model actions; Livewire components call `authorize`.
- Visibility scopes (`Campaign::visibleTo`, `Contact::visibleTo`) restrict non-global
  users to owned/assigned records.
- Email accounts are owned by one user, unassigned, or flagged as the shared central
  channel. Everyone lists and sends from their own identity. They may also select an
  active central channel in the campaign wizard, but cannot view, edit, test, sync or
  delete it; those actions stay administrator-only. Administrators can see and manage
  every identity, but sending is limited to their own mailbox or the central channel,
  never a colleague’s mailbox. Administrators can pre-create an identity for a
  colleague and assign it to them. A user’s single `display_name` is the source of
  truth for the sender name on every personal identity: the model keeps those
  identities’ `from_name` values in sync when it changes, while central-channel
  identities keep their own team-facing name. Only one account should be central at a
  time; clearing the flag removes it from the wizard without disabling the account.
- Personal identities store their own SMTP/IMAP credentials with
  `credential_source = own`. The central SMTP/IMAP host, port and encryption settings
  are shared, but usernames and passwords are per mailbox. Legacy shared identities
  remain supported for administrators.
- Outreach Officers can create and launch their own campaigns but only view campaigns
  and contacts assigned to them.
- `EnsureUserIsActive` logs out deactivated users on their next request.
- System Administrator role is locked against permission removal and deletion.
- Deletes are guarded: sending accounts with campaign/message history and the last
  administrator are protected. Organisations were removed; contacts are the source of
  truth and the legacy tables/columns are dropped by migration.

## Frontend conventions

- Full-page Livewire components use `#[Layout('components.layouts.app')]`.
- One root HTML element per Livewire view.
- Shared components: `<x-page-header>`, `<x-stat-card>`, `<x-empty-state>`,
  `<x-modal>`, `<x-chart>`, `<x-icon>`, `<x-confirm-dialog>`.
- Toasts are emitted as browser events and rendered once in the app layout.
- Charts are initialised through `window.ITESReach` and re-render on Livewire navigation.
- ApexCharts and Inter are bundled by Vite; `npm run build` is required after frontend
  changes.
- Navigation uses chevrons and breadcrumbs; arrow icons are not used.
- Administrators configure the SMTP/IMAP server once under Settings > Mail server.
  Colleagues then connect their own mailbox and can send from that identity or from an
  administrator-enabled central channel.
