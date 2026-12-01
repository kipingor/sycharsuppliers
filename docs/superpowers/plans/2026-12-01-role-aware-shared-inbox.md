# Role-Aware Shared Inbox Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Deliver Resend inbound email into role-assigned shared inboxes, enforce role-only access, and show each eligible user their own live unread-email count.

**Architecture:** Add relational `shared_mailboxes` and `email_read_receipts` tables. A shared `EmailInboxService` will apply role visibility and per-user read semantics across policies, inbox controllers, and the communication summary. Administrators manage mailbox assignments in the existing Email settings section; the UI adds mailbox filtering and a global mail indicator.

**Tech Stack:** Laravel 12, PHP 8.2, Eloquent, PHPUnit, Spatie Laravel Permission, Inertia 2, React 19, TypeScript, Tailwind.

**Spec:** `docs/superpowers/specs/2026-12-01-shared-email-inboxes-design.md`

## Global Constraints

- Follow the application's Laravel, Inertia, React, Tailwind, and Spatie role patterns.
- Use the existing System Settings authorization and surface validation/lookup failures; do not silently fall back to access for all users.
- Only users in a mailbox's assigned role and administrators can access its email; reading a shared message changes only that user's unread state.
- Administrators manually assign `sales@sycharsuppliers.com` to the existing `manager` role after deployment; do not automatically seed this assignment.
- Until assigned, shared addresses are administrator-only for inbound visibility and outbound sending; `MAIL_SHARED_ADDRESSES` must not grant non-admin access.
- Keep personal mailbox read behavior and existing outbound tracking behavior.
- Do not add polling as a substitute for Resend webhooks or external email/SMS/push notifications.
- Preserve unrelated working-tree changes.

## Review Focus

- **A user outside the mapped role requests a shared message directly by URL** — Task 3 must test that policy and inbox filtering both deny access.
- **One manager reads a group email while another has not** — Task 3 must assert separate receipts and unread state for both users.
- **A shared message has legacy `email_logs.read_at` set before per-user receipts exist** — Task 3 must preserve the legacy message as already read rather than resurfacing it as unread.
- **An address differs only by letter case or already exists** — Task 2 must assert normalization and duplicate rejection.
- **Resend retries or sends an invalid signature / detail lookup fails** — Task 5 must assert idempotent receipt, rejection without persistence, and fallback persistence from a valid event payload when detail retrieval throws.

---

### Task 1: Create Shared Mailbox and Read Receipt Data

**Files:**
- Create: `database/migrations/2026_12_01_150000_create_shared_mailboxes_and_email_read_receipts_tables.php`
- Create: `app/Models/SharedMailbox.php`
- Create: `app/Models/EmailReadReceipt.php`
- Modify: `app/Models/EmailLog.php`
- Test: `tests/Feature/Email/SharedMailboxTest.php`

**Interfaces:**
- `SharedMailbox::scopeForUser(Builder $query, User $user): Builder` returns mailboxes assigned to one of the user's roles; admins receive all configured mailboxes.
- `SharedMailbox::role(): BelongsTo` relates to `Spatie\Permission\Models\Role`.
- `EmailLog::readReceipts(): HasMany` relates to receipt records.
- `EmailReadReceipt::emailLog(): BelongsTo` and `EmailReadReceipt::user(): BelongsTo` expose the receipt owners.

- [ ] **Step 1: Write failing schema/model tests** in `tests/Feature/Email/SharedMailboxTest.php` for a mailbox's role relation, a receipt's email/user relations, and uniqueness of `(email_log_id, user_id)`.
- [ ] **Step 2: Run the tests and verify they fail** with missing tables/models or missing uniqueness constraint.

Run: `php artisan test tests/Feature/Email/SharedMailboxTest.php`

Expected: FAIL because the mailbox and receipt schema has not been created.

