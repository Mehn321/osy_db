# Panaon Youth Portal — Complete System Guide

## What this guide is

This is the standalone explanation of the Panaon Youth Portal for an AI assistant, thesis writer, project stakeholder, or new team member. It is intentionally written so a reader can understand the system without opening source-code files. It describes the intended product, its known capabilities, its data concepts, and the limits of what can safely be claimed.

The guide reflects the project documentation and implementation inventory available when it was written. It cannot confirm what is currently deployed, what credentials or integrations are configured, or whether every screen is enabled in a particular environment. If a detail is not stated here, treat it as **not confirmed** rather than filling it in with an assumption. Do not require the user to open source files to understand the general system.

## 1. System identity and purpose

The **Panaon Youth Portal** is a web-based information system for profiling and supporting the broader youth population in the Municipality of Panaon. Out-of-School Youth (OSY) are an important population served, but they are **not the system's only target group**. The profile model includes both `OSY` and `Regular` youth categories.

The system brings together:

- Youth profile registration, review, verification, and maintenance.
- Job openings, vocational training programs, and scholarships.
- Skills- and eligibility-based comparisons between youth profiles and opportunities.
- Opportunity applications and follow-up status tracking.
- Official PESO job and TESDA training accounts and opportunity management.
- Notifications and administrative communication.
- Dashboards, filtered reports, and data exports.
- Account administration, verification, audit, and system settings.

Its purpose is to help youth discover opportunities and help authorized municipal staff, barangay representatives, employers, and training providers manage relevant records and follow-up. It is an information and workflow tool; it does not itself guarantee that a person qualifies, is selected, is hired, enrolls, completes training, or receives a scholarship. Authorized people make those decisions.

## 2. Important terms

| Term | Meaning in this guide |
|---|---|
| **Youth** | A person represented by a youth profile in the portal. This includes OSY and other youth profile categories represented by the system. |
| **OSY** | Out-of-School Youth. It is a youth profile type/category, not a synonym for every person served by the portal. |
| **Regular youth** | A separate profile type represented alongside OSY in the current data model. It does not imply a particular school, employment, or eligibility status unless the relevant record says so. |
| **User account** | Login identity with a system role and account status. Not every youth profile necessarily has the same account lifecycle as a provider or staff account. |
| **Provider** | An employer or training provider account that may publish opportunities after applicable approval. |
| **Opportunity** | A job opening, vocational training program, or scholarship listing. |
| **Match** | A stored comparison/link between a youth profile and an opportunity. It can contain a score, status, application marker, notes, and optional AI-generated insight. |
| **Application** | A youth's application to an opportunity. The current system can represent an application through a match record marked as an application. |
| **LYDO** | Local Youth Development Office. The municipal administrative role in the portal. |
| **SK Chairman** | Barangay-level youth representative role. Its access is scoped by role and barangay in the relevant workflows. |

## 3. People who use the system

The system defines these primary roles. The table describes their general purpose, not an exhaustive authorization matrix; access to a particular action can vary by workflow and account status.

| Role | Main responsibilities and typical capabilities |
|---|---|
| **Youth (`youth`)** | Register, verify contact details when required, maintain a profile, view opportunities, apply, review notifications, and manage account information. |
| **Employer (`employer`)** | Register as a provider, submit provider information/documents, manage job-opening listings allowed by the system, review relevant applicants, update application decisions where authorized, and use applicant communication/reporting features provided to the account. |
| **Training Provider (`training_provider`)** | Register and submit provider information/documents, manage vocational training and scholarship listings where allowed, review relevant applicants, manage training-related statuses, communicate with eligible applicants, and use provider reporting features. |
| **SK Chairman (`sk_chairman`)** | Support barangay-level youth registry and verification workflows, view youth records in the permitted barangay scope, and perform allowed review or update tasks. |
| **LYDO (`lydo`)** | Perform municipal administration: oversee youth records, profile review, verification, providers, opportunities, matching, communications, reports, SK accounts, and system settings, subject to feature-level access checks. |

The SQL dump also contains an `admin` role value, while the current user class names LYDO and the other four roles as its primary role constants. Do not assume `admin` is a separate current user experience or permission set without additional confirmation.

### Provider approval and scope

