# Board Governance Platform

## Architecture

The application extends the existing Laravel 13, Fortify, Inertia, and React
starter kit. Fortify remains the authentication system. Laravel policies/gates
enforce permissions on routes and queries; React visibility checks are only a
navigation and usability layer.

## Database relationships

```mermaid
erDiagram
    USERS ||--o| BOARD_MEMBERS : "linked by email/user_id"
    ROLES ||--o{ PERMISSION_ROLE : grants
    PERMISSIONS ||--o{ PERMISSION_ROLE : assigned
    USERS ||--o{ BOARD_MEETINGS : "secretary"
    BOARD_COMMITTEES ||--o{ BOARD_MEETINGS : schedules
    BOARD_MEMBERS ||--o{ BOARD_COMMITTEES : chairs
    BOARD_COMMITTEES ||--o{ BOARD_COMMITTEE_MEMBERS : contains
    BOARD_MEMBERS ||--o{ BOARD_COMMITTEE_MEMBERS : joins
    BOARD_MEETINGS ||--o{ MEETING_PARTICIPANTS : invites
    BOARD_MEMBERS ||--o{ MEETING_PARTICIPANTS : invited
    BOARD_MEETINGS ||--o{ MEETING_AGENDAS : contains
    BOARD_MEMBERS ||--o{ MEETING_AGENDAS : presents
    BOARD_MEETINGS ||--o{ BOARD_DOCUMENTS : stores
    MEETING_AGENDAS ||--o{ BOARD_DOCUMENTS : supports
    BOARD_MEETINGS ||--o{ MEETING_ATTENDANCE : records
    BOARD_MEMBERS ||--o{ MEETING_ATTENDANCE : attends
    BOARD_MEETINGS ||--o| MEETING_MINUTES : documents
    MEETING_MINUTES ||--o{ MEETING_MINUTE_VERSIONS : versions
    MEETING_MINUTES ||--o{ MEETING_MINUTE_APPROVALS : reviews
    BOARD_MEETINGS ||--o{ BOARD_RESOLUTIONS : decides
    MEETING_AGENDAS ||--o{ BOARD_RESOLUTIONS : originates
    BOARD_RESOLUTIONS ||--o{ ACTION_ITEMS : implemented_by
    BOARD_MEETINGS ||--o{ ACTION_ITEMS : assigns
    ACTION_ITEMS ||--o{ ACTION_PROGRESS_UPDATES : tracks
    USERS ||--o{ ACTION_ITEMS : responsible
    USERS ||--o{ NOTIFICATIONS : receives
    USERS ||--o{ ACTIVITY_LOGS : performs
```

Committee membership has `joined_at` and `left_at` timestamps so historical
membership is retained. Meeting attendance is retained independently from
current member status. Documents are stored on Laravel's private `local` disk;
downloads are authorized and audited rather than served from a public URL.
`reference_sequences` serializes reference number allocation per prefix/year.

## Implemented workflows

- Role/permission management for the configured governance roles.
- Admin-only Roles & Users page for creating Admin accounts and Board Member
  accounts; member profiles and accounts are linked at creation.
- Meeting scheduling, invitations, database notifications, and provider-independent email delivery.
- Committees and dated committee membership history.
- Ordered meeting agenda items and discussion status.
- Private meeting paper upload, confidentiality restrictions, and audit logs.
- Attendance registers.
- Versioned minutes with submission, separate review, and post-approval lock.
- Resolutions and linked action assignments.
- Action progress history and independent completion verification.
- Dynamic role-scoped dashboard, calendar, global search, reports, CSV export,
  in-app notifications, scheduled reminders, and read-only audit log.

The platform deliberately does not enforce a fixed quorum threshold. Configure
governance rules before adding quorum validation.

## Operations

Assign roles only to an existing account from a trusted console:

```powershell
php artisan board:assign-role user@example.com board_secretary
php artisan board:assign-role admin@example.com system_administrator
```

The `/board/members` Roles & Users page is restricted to Admin accounts and
offers only the Admin and Board Member roles for new accounts. An Admin sets
the initial password during account creation.

The system-administrator assignment asks for confirmation; use `--force` only
in a controlled deployment process. Configure a scheduler to run
`php artisan schedule:run` every minute for daily reminders. The database
notification channel is enabled. Creating a meeting records one private email
notification per selected chairperson account, skips missing, invalid, and
duplicate addresses, and queues delivery after the meeting transaction commits.
Delivery failures remain attached to the saved meeting and do not roll it back.

System administrators with `email.manage` can configure sending accounts at
`/admin/email`. SMTP connections support a configurable host, port, TLS mode,
and credentials; Microsoft Graph uses OAuth 2.0 client credentials; Gmail uses
the Gmail API with an OAuth refresh token. The administrator chooses one
enabled primary connection; additional connections can be retained and
selected as primary when needed. The page provides connection checks, an
explicit single-recipient test email, delivery history, and retry for failed
meeting notifications. Recipient domains never determine the sending provider.

Provider credentials are encrypted in the database with Laravel's application
key and are never returned to the browser or written to application logs.
Protect `APP_KEY` and database backups; changing the key invalidates stored
provider credentials and requires them to be entered again. Microsoft Graph
requires an Entra application with admin-consented `Mail.Send` application
permission and a permitted sender mailbox. Gmail requires Gmail API access and
a refresh token authorized for the sender mailbox. SMTP settings and
credentials must come from the approved sending provider; use TLS/SSL where
supported. Recipient mail providers do not need to be configured individually.

For background delivery, use a persistent queue driver such as `database` or
`redis` for `QUEUE_CONNECTION` and keep a queue worker running with
`php artisan queue:work`. With `QUEUE_CONNECTION=sync`, notification attempts
run in the meeting-creation request; SMTP/API failures are recorded without
undoing the saved meeting. Test messages are sent only when an administrator
explicitly enters a recipient and requests a test.

## Remaining production work

Before production rollout, confirm department master data, invitation response
notifications, quorum rules, document retention/version replacement
requirements, PDF generation/export needs, database backup policy, and
notification/email operations. Additional governance workflows and end-to-end
security/UX testing should be completed against EEC's actual policies and
deployment environment.
