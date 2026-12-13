# Security

## Credentials and secrets

- `.env`, `.admin_password` and `.db_password` are excluded from Git. They are
  readable only by the application owner (`chmod 600`).
- Production secrets belong in the host environment or a secret manager, not in the
  repository. Rotate the database password and initial administrator password after
  handover.
- SOGo SMTP/IMAP passwords are stored using Laravel's `encrypted` cast (AES-256 via
  `APP_KEY`) and are listed in each model's `$hidden` array. They are never echoed back
  by Livewire forms: the UI shows whether a password is stored and accepts a
  replacement.
- SMTP/IMAP hostnames, ports and encryption are application settings managed with
  `settings.manage`. They are not secrets, but changing them affects every identity
  that relies on the shared server.
- The system mailbox password lives in the settings table with the `encrypted` cast,
  is excluded from the cached settings payload and is never returned to the settings
  form. It is used only for invitations and password resets, never for campaigns.
- `APP_KEY` must be backed up with the database. Without it, stored mail passwords
  cannot be decrypted and every account must be re-entered.
- Audit records redact secret-like keys (`password`, `token`, `secret`, `key`) before
  writing.

## Authentication and sessions

- Passwords are hashed with bcrypt (`BCRYPT_ROUNDS=12`).
- Login is rate-limited (five attempts per email/IP pair, then a temporary lockout).
- Password-reset requests are rate-limited (three per email/IP pair every five
  minutes) and use signed, expiring tokens.
- Responses carry `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`,
  `Permissions-Policy`, `Content-Security-Policy` (`base-uri`, `form-action`,
  `frame-ancestors`) and `Cross-Origin-Opener-Policy`. HSTS is added on HTTPS.
- Sessions are stored in the database; use `SESSION_SECURE_COOKIE=true` and
  `SESSION_ENCRYPT=true` in production.
- Deactivated users are logged out on their next request by `EnsureUserIsActive`.
- All state-changing routes use POST with CSRF protection. Livewire requests carry the
  session and CSRF token.

## Authorisation

- Every module checks a granular permission before rendering, and every mutation is
  additionally authorised through a policy.
- Non-global users only see campaigns they own/are assigned to, and contacts assigned
  to them (`visibleTo` scopes). Query scoping is applied in list, detail, export and
  dashboard paths.
- Sender identities are owned by one user. Team members with `email_accounts.use`
  connect their own mailbox email and password once; the shared mail settings provide
  only the server host, port and encryption. This makes the From address match the
  authenticated mailbox and lets reply detection read the correct inbox. Members cannot
  view, edit, delete, test or sync another member's identity, and campaigns can only be
  sent from the signed-in member's own mailbox. Campaign validation re-checks that the
  selected account is active and owned by that member. Administrators can pre-create
  and assign an identity to a colleague, but cannot send from it.
- A separate **System email** mailbox is configured by an administrator under
  Settings. It is used only for invitations, password resets and other system
  messages. Its password is encrypted, and it is never stored as a sending account or
  offered in the campaign wizard. The address is reserved so it cannot be added as a
  campaign sender.
- The **System Administrator** role is locked: it cannot be deleted, renamed away, or
  have permissions removed. Accounts holding the System Administrator role cannot be
  deleted, and users cannot deactivate or delete their own account through the UI.
- Deleting a sending account is blocked while campaigns or messages reference it.
  Organisations were removed from the application; contacts are the source of truth and
  the legacy tables and columns are dropped by migration.
- Permission cache is flushed after role changes, so authorisation changes apply
  immediately.

## Email safety controls

- **Suppression list** is checked at queue time and again immediately before SMTP. A
  suppressed contact also has pending repeat emails cancelled.
- **Unsubscribe** uses a random 48-character per-recipient token, a confirmation step,
  and a `List-Unsubscribe` header. Confirming cancels queued messages and pending
  repeat emails for that contact across campaigns.
- **Bounces** from the SMTP transport mark the message and campaign contact as bounced
  and exclude the contact from future sends.
- **Duplicate protection**: a message is only sent when still in `queued` status;
  Message-ID is recorded and incoming messages are de-duplicated on `Message-ID`.
- **Rate limits**: per-account `daily_limit`, `per_minute_limit`, and global sending
  limits are enforced in `SendingGuard` before the transport is called.
- **Sending windows**: automatic sends are constrained to configured business hours
  and weekdays, evaluated in the business timezone.
- **Repeat email limits**: campaign, rule and global maxima all apply; the lowest wins.
- **Reply handling**: only a confident match marks a contact as responded and cancels
  that campaign's repeat emails. Ambiguous messages require manual review under
  `/responses`; the application never guesses a campaign.
- **Tracking links** are signed URLs. Forged or unsigned tracking requests are
  rejected by the `signed` middleware. Click targets are validated to be HTTP(S).

## Reporting integrity

- Report summaries are built from stored message state (`sent`, `received`), not from
  queue attempts. Failed, cancelled or bounced messages are excluded from delivered
  counts.
- Open/click events are informational and do not affect delivery counts.
- Weekly reports are immutable snapshots. Regeneration requires explicit confirmation
  and creates a new version; earlier versions remain available.
- Automated reports are generated once per period unless an administrator creates a
  version.

## Logging and monitoring

- Application logs are written to `storage/logs/laravel.log` (or the configured
  channel). They contain message IDs, addresses and error text; they must not be
  published.
- The audit log records actor, action, target, IP and redacted changes for
  administrative and sensitive actions. It is visible only with `audit.view`.
- Failure paths in `SendEmailMessage` store a truncated error reason on the message for
  operators; the full exception remains in application logs.
- Monitor queue failures (`php artisan queue:failed`) and the Laravel log after every
  deploy.

## Hardening checklist

- [ ] `APP_DEBUG=false`, `APP_ENV=production`
- [ ] HTTPS only; HSTS enabled; `SESSION_SECURE_COOKIE=true`
- [ ] Dedicated MySQL user, no root, bound to localhost or private network
- [ ] Redis not exposed publicly; require a password if it leaves localhost
- [ ] `php artisan config:cache route:cache view:cache` during deploy
- [ ] `storage`/`bootstrap/cache` writable by the web user only
- [ ] Firewall: only 80/443 public; MySQL/Redis restricted
- [ ] Nightly encrypted database + storage backups, restore tested
- [ ] `ITES_ADMIN_PASSWORD` removed from the environment after seeding
- [ ] Mailbox credentials entered through the UI, not committed to files
- [ ] SMTP and IMAP tests pass before the first live campaign
- [ ] Queue worker and scheduler monitored (supervisor + uptime check)
- [ ] Periodic review of `/audit-log` and active user list

## Known limitation

Live SOGo SMTP/IMAP connectivity has not been verified in this environment because
production credentials are not available. Treat the mail path as integrated but
unverified until the connection tests and an end-to-end send/reply test pass on the
target server.