Provider access is limited to the two designated official accounts, `PESO` and `TESDA`; public provider registration is closed. PESO manages job openings, TESDA manages vocational training, and LYDO manages scholarships and municipal listings. Opportunity write paths check account status, official-provider identity, and ownership. The accounts are provisioned by `migrate.php` with generated temporary passwords stored as hashes in `users`; their Gmail aliases are `dummyseeker22+peso@gmail.com` and `dummyseeker22+tesda@gmail.com`, which both deliver to the same inbox. Provider registration paths reject all new provider accounts. The role-specific login pages are `pages/peso-login.php` and `pages/tesda-login.php`; each accepts only its matching account role. `pages/provider-login.php` remains a chooser, and the previous role-named login URLs redirect to their corresponding new pages. When provisioning runs, legacy provider-owned records are reassigned to the corresponding official account before obsolete provider users are removed.

Youth profiles now receive an automatic `Youth Eligibility Ended` status when the date of birth indicates that the person has reached age 31. Profiles with that status cannot submit new applications and are excluded from newly generated matches; their historical records remain available for reporting.

SK accounts can be managed by municipal staff and associated with a barangay. Barangay scoping matters: do not claim an SK Chairman can view or change youth records across all barangays.

## 4. Features explained

### 4.1 Youth registration, profiles, and identity documents

The portal has both self-service and staff-assisted profile workflows.

Profile records can contain:

- Name and contact details.
- Profile type, including OSY or Regular.
- Age or date of birth, gender, and civil status.
- Barangay/location.
- Education level and reason for not being in school, when applicable.
- Course or field of study and years of experience, when provided.
- Engagement or work/study status.
- Primary skill, other skills, and interests.
- Government-ID type/details and identity-document path.
- Profile image and certificates or supporting documents.
- Consent, profile status, registration status, verification status, review remarks, approver, and timestamps.

The exact fields available on a form can differ by registration or staff workflow. A blank field is not evidence that the person lacks that qualification. Profile data is used for discovery, reporting, matching, and follow-up; it is not itself an official determination of eligibility.

Youth account registration requires an email address, which is verified with a one-time code. A mobile number is optional; when supplied, it is also verified with a one-time code. Codes have an expiry, resend delay, and attempt limit. Contact verification proves control of that contact channel for the flow; it does not verify a person's identity, age, residence, or eligibility.

Profile workflows include creating, viewing, searching/filtering, editing, and deleting profiles, plus profile detail views. Image, government-ID, and certification uploads are supported in the profile service, with size/type checks in the upload flow. There are also profile document viewing workflows. The exact document types accepted can vary by upload purpose.

Profile states, account states, registration states, and identity/verification states are different. The profile schema includes categories such as:

- Profile type: `OSY`, `Regular`.
- Youth status: `Active`, `In Training`, `Employed`, `Inactive`.
- Registration: `Drafting`, `Submitted`, `Approved`.
- Verification: `Drafting`, `Pending`, `Verified`, `Action Required`.

These are schema values, not a guarantee that every screen offers every transition or that each transition is available to every role.

### 4.2 Youth registry, barangay workflows, and transfers

Staff-facing registry features allow authorized users to browse, search, filter, inspect, and maintain youth records. A barangay youth view supports SK-level work within the permitted location scope. LYDO also has youth profile and detail workflows.

The profile service includes barangay transfer requests and a review process for those requests. Do not present a transfer as complete until it has been approved and the profile/location state has actually changed.

### 4.3 Provider registration and approval

Employers and training providers have separate registration/login paths. Provider registration can collect account and organization details, provider type, contact information, and supporting provider documents. LYDO has provider approval workflows and can review or update account status and remarks.

Provider approval and opportunity publication are distinct:

1. A provider requests an account.
2. The account may remain pending until reviewed.
3. An authorized administrator approves, declines, or requests action as applicable.
4. An active provider can use only the opportunity features allowed for its role.

The presence of a registration screen does not mean a provider is already approved or that the account can publish immediately.

### 4.4 Opportunities: jobs, training, and scholarships

The portal supports three opportunity categories:

1. **Job Opening** — employment listings, potentially including employer, compensation, employment type, work schedule, experience requirements, education, course/field, skills, certifications, age range, location, slots, and deadline.
2. **Vocational Training** — training listings, potentially including provider, course, duration, modality, certification, benefits, skills, location, slots, and deadline.
3. **Scholarship** — financial/education listings, potentially including sponsor, coverage, eligibility requirements, benefits, location, slots, and deadline.