- [ ] **Step 3: Implement the migration and models.** Store normalized email addresses in a unique `shared_mailboxes.email`; reference `roles.id` with a foreign key. Store `email_log_id`, `user_id`, and `read_at` in `email_read_receipts`, cascade on deleted parent records, and add a unique constraint on `(email_log_id, user_id)`.
- [ ] **Step 4: Run the focused tests and verify they pass.**

Run: `php artisan test tests/Feature/Email/SharedMailboxTest.php`

Expected: PASS with no migration or constraint failures.

- [ ] **Step 5: Commit the data model.**

Run: `git add database/migrations/2026_12_01_150000_create_shared_mailboxes_and_email_read_receipts_tables.php app/Models/SharedMailbox.php app/Models/EmailReadReceipt.php app/Models/EmailLog.php tests/Feature/Email/SharedMailboxTest.php && git commit -m "feat: add shared inbox data model" -m "Co-authored-by: Copilot <223556219+Copilot@users.noreply.github.com>"`

---

### Task 2: Add Mailbox Management to System Settings

**Files:**
- Create: `app/Http/Requests/Settings/SharedMailboxRequest.php`
- Create: `app/Http/Controllers/Settings/SharedMailboxController.php`
- Modify: `routes/settings.php`
- Modify: `app/Http/Controllers/Settings/SystemSettingsController.php`
- Modify: `resources/js/pages/settings/system.tsx`
- Test: `tests/Feature/Settings/SharedMailboxSettingsTest.php`

**Interfaces:**
- `SharedMailboxController::store(SharedMailboxRequest $request): RedirectResponse`
- `SharedMailboxController::update(SharedMailboxRequest $request, SharedMailbox $sharedMailbox): RedirectResponse`
- `SharedMailboxController::destroy(SharedMailbox $sharedMailbox): RedirectResponse`
- Settings page props include `mailboxes` (`id`, `email`, `role_id`, `role_name`) and `roles` (`id`, `name`).
- Routes are named `settings.system.mailboxes.store`, `.update`, and `.destroy`.

- [ ] **Step 1: Write failing settings tests** for authorized creation/update/deletion, lowercase+trim normalization, duplicate addresses, invalid roles, non-admin denial, and the settings page exposing available roles/mailboxes.
- [ ] **Step 2: Run the settings tests and verify they fail** because the management routes and settings data are absent.

Run: `php artisan test tests/Feature/Settings/SharedMailboxSettingsTest.php`

Expected: FAIL on missing routes and props.

- [ ] **Step 3: Implement validation, CRUD routes/controller, and the Shared Inboxes section** in the existing Email settings page. Validate `role_id` against `roles.id`; normalize email before validation and persistence. Restrict every mutation using the existing `manage` authorization for `SystemSetting`. Show a clear message if no `manager` role exists; require an admin to create the role and then map `sales@sycharsuppliers.com`.
- [ ] **Step 4: Run the settings tests and verify they pass.**

Run: `php artisan test tests/Feature/Settings/SharedMailboxSettingsTest.php`

Expected: PASS, with invalid input returning validation errors and unauthorized writes forbidden.

- [ ] **Step 5: Commit mailbox settings management.**

Run: `git add app/Http/Requests/Settings/SharedMailboxRequest.php app/Http/Controllers/Settings/SharedMailboxController.php routes/settings.php app/Http/Controllers/Settings/SystemSettingsController.php resources/js/pages/settings/system.tsx tests/Feature/Settings/SharedMailboxSettingsTest.php && git commit -m "feat: manage shared mailboxes in settings" -m "Co-authored-by: Copilot <223556219+Copilot@users.noreply.github.com>"`

---

### Task 3: Enforce Role Access and Per-User Read State

**Files:**
- Create: `app/Services/EmailInboxService.php`
- Modify: `app/Models/SharedMailbox.php`
- Modify: `app/Models/EmailLog.php`
- Modify: `app/Policies/EmailLogPolicy.php`
- Modify: `app/Http/Controllers/EmailLogController.php`
- Test: `tests/Feature/Email/SharedInboxTest.php`

