# Shared Email Inboxes and Inbound Delivery Design

## Intent

Make inbound email reliably visible in the application, allow administrators to assign each shared mailbox to a role, and show each eligible user an in-app unread-email indicator. The immediate mailbox is `sales@sycharsuppliers.com`, intended for managers.

The user selected role-only access: members of the assigned role and administrators can read a shared mailbox. Other email users cannot see it.

## Current state

- `POST /api/webhooks/resend` is registered and `ResendWebhookController` handles `email.received`. The existing Resend webhook feature tests pass.
- The setup guide documents outbound tracking events but omits `email.received`. If that event is not enabled in the Resend dashboard, Resend can receive and display an email without posting it to this app. The production dashboard and webhook delivery history are not available from this repository, so this is the leading cause, not a confirmed live setting.
- Shared addresses currently come from `MAIL_SHARED_ADDRESSES`. The email list and policy grant visibility to every non-admin user for those addresses; there is no mailbox-to-role setting.
- The Emails page displays an unread count, but the global Emails navigation has no email count. The communication bar already polls every 30 seconds for other notifications.
- `manager` is referenced by application policies but is not created by the default `DatabaseSeeder`; configuration must offer roles that actually exist and surface the absence of the expected role.

## Goals

1. Make the inbound Resend setup explicit and testable, including the `email.received` subscription, signing secret, and delivery-response verification.
2. Let an authorized settings manager create, edit, and remove shared mailbox-to-role assignments.
3. Enforce role-only access consistently in inbox listing, direct message views, read/claim/reply actions, sender choices, and unread counts. Administrators retain access to all mail.
4. Show a live in-app unread count for each user's personal and role-assigned inboxes, without exposing another role's email count. Reading a shared message must not clear another role member's unread state.
5. Improve the inbox list so the user can identify which shared address received each message and filter by an accessible mailbox.

## Non-goals

- Polling Resend's API as a substitute for webhooks.
- Sending separate email, SMS, or push alerts to mailbox members; the requested notification is in-app.
- Changing DNS or Resend account settings from application code. Those require the account owner and production environment.
- Changing personal mailbox visibility or the existing outbound delivery tracking flow.

## Approaches

1. **Only repair webhook instructions and keep the current shared-address configuration.** This is the smallest change, but does not provide configurable role assignment or protect shared mail from other users.
2. **Store mailbox assignments in the existing Email system-setting JSON.** This avoids a migration but makes role relationships and mailbox-level updates less structured.
3. **Create a dedicated mailbox table (selected).** This gives each address an explicit role relationship and supports multiple group mailboxes with clear validation and access checks. The user selected this approach.

## Design

### Inbound delivery

Keep the existing signed Resend webhook flow. Update `RESEND_SETUP_GUIDE.md` to distinguish inbound receiving from outbound tracking and require `email.received` on the webhook configured for `https://sycharsuppliers.com/api/webhooks/resend`. Document that `RESEND_WEBHOOK_SECRET` must match that endpoint's signing secret, production config cache must be refreshed after changes, and the Resend delivery history must show a successful 2xx response.

Add focused coverage for the inbound payload, signature failures, duplicate delivery, and persistence when the receiving-detail API call fails. Preserve the existing behavior that a received event can still be logged from the webhook payload when the detail lookup is unavailable.

### Mailbox assignment and authorization

Add a `shared_mailboxes` table with a normalized unique email address, a foreign key to an existing Spatie role, and timestamps. Add per-user read receipts for shared messages, uniquely keyed by email log and user, so opening a shared message changes only that user's unread state. Administrators configure mailbox records in the Email section of System Settings. The form lists roles from the database, validates the selected role, and supports multiple addresses. Use the existing system-settings management authorization.

The `sales@sycharsuppliers.com` mailbox is configured manually for the `manager` role through this setting after deployment, as requested. Do not automatically seed this assignment. If the `manager` role does not exist in the deployed database, the settings UI must make that clear rather than silently granting access; the role must be created/seeded before assignment.

Use the mailbox table—not `MAIL_SHARED_ADDRESSES`—to grant inbound shared-mailbox visibility. A user can see a shared message only if they belong to the mailbox's assigned role; administrators can see all messages. Personal inbound messages remain visible to the matching user. Apply the same rules to list queries, policy checks, mark-read, claim, and replies. Shared-message reads use the per-user receipt; personal messages continue using `EmailLog.read_at`. Shared sender addresses available for compose/reply must also be limited to mailboxes the user can access. A non-admin can send from a shared address only after it has a mailbox-to-role assignment matching one of the user's roles. Until then, retain `MAIL_SHARED_ADDRESSES` as an outbound sender source for administrators only. Never use that environment variable to grant inbound or non-admin sender access.

Existing email logs remain keyed by their recipient address. Once an administrator assigns a mailbox to a role, eligible members can see matching historical messages. Until a shared address has a database assignment, only administrators can see its inbound mail or send from that shared address.

### Inbox and notification UI

Add a mailbox filter to the existing Inbox view and show the recipient mailbox on inbound rows. Keep existing Inbox/Sent behavior and unread styling.

Extend the existing 30-second communication summary polling with the current user's accessible unread-email count. Add a mail shortcut/count to the global communication bar that opens the inbox; keep email unread counts distinct from generic notifications. The Emails page continues showing its existing unread total, calculated with the same access and per-user read rules.

Illustrative presentation, using current application styling:

```text
Emails  [3]                         Compose
Inbox (3) | Sent
[All mailboxes v] [Search...]
From                    Subject                         To
Customer <...>          Question about sales            sales@sycharsuppliers.com
```

```text
System Settings > Email
Shared inboxes
Address                         Role              Actions
sales@sycharsuppliers.com       manager           Edit / Remove
[Add shared inbox]
```

### Verification

- Feature tests cover settings authorization/validation, role-scoped listing and direct access, read/reply restrictions, independent shared-mail read receipts, personal inbox behavior, and counts that do not leak other roles' mail.
- Existing Resend webhook and shared inbox tests remain green; add focused regression cases for inbound receipt and address assignment.
- Build and type-check the modified Inertia pages.
- After deployment, verify `email.received` is enabled in Resend, send a test email to `sales@sycharsuppliers.com`, confirm Resend records a successful webhook delivery, and confirm the message and unread indicator appear for manager users but not other roles. This live verification requires production dashboard/application access.

## Constraints and calls left to the builder

- Follow the application's Laravel, Inertia, React, Tailwind, and Spatie role patterns.
- Use the existing System Settings authorization and surface validation/lookup failures; do not silently fall back to access for all users.
- Preserve unrelated working-tree changes.
- After deployment, an administrator must assign `sales@sycharsuppliers.com` to the existing `manager` role in System Settings. Confirm the role exists before claiming the mailbox is ready.