Opportunity screens include general browsing/management, job-opening views, training-program views, provider-specific listings, and create/edit/manage flows. Youth-facing opportunity views are intended to show available listings; some views may filter by listing status, profile, provider, or category.

Common listing fields are title, type, description, location, total slots, deadline, and status. `Open` means applications are being accepted; `Pending` and `Closed` are not open for applications. `Closed` means new applications are no longer accepted and does not mean the training has finished. The opportunity service can automatically close expired open listings when its query path invokes expiry handling. Training opportunities may also use `Training Started` (the program is underway) and `Training Completed` (the program is marked finished); these are distinct from an application being closed and from the status of an individual applicant.

The TESDA training-program form records a tuition fee; a fee of zero represents free training. Program ownership is taken from the signed-in official training-provider account rather than a manually entered provider/sponsor field. When the program changes to `Training Started`, accepted student records are advanced to `Training Started`. When TESDA marks it `Training Completed`, the workflow asks which started students passed: selected students receive `Training Completed`, and the remaining started students receive `Did Not Pass`.

Specific restrictions:

- Employers manage job openings, not training or scholarship listings.
- Training providers cannot manage job openings; training-provider paths support non-job opportunity types.
- LYDO can manage all supported opportunity types.
- Providers may update or delete only their own listings in relevant paths.
- Listings past their deadline may be closed by the application.

These are permissions on particular operations, not a claim that every role sees identical listing fields or pages.

### 4.5 Skills matching and ranking

The matching feature compares a youth profile with an opportunity and stores a match score and explanatory factors. The scoring implementation is deterministic PHP logic; it is not an AI model deciding the final score.

Job-opening scores use seven equally weighted factors: required skills, profile relevance, education level, course or field of study, certificates or licenses, years of experience, and age range. Requirements omitted by the provider are treated as matched within their factor; missing youth information for a stated requirement can lower the score and is not proof that the youth lacks the qualification. Employment type and location remain listing/profile information, not score factors.

The matching interface and related endpoints support retrieving match/profile/opportunity data, generating or recalculating matches/scores, viewing match factors, and updating match/application status. Automatic matching synchronization is enabled when no setting has been saved and can be turned off in LYDO Settings > Match Youth. When enabled, profile and opportunity changes are collected for up to 30 seconds and processed in grouped work; the worker submits at most 10 profile–opportunity comparisons per Gemini request. Persisted recommendation matches are generated for verified, eligible youth. The youth opportunity list also calculates a local rule-based percentage preview for each open job before application, so a new youth can see an estimate while background synchronization is pending; this page does not make a Gemini request for each job. A manual or scheduled recovery synchronization can also queue all profiles.

### 4.6 Applications and outcome tracking

A youth can apply to an opportunity. The matching layer can create a profile-opportunity match or convert/update an existing match into an application record. This avoids treating a recommendation and an application as the same thing: the record includes an `is_application` flag.

The portal includes opportunity application lists, applicant details, export paths, and status updates. Match/application statuses can include `Pending`, `Accepted`, `Rejected`, `Cancelled`, `Training Started`, `Training Completed`, `Did Not Pass`, `In Progress`, `Completed`, `Hired`, and `Fired`. Which statuses are valid depends on the opportunity and action; for example, job openings must not use training lifecycle statuses. For training, `Training Completed` and `Did Not Pass` are recorded together with the program completion workflow.

The portal records workflow state; it does not independently confirm that a hiring or training outcome happened in the real world.

The employer employment pipeline lists application records for the selected opportunity, not recommendation-only matches. For job applicants to an employer's own listing, the applicant detail view includes job-relevant profile information and offers certificate documents through an authorization-checked document route; government-ID data and unrelated youth survey information are not exposed in that view.

### 4.7 Gemini AI functions

The project has two distinct uses of Gemini:

1. **Semantic-equivalence assistance for matching.** The service can compare lists of youth skills/interests with opportunity requirements and return indexes for clear semantic equivalents. Background synchronization groups up to 10 profile–opportunity comparisons in one Gemini request. PHP validates the returned indexes and calculates the score itself. The AI is instructed not to infer qualifications unsupported by the profile. If the service is unavailable or its response is invalid, the application can fall back to non-semantic matching.
2. **Match explanation.** An authorized user can request a short explanation of why a profile and opportunity may align. The generated insight can be stored on the match and returned from cache on a later request.

