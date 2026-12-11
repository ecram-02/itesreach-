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
- Shared SMTP/IMAP hostnames, ports and encryption are application settings managed
  with `settings.manage`. They are not secrets, but changing them affects every sender
  identity that relies on the shared server.
- Optional central SMTP/IMAP usernames and passwords live in the same settings table.
  Passwords use the `encrypted` cast, are excluded from the cached settings payload and
  are never returned to the settings form. Entering a new value rotates the secret and
  refreshes `shared` sender identities; leaving the field blank keeps the current one.
- `APP_KEY` must be backed up with the database. Without it, stored mail passwords
  cannot be decrypted and every account must be re-entered.
- Audit records redact secret-like keys (`password`, `token`, `secret`, `key`) before
  writing.

## Authentication and sessions

- Passwords are hashed with bcrypt (`BCRYPT_ROUNDS=12`).
- Login is rate-limited (five attempts per email/IP pair, then a temporary lockout).
- Password reset uses signed, expiring tokens.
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
- Sender identities are either shared (`user_id` null) or owned by one user. Team
  members with `email_accounts.use` can create and test their own identity and use
  shared identities, but cannot view, edit, delete or send from another member's
  identity. Campaign validation re-checks that the selected account is active and
  available to the acting user.
- The **System Administrator** role is locked: it cannot be deleted, renamed away, or
  have permissions removed. Accounts holding the System Administrator role cannot be
  deleted, and users cannot deactivate or delete their own account through the UI.
- Deleting a sending account is blocked while campaigns or messages reference it;
  deleting an organisation is blocked while contacts reference it.
- Permission cache is flushed after role changes, so authorisation changes apply
  immediately.

## Email safety controls

- **Suppression list** is checked at queue time and again immediately before SMTP. A
  suppressed contact also has pending follow-ups cancelled.
- **Unsubscribe** uses a random 48-character per-recipient token, a confirmation step,
  and a `List-Unsubscribe` header. Confirming cancels queued messages and pending
  follow-ups for that contact across campaigns.
- **Bounces** from the SMTP transport mark the message and campaign contact as bounced
  and exclude the contact from future sends.
- **Duplicate protection**: a message is only sent when still in `queued` status;
  Message-ID is recorded and incoming messages are de-duplicated on `Message-ID`.
- **Rate limits**: per-account `daily_limit`, `per_minute_limit`, and global sending
  limits are enforced in `SendingGuard` before the transport is called.
- **Sending windows**: automatic sends are constrained to configured business hours
  and weekdays, evaluated in the business timezone.
- **Follow-up limits**: campaign, rule and global maxima all apply; the lowest wins.
- **Reply handling**: only a confident match marks a contact as responded and cancels
  that campaign's follow-ups. Ambiguous messages require manual review under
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