**Interfaces:**
- `EmailInboxService::accessibleMailboxes(User $user): Illuminate\Database\Eloquent\Collection<int, SharedMailbox>`
- `EmailInboxService::canAccess(User $user, EmailLog $emailLog): bool`
- `EmailInboxService::isReadBy(User $user, EmailLog $emailLog): bool`
- `EmailInboxService::markRead(User $user, EmailLog $emailLog): void`
- `EmailInboxService::unreadCount(User $user): int`
- `EmailLogPolicy` delegates message access checks to `EmailInboxService`.

- [ ] **Step 1: Add failing role/read tests** to `SharedInboxTest`: the mapped role sees shared messages in the list and by direct URL; other roles are denied even by direct URL; admins retain access; changing a mailbox assignment changes visibility; only mapped users/admins can reply from the shared address; reading as one manager leaves another manager's message unread; a legacy non-null `read_at` remains read; personal mail keeps its current read behavior.
- [ ] **Step 2: Run the shared inbox tests and verify they fail** under the current config-based all-staff visibility and global `read_at`.

Run: `php artisan test tests/Feature/Email/SharedInboxTest.php`

Expected: FAIL for role isolation and independent shared read state.

- [ ] **Step 3: Implement `EmailInboxService` and use it in the policy/controller.** Filter Inbox and Sent rows, mailbox lookups, direct views, read/claim/reply actions, and sender addresses using role assignments. Use `email_read_receipts` for shared messages and `EmailLog.read_at` for personal messages. Treat a pre-existing non-null `read_at` on a shared message as legacy-read for all users; new shared reads must not mutate that global field. Keep unmapped shared addresses administrator-only.
- [ ] **Step 4: Run the shared inbox tests and verify they pass.**

Run: `php artisan test tests/Feature/Email/SharedInboxTest.php`

Expected: PASS with role access and read state isolated as specified.

- [ ] **Step 5: Commit role-based inbox access and reads.**

Run: `git add app/Services/EmailInboxService.php app/Models/SharedMailbox.php app/Models/EmailLog.php app/Policies/EmailLogPolicy.php app/Http/Controllers/EmailLogController.php tests/Feature/Email/SharedInboxTest.php && git commit -m "feat: enforce shared inbox role access" -m "Co-authored-by: Copilot <223556219+Copilot@users.noreply.github.com>"`

---

### Task 4: Add Mailbox-Aware Inbox UI and Global Unread Indicator

**Files:**
- Modify: `app/Http/Controllers/EmailLogController.php`
- Modify: `app/Http/Controllers/CommunicationController.php`
- Modify: `resources/js/pages/emails/index.tsx`
- Modify: `resources/js/pages/emails/show.tsx`
- Modify: `resources/js/components/communication-bar.tsx`
- Test: `tests/Feature/Email/SharedInboxTest.php`
- Test: `tests/Feature/CommunicationsTest.php`

**Interfaces:**
- Email index props add accessible `mailboxes` and per-user `is_read` for each message.
- Communication summary JSON adds `unread_emails: number`, provided by `EmailInboxService::unreadCount(User $user)`.
- The mail shortcut links to `route('emails.index')`; it displays the count from the communication summary refreshed by the existing 30-second poll.

- [ ] **Step 1: Add failing feature assertions** for the mailbox filter listing only accessible choices/results and the communication summary returning a role-scoped, per-user unread count.
- [ ] **Step 2: Run the targeted tests and verify they fail** because the new props/summary field are absent.

Run: `php artisan test tests/Feature/Email/SharedInboxTest.php tests/Feature/CommunicationsTest.php`

Expected: FAIL on missing mailbox-filter and `unread_emails` behavior.

- [ ] **Step 3: Implement the mailbox filter and row recipient display** in `emails/index.tsx`; use `is_read` for per-user unread styling in index and thread views. Add the separate Mail shortcut/count to `CommunicationBar`, keeping generic notification counts distinct. Use `EmailInboxService` for all counts and restrict mailbox filter choices to the current user.
- [ ] **Step 4: Run focused backend tests, TypeScript checking, and the production frontend build.**