Gemini does not make the final hiring, scholarship, provider-approval, identity-verification, or training-enrollment decision. Results can be incomplete or wrong and require human review. LYDO settings can manage multiple Gemini API keys; the service tries another configured key only after a quota/rate-limit response (HTTP 429). AI availability depends on a valid configuration/API key, network availability, and provider service.

AI usage metadata is logged (such as model, token counts, HTTP status, and success). This does not mean the usage log is a transcript of the full prompt or response.

### 4.8 Notifications and notification groups

Notifications provide system messages to youth, users, roles, barangays, match recipients, or selected recipients as supported by a specific workflow. Users can view notification lists and mark notifications read. The system includes notification templates with names, optional subjects, message bodies, delivery types, and template variables.

The codebase includes notification-group operations for saving/updating groups, managing members, retrieving group members, and deleting groups. Groups support selecting an audience; exact group eligibility and UI access are feature-specific.

Notification types in the schema include opportunity, match, system, and reminder. Notification delivery can involve in-app delivery and optional email, SMS, or push channels. A message being saved as a notification does not prove that an SMS/email/push was delivered. Channel success depends on setup and is tracked separately in relevant flows.

Provider notifications have additional authorization and policy checks. They can target eligible applicants or other permitted audiences for an owned opportunity, use supported purposes, and choose enabled channels. The service validates provider approval, opportunity ownership, audience eligibility, purpose, and opportunity-type restrictions.

### 4.9 Notification delivery channels

The portal's in-app communication feature is notification-based; direct user-to-user or staff-to-youth messaging is not part of the current application. Notifications can be delivered in-app and, where configured, through email, SMS, or push services. These outbound channels are notification delivery mechanisms and do not provide a direct-message inbox. Delivery requires external credentials and a valid deployment configuration.

### 4.10 Dashboards and dashboards by role

Dashboard views provide operational summaries. Depending on the role, data can include:

- Total youth/profile counts and status distributions.
- Total/open opportunities and recent opportunities.
- Match totals and pending/accepted match counts.
- Recent registrations.
- Skill distribution.
- Top matched youth or opportunities needing matching.
- Barangay-specific youth activity/statistics for SK workflows.
- Provider-specific listing and applicant/report statistics.

Dashboard metrics are database-derived summaries. They are not automatically research findings and should not be quoted in a thesis without an explicitly identified dataset, date range, and calculation method.

### 4.11 Reports and exports

Reporting features include youth/profile reports, opportunity reports, match reports/statistics, monthly registration/activity reports, and provider reports. Report queries support filters such as date range, barangay, gender, profile type, education, status, and verification state where applicable.

Exports include CSV report output, opportunity-application exports, provider reports, and an export to the official Panaon youth-profiling spreadsheet template. An export reflects the filtered data available at the time it is generated; it should not be treated as a permanent, automatically synchronized external dataset.

### 4.12 Account, authentication, and access

The portal has role-specific login paths for youth, LYDO, SK Chairman, and providers, plus logout and account/profile pages. Account logic includes registration, login, provider approval, login events, password reset, and email OTP verification for relevant workflows.

Security-related mechanisms represented in the project include password hashing, session-based authentication, role checks, form CSRF/nonces, verification-code expiry and attempt limits, login-context tracking, and account status checks. Exact enforcement depends on the operation. Do not claim that every endpoint has the same protection or that a feature is secure solely because a helper exists.

Account states include `Active`, `Pending`, `Declined`, `Suspended`, and `Action Required`; `is_active` is a separate field. An account's role, account status, youth-profile status, registration status, and verification status are independent concepts.

Authentication and account support also include password recovery, one-time-code verification, email OTP during applicable login flows, login-event recording, temporary-password handling for selected accounts, and trusted-device recognition. The codebase has two-factor-related data/settings as well; do not assume every role is required to use 2FA or that every account has the same verification sequence.

### 4.13 SK account administration

LYDO has a management area for SK Chairman accounts. The account can be associated with a barangay and supports barangay-scoped operations. The exact available account-creation and maintenance actions depend on the management workflow; the principal purpose is to enable authorized barangay representatives to participate in youth registry and verification work.

### 4.14 Settings, audit, help, and policy pages

Administrative settings pages manage available system-level values. Audit/log pages expose recorded administrative activity and login information where provided. Reference values support configurable lists such as government-ID types or other selection data.

