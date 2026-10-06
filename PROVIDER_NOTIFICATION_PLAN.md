# Provider Notifications Implementation Plan

## Goal

Give approved opportunity providers email, SMS, and app push/in-app notification delivery, using the existing notification services while keeping provider communication limited to purposes related to the provider's own jobs, training programs, and applicants. LYDO retains its broad administrative announcement workflow.

## Current State

- `Classes/EmailService.php` sends email through Brevo; `Classes/SmsService.php` sends SMS through the configured Semaphore or Traccar gateway.
- `Classes/TraccarNotificationService.php` stores app notifications and has a provider sender method.
- `api/send_notification.php` already handles the three channels but does not enforce a sender role before processing LYDO-style broad recipient groups.
- `api/send_traccar_notification.php` permits providers, but accepts profile IDs without proving they applied to one of that provider's opportunities.
- `pages/notifications.php` is LYDO-only and offers all-youth, status-group, and arbitrary individual targeting.
- Providers review applications in `pages/opportunity-applications.php`. Youth applications trigger an in-app notification to the opportunity's provider in `api/apply_to_opportunity.php`.
- Provider role names vary by feature (`provider`, `employer`, and `training_provider`); role normalization and approval checks need to be explicit in the implementation.

## Implementation Status

- Provider messages are sent from the selected owned-opportunity applications view, not from the LYDO broadcast page.
- Provider audiences are limited to explicitly marked applications or verified youth with a 70%+ match for that provider's open opportunity.
- Providers select a purpose that is validated against the audience and opportunity type: application update, interview invitation, information request, training details, scholarship details, or job opportunity outreach.
- `osy_matches.is_application` distinguishes submissions from recommendations. The migration is `migrate_provider_application_marker.php`; it marks historical decided rows as applications and leaves ambiguous legacy `Pending` rows unclassified.
- Provider sends use a dedicated endpoint, validate all recipients before delivery, and report in-system, app, email, and SMS outcomes separately.
- The selected purpose is included in the provider notification audit record.
- LYDO's broad sender is LYDO-only. The raw-ID Traccar sender is unavailable to providers; they must use the opportunity-scoped flow.

## Provider-Specific Purpose and Boundaries

Provider communication is transactional and opportunity-scoped, not an administrative broadcast:

- **Application updates:** Notify applicants for one of the sender's owned opportunities about application progress or a decision.
- **Interview invitations:** Available only for job applicants; share interview timing or next steps.
- **Training details:** Available only for vocational training applicants; share program enrollment or start information.
- **Scholarship details:** Available only for scholarship applicants; share eligibility, funding, or next-step information.
- **Information requests:** Ask applicants for additional information required to review their application.
- **Applicant follow-up:** Let a provider send a message to one or more applicants attached to a selected owned opportunity. Do not expose unrelated youth, all-youth lists, barangay-wide lists, or LYDO staff targeting.
- **Opportunity outreach:** Notify eligible/matched youth about an owned open job opportunity. Candidate selection must come from that opportunity's match records and approved targeting rules, never a caller-supplied arbitrary profile list.
- **Channel behavior:** In-app/app push is the durable inbox record; email and SMS are selectable delivery channels for the relevant provider workflow. Use recipient contact preferences/consent when available, and report skipped/missing contact details and per-channel failures.
- **Role separation:** LYDO continues to handle system notices, approvals, policy announcements, and broad youth/staff broadcasts. Providers cannot send those categories or impersonate LYDO.

## Phased Work

### 1. Confirm workflow and recipient identity

- Verify the canonical provider roles, approval/status fields, provider-to-opportunity ownership key, and youth profile-to-user/contact mapping from the live schema and current authorization helpers.
- **Resolved:** providers may send opportunity outreach to verified matched youth who have not applied, only for their own open opportunity at a match score of 70% or higher. Applicant messages remain restricted to explicitly marked applications.
- Email and SMS are opt-in per send through unchecked-by-default channel choices; in-app inbox and app notification are enabled by default. A persistent recipient-preference model is not currently used by this flow.

### 2. Define provider notification actions

- Add a provider-facing communications surface from the owned-opportunity/application workflow, not by exposing the LYDO Notifications page.
- Support a selected opportunity, purpose choices appropriate to the audience and opportunity type, provider-composed message content, and delivery channel toggles.
- Include useful event data in templates, such as youth name, opportunity title, provider name, application status, and interview details; validate output separately for plain-text SMS and HTML email.

### 3. Enforce authorization in the backend

- Keep LYDO broadcast behavior behind an explicit LYDO-only authorization check in its endpoint.
- Add provider-specific send handling with an explicit role allowlist and active/approved provider check.
- Resolve recipients on the server from the selected opportunity and verify ownership for every request. For applicant messages, require a matching application; for outreach, require permitted match/eligibility records.
- Enforce CSRF/nonces, purpose/audience/opportunity compatibility, rate/recipient limits, content validation, and safe handling of invalid or duplicate recipient IDs.
- Do not reuse the current raw-ID Traccar path for provider sends unless it gains the same opportunity ownership and recipient relationship checks.

### 4. Deliver, persist, and report

- Reuse `EmailService`, `SmsService`, and `TraccarNotificationService` behind a shared delivery coordinator or narrowly scoped provider service.
- Record the selected purpose, audience, recipient match IDs, selected channels, and aggregate channel outcomes in the provider audit event. Keep in-app delivery as the inbox source of truth.
- Return counts for delivered, failed, skipped, and unavailable channels; avoid reporting total success when every selected external channel failed.
- Ensure in-app records resolve recipient user IDs consistently; Traccar records currently use OSY profile IDs, so do not mix those IDs with `users.id`.

### 5. Test and roll out

- Authorization tests: unapproved provider, LYDO-only categories, other provider's opportunity, non-applicant, arbitrary profile IDs, and invalid purpose are rejected.
- Audience tests: only applicants/matches for the owned opportunity are included; empty and duplicate audiences behave safely.
- Delivery tests: each channel independently succeeds/fails, missing contact info is reported, and message rendering is safe for HTML and SMS.
- Workflow tests: application submitted, status changed, interview/follow-up sent, and opportunity outreach create the expected inbox records and audit trail.
- Manually verify provider and LYDO screens remain distinct and that existing LYDO broadcast targeting is unchanged apart from server-side role enforcement.

## Acceptance Criteria

- An approved provider can send relevant messages through email, SMS, and app push/in-app from their own opportunity/applicant workflow.
- Providers can reach only applicants or explicitly permitted matched youth associated with their own opportunities.
- Providers cannot use LYDO's broad targeting, send system/admin notices, or target recipients by manipulating request parameters.
- Channel outcomes are visible and auditable per recipient; LYDO's existing communication workflow continues to work.

## Remaining Operational Note

The existing Traccar app channel stores notifications for app retrieval. True operating-system push delivery still depends on whatever push transport the mobile app is configured to use; this implementation matches the existing LYDO app-notification behavior and does not add a new push vendor.