Run: `php artisan test tests/Feature/Email/SharedInboxTest.php tests/Feature/CommunicationsTest.php`

Expected: PASS.

Run: `npm run types`

Expected: exit code 0 with no TypeScript errors.

Run: `npm run build`

Expected: Vite build completes successfully.

- [ ] **Step 5: Commit inbox and notification UI.**

Run: `git add app/Http/Controllers/EmailLogController.php app/Http/Controllers/CommunicationController.php resources/js/pages/emails/index.tsx resources/js/pages/emails/show.tsx resources/js/components/communication-bar.tsx tests/Feature/Email/SharedInboxTest.php tests/Feature/CommunicationsTest.php && git commit -m "feat: add shared inbox unread indicators" -m "Co-authored-by: Copilot <223556219+Copilot@users.noreply.github.com>"`

---

### Task 5: Document and Verify Resend Inbound Delivery

**Files:**
- Modify: `RESEND_SETUP_GUIDE.md`
- Test: `tests/Feature/Email/ResendWebhookTest.php`

**Interfaces:**
- Existing `POST /api/webhooks/resend` remains the inbound endpoint.
- Resend webhook subscriptions documented for that endpoint include `email.received` as well as the existing outbound event set.

- [ ] **Step 1: Add focused webhook contract tests** for duplicate `email.received` delivery, invalid signature producing 403 without persistence, and a valid inbound event still persisting when the Resend detail lookup throws. The existing handler is expected to already satisfy these cases; do not change production code unless a test demonstrates a defect.
- [ ] **Step 2: Run the webhook tests and record the current behavior.**

Run: `php artisan test tests/Feature/Email/ResendWebhookTest.php`

Expected: PASS if the existing handler matches the documented inbound contract; otherwise trace the failing behavior before making a minimal code fix.

- [ ] **Step 3: Update `RESEND_SETUP_GUIDE.md`.** Document enabling `email.received`, matching `RESEND_WEBHOOK_SECRET`, rebuilding config cache after production environment changes, and checking Resend's webhook delivery history for a 2xx response. Do not claim the live provider setting is verified from repository tests.
- [ ] **Step 4: Run the webhook tests and verify they pass.**

Run: `php artisan test tests/Feature/Email/ResendWebhookTest.php`

Expected: PASS, including existing inbound/outbound event cases.

- [ ] **Step 5: Commit inbound delivery documentation and regression coverage.**

Run: `git add RESEND_SETUP_GUIDE.md tests/Feature/Email/ResendWebhookTest.php docs/superpowers/specs/2026-12-01-shared-email-inboxes-design.md docs/superpowers/plans/2026-12-01-role-aware-shared-inbox.md && git commit -m "docs: configure Resend inbound webhooks" -m "Co-authored-by: Copilot <223556219+Copilot@users.noreply.github.com>"`

---

### Task 6: Run the Final Focused Regression Suite

**Files:**
- Verify: Tasks 1–5 changed files.

- [ ] **Step 1: Run all related backend tests.**

Run: `php artisan test tests/Feature/Email/SharedMailboxTest.php tests/Feature/Email/SharedInboxTest.php tests/Feature/Email/ResendWebhookTest.php tests/Feature/Settings/SharedMailboxSettingsTest.php tests/Feature/CommunicationsTest.php`

Expected: all selected tests pass.

- [ ] **Step 2: Run frontend type/build verification.**

Run: `npm run types && npm run build`

Expected: both commands exit 0.

- [ ] **Step 3: Record required production setup** in the final handoff: enable `email.received`, confirm the endpoint signing secret and 2xx delivery, then manually assign the `sales@sycharsuppliers.com` mailbox to the existing `manager` role in System Settings. Confirm the role exists before declaring manager routing ready.