The portal also includes informational pages such as About, Help Center, Contact Support, Terms of Service, and Privacy Policy. These explain or support use of the portal; their presence does not itself implement a separate support-ticket or legal-compliance platform.

### 4.15 Complete feature-area catalogue

The browser application is organized into these functional areas. This catalogue describes what the user-facing areas are for; the exact navigation and actions shown depend on role, account status, and configuration.

| Area | What it is for |
|---|---|
| Public information and help | About the portal, help content, contact/support information, terms, and privacy information. |
| Role-specific sign-in | Login entry points for youth, LYDO, SK Chairman, and provider accounts; session logout. |
| Youth account lifecycle | Youth signup, contact verification, login OTP verification where applicable, forgot-password flow, password reset, and account details. |
| Youth profile self-service | View/edit the youth's own profile, provide skills/interests and other profile information, and access relevant profile documents. |
| Staff youth registry | Search/list profiles, create profiles, inspect profile details, edit member/profile records, filter the registry, review verification, and handle permitted barangay-related workflows. |
| Barangay youth management | View the youth registry within the permitted barangay scope and support allowed profile verification/review. |
| Provider lifecycle | Employer/training-provider registration and login, provider document access, and LYDO provider approval/review. |
| Opportunity discovery and management | Browse opportunities; manage general listings, job openings, and training programs; view provider-owned listings; create/update/close supported listings. |
| Applications and matches | Review profile/opportunity matches, view match factors and application records, update eligible statuses, and export application information. |
| Communications | View notifications, mark notifications read, compose/broadcast notifications, manage templates and notification groups, and send provider-to-applicant notifications where authorized. |
| Dashboards | Review role-appropriate summary counts, recent activity, skill distributions, provider summaries, and barangay-level summaries. |
| Reports and exports | Generate filtered profile, opportunity, matching, and provider reports; export CSV, application, provider, or official youth-profiling spreadsheet data. |
| Administration | Manage SK Chairman accounts, system settings/reference data, and audit/login information exposed to authorized users. |
| Browser preferences and delivery setup | Update supported theme preference and manage browser push subscription/configuration where enabled. |

Behind these screens, the application has data/action endpoints for profiles, opportunities, applications, matching and score recalculation, AI match analysis, dashboard/report data, settings/system data, signup verification, notifications, form nonces, push subscriptions, theme updates, and background synchronization. An endpoint existing in the project does not mean it is a public third-party API; most are application-internal browser/background actions.

## 5. Main user journeys

### Youth journey

1. Create a youth account through signup.
2. Verify the email address; verify a mobile number too if one was provided.
3. Provide profile, demographic, education, location, skills, interests, and supporting-document information requested by the form.
4. Submit the profile for applicable review/verification.
5. View available job, training, and scholarship listings.
6. Review match information and apply to an opportunity of interest.
7. Receive notifications and review application or profile updates.
8. Review notification and account updates.

### Employer journey

1. Register an employer account and submit organization/provider details and required supporting documentation.
2. Wait for applicable account approval.
3. Once active, publish job openings with their requirements, location, slots, and deadline.
4. Review relevant matches and applications.
5. Update applicant decisions/statuses and communicate through permitted workflows.
6. Review available employer/provider reports and export relevant application data.

### Training provider journey

1. Register and submit training provider details and required documentation.
2. Wait for account approval.
3. Once active, publish vocational training and/or scholarship opportunities as allowed.
4. Review relevant applicants.
5. For training listings, manage applicable training lifecycle statuses.
6. Send allowed applicant notifications and review provider reporting.

### SK Chairman journey

1. Sign in through the SK role flow using an account associated with a barangay.
2. View the youth registry in the permitted locality scope.
3. Assist with profile review or verification steps available to the role.
4. See local dashboard/activity information and permitted notifications.

### LYDO journey

1. Sign in to the municipal administrative area.
2. Review dashboard and youth registry data.
3. Create or edit profiles, review verification, and manage permitted barangay transfer workflows.
4. Review provider registrations and approval/document information.
5. Create or oversee job, training, and scholarship listings.
6. Generate/review matches and application statuses.
7. Send notifications, manage templates/groups, and review communication/audit information.
8. Generate reports, export data, and maintain applicable system settings and SK accounts.

These are typical journeys, not a promise that every account can complete each step or that every transition is automatic.

## 6. Data concepts and relationships

The application’s central records can be understood as follows:

- **User account** identifies someone who signs in and has a role, status, contact information, and potentially provider or barangay information.
- **Youth profile** stores information about a youth independently from the account lifecycle. A profile can be OSY or Regular and includes demographic, location, education, skills/interests, documents, consent, and review states.
- **Provider profile** stores organization-specific information for employers and training providers, such as organization name, industry/specialization, address, website, hiring focus, or accreditation.
- **Opportunity** belongs to a type and has a provider/creator, requirements, lifecycle status, slot count, and deadline.
- **Required skills** associate one or more skill descriptions/importance levels with an opportunity.
- **Match/application** connects one youth profile to one opportunity and tracks score, status, application state, notes, and optional explanation.
- **Notification** records a message and type, with recipient/read information handled by relevant relationships.
- **Message** records direct communication and may track external delivery attempts.
- **Audit and AI-usage records** store selected system actions and AI request metadata.
- **Settings/reference values** support system configuration and reusable form options.

The runtime schema uses legacy table names including `osy_profiles` and `osy_matches`. Those names do not restrict the product to OSY. Some diagrams use alternate names such as `youth_profiles` and `youth_matches`, and some represent communication recipients differently. For understanding the product, use the concepts above; do not assume every diagram has been synchronized with the application.

## 7. Interfaces and technical shape

The application is a PHP/MySQL web application with server-rendered pages, browser-side JavaScript, and JSON/AJAX endpoints. Its main conceptual layers are:

1. **Pages** — browser experiences for youth, providers, SK, and LYDO.
2. **Endpoints** — data retrieval and actions used by browser features, including signup verification, profile/opportunity/matching/report data, notifications, settings, push subscriptions, and status updates.
3. **Domain services/classes** — application logic for users, profiles, opportunities, matching, notifications, reports, dashboards, email, SMS, push, audit, and Gemini.
4. **MySQL database** — accounts, profiles, opportunities, matches, notifications, logs, settings, and reference information.
5. **External services** — Gemini, email, SMS, and browser push, when configured.

The repository includes both implemented endpoints and an API structure example describing a proposed/future endpoint layout. A URL or payload shown only in a proposed API example is not necessarily a live endpoint.

## 8. AI and matching: exact distinction

Do not conflate the following:

| Function | What it does | What it does not do |
|---|---|---|
| Rule-based matcher | Compares profile data with configured listing requirements, builds factors, calculates a weighted score, and stores/retrieves match/application data. | It does not guarantee job eligibility or a hiring/training/scholarship outcome. |
| Gemini semantic matching | May compare up to 10 profile–opportunity pairs in one request and identify clear meaning-equivalent skills; PHP validates the indexes and calculates the score. | It should not create unsupported qualifications or independently decide who is eligible. |
| Gemini match explanation | Generates a text explanation of apparent profile/listing alignment and may cache it on a match. | It is not a verified assessment and is not a human decision. |
| AI usage logging | Tracks request metadata such as model, token counts, HTTP status, and success. | It does not imply a complete transcript or prove AI accuracy. |

Semantic comparison and explanation generation depend on Gemini configuration and network/service availability. When semantic matching fails, the system can fall back to text-based comparisons. A successful response is not a substitute for human review.

Match-score synchronization uses a durable database queue. Saving a youth profile queues a recalculation for that youth; creating or updating an opportunity, or changing its required skills, queues recalculations for all youth profiles. Queue workers start immediately after changes and use a database lock to avoid overlapping workers. If a worker cannot start or work fails, queued jobs remain available for retry. The Docker background scheduler checks the queue every five minutes and processes queued work; it does not enqueue a periodic full recalculation or retry fallback matches when the queue is empty. Non-Docker deployments should schedule `php api/background_global_sync.php --automatic` regularly for queue recovery. A full recalculation remains available through the LYDO matching controls.

## 9. Communications and external integrations

- **In-app notifications:** Stored and displayed in the portal, with read tracking.
- **Email:** Used by verification and communication workflows when configured.
- **SMS:** Used by contact verification and optional message/notification delivery through Semaphore when configured.
- **Web push:** The portal includes endpoints for subscribing, removing subscriptions, retrieving push configuration, and dispatching unread notifications. Delivery depends on valid keys, browser permission, and deployment setup.
- **Gemini:** Used for semantic comparisons and match explanations when an API key and network access are available.
- **Spreadsheet export:** Generates youth profiling data using a Panaon workbook template.

The existence of a service class or endpoint means the code has an integration path; it does not prove a live external service is configured, reachable, or successful. Documentation and AI prompts must never include real secrets or unnecessary personally identifiable information.

## 10. What the system does not establish

Do not claim any of the following unless separate evidence is supplied:

- That every youth profile is OSY or that the system is only for OSY.
- That every person in the municipality is registered or represented.
- That AI determines the final score, eligibility, hiring, admission, or scholarship decision.
- That a high match score guarantees a positive outcome.
- That an application, match, acceptance, or status change proves a real-world employment or training result.
- That SMS, email, push, Gemini, or any other external integration is configured in every environment.
- That every documented screen is accessible to every role.
- That all data is current, complete, independently verified, or production data.
- That sample data, demonstration accounts, or older README metrics are research findings.
- That a test suite covers every workflow or certifies the whole system.
- That the ERD/DBML files are identical to the runtime database.
- That the system is compliant with any law, policy, or institutional standard solely because it has privacy/security pages or security-related code.

## 11. Known documentation and naming cautions

The repository has legacy and design material that may use older product names, schema concepts, example credentials, or hypothetical API paths. The current product scope is broad youth profiling and opportunity support, although several technical identifiers retain OSY terminology.

For AI-generated answers, use these rules:

1. Treat this guide as the primary product explanation.
2. Keep the distinction between the **product concept** (youth broadly, including OSY and Regular youth) and **legacy implementation names** (`osy_profiles`, `osy_matches`, `getTotalOSY`, or `OSYProfile`).
3. If this guide does not establish a specific behavior, say **not confirmed in this guide**. Do not invent a behavior or silently expand a feature.
4. If the user supplies newer details, prefer those for the stated project revision and clearly note any conflict with this baseline.
5. Distinguish implemented capability, configuration-dependent integration, planned/documented-only behavior, and unverified deployment behavior.
6. For thesis writing, never invent study results, metrics, references, citations, or methodology. Preserve the researcher’s meaning and identify claims needing the researcher/adviser’s confirmation.

## 12. Thesis-alignment workflow for an AI assistant

When given a thesis excerpt:

1. Extract each factual statement about users, system purpose, features, workflow, data, matching, results, or performance.
2. Compare the statement against the explanations in this guide.
3. Label it **Aligned**, **Partially aligned**, **Not supported by this guide**, or **Needs researcher confirmation**.
4. Explain the mismatch in plain language and propose a correction that uses only facts stated here or supplied by the user.
5. Separate the implemented system description from research methodology and actual study findings.
6. Do not require the user to open source-code files. If additional detail is essential, ask the user to provide the fact or material needed.

Recommended response format:

| Thesis claim | What this guide says | Status | Suggested revision or question |
|---|---|---|---|
| Quote or summarize one claim | Relevant system fact | Aligned / Partially aligned / Not supported / Needs confirmation | Evidence-based wording or a focused question |

Example request the user can give an AI:

> Use the Panaon Youth Portal system guide as your system reference. Compare my thesis excerpt with the guide, identify every mismatch or unsupported claim, and suggest academic wording that is faithful to the guide. Do not invent features, citations, statistics, study results, or technical details. If the guide does not establish a fact, label it as needing confirmation instead of guessing.

## 13. Compact system summary for AI context

The Panaon Youth Portal is a PHP/MySQL municipal web system for profiling and supporting youth broadly, including OSY and Regular youth. Youth can register, maintain profiles, verify contact channels where prompted, discover job/training/scholarship opportunities, see a rule-based job-match percentage preview before applying, apply, receive notifications, and use communication/account features where enabled. Employers can manage job listings; training providers can manage training and scholarship listings after applicable approval. LYDO administers municipal records, providers, opportunities, matching, reports, communications, settings, and SK accounts. SK Chairmen support barangay-scoped registry and verification work. The portal compares profile information with opportunity requirements through a PHP rule-based matcher; optional Gemini services can batch semantic skill comparisons and generate explanations, but do not make final decisions. Applications, statuses, communications, dashboards, reports, and exports support follow-up. Integration availability, role permissions, exact deployment behavior, and research outcomes must not be assumed beyond what this guide states.

## 14. Maintenance note

This guide is the reusable product-context document. Update it when the product scope, roles, workflows, features, matching rules, integrations, or status meanings change. Keep the compact summary in Section 13 consistent with the detailed sections so an AI that receives only the short summary still gets the essential system scope and limitations.
