# Panaon Youth Portal — Capstone Defense Quick Guide

Use this as a study aid and speaking outline. It explains the system as it is
represented in the current repository. Adapt the wording to your approved
capstone title, research questions, methodology, and the version you will
actually demonstrate.

## 1. The system in one sentence

The Panaon Youth Portal is a role-based web information system that keeps youth
profiles and opportunity workflows together, helping youth discover jobs,
training, and scholarships while helping authorized municipal staff, barangay
representatives, and providers manage records, applications, and follow-up.

It supports OSY (Out-of-School Youth) as well as Regular youth; it is not an
OSY-only system.

## 2. A short opening statement

> Our capstone is the Panaon Youth Portal, a web-based system for organizing
> youth profiles and connecting profile information with employment, training,
> and scholarship opportunities. Youth can maintain a profile, browse
> opportunities, submit applications, and receive notifications. Authorized
> LYDO staff, SK Chairmen, and provider accounts have different tools for
> reviewing records, managing opportunities, and following application
> progress. The system uses PHP and a MySQL-compatible database. Its job-match
> score is calculated by PHP rules; optional Gemini services can help interpret
> equivalent skill terms or produce an explanation, but people make the
> decisions.

Do not present the opening as proof of measured impact. Describe what the
software does; use your study's own methods and results for claims about
effectiveness.

## 3. What problem it addresses and what it provides

The system is intended to give the youth-profile and opportunity workflows a
shared digital place instead of handling them as disconnected records and
processes. Its main capabilities are:

- Youth profile registration, review, verification, search, and maintenance.
- Job, vocational-training, and scholarship listings.
- Profile-to-job matching information and match explanations.
- Opportunity applications and application-status follow-up.
- Role-specific dashboards, reports, and data exports.
- In-app notifications, with optional email, SMS, and browser push delivery.
- Administrative functions such as provider review, SK account management,
  audit information, and system settings.

The system supports information management and follow-up. It does not guarantee
that a youth is eligible, gets hired, is admitted to training, or receives a
scholarship.

## 4. Users and their general purpose

These are broad descriptions, not a promise that every account can use every
page. Specific access is checked by role, account status, and workflow.

| User | General purpose |
|---|---|
| Youth | Create and maintain a profile, browse opportunities, apply, and review notifications and updates. |
| LYDO | Municipal administration of profiles, providers, opportunities, matching, communications, reports, settings, and SK accounts. |
| SK Chairman | Support youth-record review and verification within the account's permitted barangay scope. |
| Employer / PESO account | Manage permitted job-opening workflows and follow up on relevant applicants. |
| Training Provider / TESDA account | Manage permitted training or scholarship workflows and follow up on applicants. |

The current implementation uses role-specific authorization. In particular,
SK access is barangay-scoped, and provider accounts do not all have identical
listing permissions.

## 5. How a typical workflow works

1. **A youth creates an account and profile.** Contact verification may be
   required in the relevant signup flow. Verification confirms control of the
   contact method; it does not by itself prove identity or eligibility.
2. **An authorized person reviews information where the workflow requires it.**
   Account, profile, registration, and verification statuses are separate.
3. **A provider or LYDO publishes an opportunity.** Listings can represent
   jobs, training, or scholarships. Ownership, role, status, and other rules
   restrict who can manage a listing.
4. **The portal compares a youth profile with job requirements.** The rules
   produce a score and factor details. Automatic recalculation can be queued
   after relevant profile or opportunity changes.
5. **The youth chooses whether to apply.** A recommendation/match and an
   application are distinct: the match record has an application indicator.
6. **An authorized provider or staff member reviews the application and updates
   its workflow status.** A recorded status is system tracking, not independent
   proof of a real-world outcome.
7. **The portal supports follow-up.** Users may see in-app notifications,
   reports, dashboards, or exports. Email, SMS, push, and Gemini features
   depend on configuration and service availability.

### A simple data relationship

```text
User account ──has role──> Youth / LYDO / SK / Provider
                                  |
Youth profile ──compared with──> Opportunity
       |                              |
       └──────── Match / Application ─┘
                      |
              status and score

Notifications, reports, audit records, and optional AI insight
support communication and follow-up around these records.
```

In the runtime schema, profile and match tables retain the legacy names
`osy_profiles` and `osy_matches`. Those names do not mean the portal serves only
OSY. The application also applies schema updates at startup, so the SQL dump
alone may not show every runtime adjustment.

## 6. Matching and AI — explain this accurately

### What calculates the score?

PHP code in `Classes/Matching.php` calculates job-opening scores. It compares
profile information against the opportunity and combines seven equally
weighted factors:

1. Required skills
2. Profile relevance
3. Education level
4. Course or field of study
5. Certificates or licenses
6. Years of experience
7. Age range

The factor details explain what matched or was missing. When an opportunity
does not specify a requirement, the current calculation treats that factor as
matched. A missing profile field can affect a comparison; it is not proof that
the person lacks the real-world qualification. An under-minimum-age warning
also applies an additional score reduction/cap in the current logic.

The current score calculation is for **job openings**. The matcher returns no
score for non-job opportunity types; do not describe the same score as applying
to every training or scholarship listing.

### What does Gemini do?

Gemini is an optional supporting service with two distinct uses:

- It can help identify meaning-equivalent skill or profile terms during
  matching. PHP validates the response and calculates the score.
- It can generate a text explanation of why a stored match may align; that
  explanation can be cached on the match record.

If Gemini is unavailable, the system can use deterministic text/synonym
matching instead. Gemini does not decide eligibility, acceptance, hiring,
training completion, or scholarship awards. Its output can be incomplete or
wrong and needs human review.

**Defense-ready answer:** “The score is calculated by our PHP matching logic.
Gemini is an optional aid for semantic comparison and written explanations; it
does not make the final selection decision.”

## 7. Technologies, explained simply

| Technology | What it is | How this project uses it |
|---|---|---|
| PHP | Server-side programming language. It runs application logic on the web server. | Page handling, authentication, role checks, validation, business rules, matching, and JSON endpoints. |
| Object-oriented programming (OOP) | A way to organize code into classes that group related data and behavior. | Classes such as `User`, `OSYProfile`, `Opportunity`, `Matching`, `Notification`, and `Report` separate responsibilities. |
| MySQL / MariaDB | Relational database systems that store structured records in tables. | Stores accounts, profiles, opportunities, match/application records, notifications, settings, and logs. The PHP database class uses MySQLi and prepared statements. |
| HTML | Markup that describes page content and structure. | Forms, navigation, tables, dialogs, and page content. |
| CSS | Rules that control visual presentation. | Layout, colors, typography, and responsive presentation. |
| Tailwind CSS | A utility-first CSS framework: small classes are combined to style interface elements. | The current frontend source uses Tailwind CSS 4 and generates the bundled stylesheet. |
| JavaScript | Browser-side programming language. | Interactive forms and controls, asynchronous requests, dynamic listings, and dashboard charts. |
| ApexCharts | JavaScript charting library. | Renders dashboard charts when the chart code is loaded. |
| Apache | Web server software that receives browser requests and runs PHP. | Used by the Docker image; local setups can use Apache through XAMPP. |
| Composer | PHP dependency manager. | Installs PHP libraries, including the AWS SDK and Web Push library. |
| Docker | Packaging/runtime tool that runs an application with a defined environment. | Optional container setup; the repository includes a PHP/Apache application image and a local MySQL service definition. |
| Gemini API | External generative-AI service. | Optional semantic comparison support and match explanations, when configured. |
| Brevo / Semaphore / Web Push | External email, SMS, and browser-notification delivery mechanisms. | Optional notification channels; successful delivery requires correct configuration and cannot be inferred merely from code existing. |
| Cloudflare R2 (S3-compatible storage) | Remote object storage for files. | Optional upload storage mode, accessed using the AWS SDK. Local storage is also supported. |

**Version note:** The repository's Dockerfile currently selects PHP 8.5 with
Apache. `package.json` specifies Tailwind CSS 4.3.3. The included database
dump identifies MariaDB 10.4.32 as the export environment, while the
`docker-compose.yml` example starts MySQL 8.0. Describe those as repository
configuration examples, not proof of the exact software running during your
defense.

### Request flow in plain language

```text
Browser page
    ↓ HTTP request / JavaScript JSON request
PHP page or API endpoint
    ↓ checks session, role, input, and workflow rules
PHP class / service (for example Matching or Opportunity)
    ↓ reads or updates records
MySQL-compatible database
    ↓ optional call when configured
External service (Gemini, email, SMS, push, or remote file storage)
    ↓
PHP returns a page or JSON response to the browser
```

## 8. Database concepts worth knowing

- **User account**: who signs in, their role, status, and contact details.
- **Youth profile**: the youth's demographic, location, education, skills,
  interests, documents, and review state.
- **Opportunity**: a job, training program, or scholarship with a provider,
  requirements, slots/deadline, and status.
- **Required skills**: skill requirements associated with an opportunity.
- **Match/application**: the relationship between a profile and an opportunity,
  with score/status and an indicator distinguishing recommendation from
  application.
- **Notification**: a message record and its recipient/read state.
- **Audit/settings/reference data**: records that support administration and
  configuration.

The schema's `osy_*` names are legacy implementation terminology. Explain the
domain concept (youth profile or match) first, and mention the table name only
if asked about the implementation.

## 9. Security, privacy, and responsible use

The codebase includes session-based sign-in, role checks, password hashing,
prepared database statements, CSRF/form-token checks, contact verification
flows, account-status checks, and authorization-checked document routes.
Login failures are tracked for each username and browser/device context: five
incorrect credentials trigger a 15-minute cooldown shared across the
role-specific login pages. Describe these as safeguards implemented in
relevant flows, not a guarantee that every possible risk is eliminated.

For a defense:

- Do not display real passwords, API keys, private documents, or personal youth
  information. Use approved demo data and accounts.
- Avoid claiming legal/privacy compliance unless the team has evidence and
  approval for that claim.
- Explain that contact verification is not identity verification.
- Explain that matching supports human review rather than replacing it.
- If an email/SMS/push/AI service is not configured in the demo environment,
  state that plainly and show the in-app workflow instead.

## 10. Suggested live demonstration sequence

Use only a prepared demo account and synthetic/test records. Do not create,
delete, or send messages to real users during the defense.

1. Show the sign-in entry point and identify the role used for the demo.
2. Open the dashboard and explain that its counts come from stored system data.
3. Show a sample youth profile, pointing out profile type, skills/interests,
   and review/verification information. Do not expose unnecessary personal data.
4. Show a job listing and its stated requirements.
5. Show a match score with factor breakdown. Explain that the score ranks
   profile/listing alignment; it is not an eligibility or hiring decision.
6. If an approved application exists, show its application status separately
   from the recommendation score.
7. Show the relevant notification/report view. Clarify which integrations are
   actually enabled in this environment.
8. End by summarizing the value: centralized records, opportunity discovery,
   explainable rule-based comparison, and workflow follow-up.

If the live environment is unstable, use screenshots or a recorded, approved
demo prepared in advance. Do not claim a feature worked live if you only show a
mockup or screenshot.

## 11. Likely panel questions

### “What is the main purpose of the system?”

To organize youth-profile and opportunity workflows in one web portal and
support discovery, matching, application follow-up, and role-based
administration.

### “Who are the users?”

Youth, LYDO staff, SK Chairmen, employers/PESO, and training providers/TESDA.
Access differs by role and account status.

### “Is it only for out-of-school youth?”

No. OSY is one profile category. The system also represents Regular youth.
Some database/class names retain `OSY` for historical implementation reasons.

### “How does matching work?”

The PHP matcher compares a youth profile with job-opening requirements across
seven equally weighted factors and shows a score plus factor details. The score
is a decision-support signal, not a guarantee or final decision.

### “Is the matching AI?”

Not the score calculation itself. PHP calculates the score. Gemini may help
recognize semantic equivalents or write an explanation when configured, but
people make the decisions.

### “How is an application different from a match?”

A match is a comparison/recommendation between a profile and opportunity. An
application is an explicit action by the youth. The implementation stores an
indicator so the two are distinguishable.

### “What if the AI or an external provider is unavailable?”

Matching can fall back to deterministic text/synonym comparisons. External
notification delivery depends on service credentials and availability; the
portal's in-app workflow is separate from proof of email/SMS/push delivery.

### “What are the limitations?”

Results depend on the accuracy and completeness of profile and opportunity
data. Scores do not verify qualifications or predict hiring outcomes.
External services require configuration, and the role of each account is
restricted. A feature in the repository does not prove that it is enabled in
every deployment.

### “How do you know the system is effective?”

Use only the study's actual evaluation design, participants, instruments,
results, and analysis to answer. The codebase alone does not establish
effectiveness, user satisfaction, accuracy, time savings, or adoption. If asked
for those findings, present the team's measured results rather than inventing a
number.

## 12. Claims to avoid unless your study provides evidence

| Avoid saying | Safer, evidence-based wording |
|---|---|
| “The AI selects the best applicant.” | “The system presents a rule-based comparison; authorized people review applications and decide.” |
| “The match score proves the person is qualified.” | “The score reflects the profile data compared with the listing requirements.” |
| “The system guarantees employment/training/scholarships.” | “The system supports discovery and application follow-up; outcomes depend on the provider and applicant.” |
| “All youth in the municipality are included.” | “The system can store youth records; coverage must be established from the study data.” |
| “All notifications are delivered.” | “The portal supports in-app notifications and optional external channels when configured.” |
| “The system is completely secure / fully compliant.” | Describe the specific safeguards tested, and state that no system can be declared risk-free from code alone. |
| “The system improved processing by X%.” | State a measured figure only if your approved evaluation actually measured it. |

## 13. Before presenting

- Confirm the exact approved project title and objectives with the manuscript.
- Confirm which deployment and demo account you will use.
- Check that the demonstration data is synthetic or approved for presentation.
- Make sure the tested role can access every page in your planned walkthrough.
- Prepare screenshots or a backup demo if network, database, or external
  integrations are unavailable.
- Rehearse the distinction between profile, recommendation/match, application,
  and outcome.
- Use your actual Chapter 4 results for evaluation questions; do not substitute
  repository test results or sample-data counts for research findings.

## 14. Repository references

- [Full system guide](SYSTEM_GUIDE.md) — fuller explanation of roles, feature
  scope, workflows, data concepts, integrations, and limitations.
- [Security features by role](ROLE_BASED_SECURITY_GUIDE.md) — explains shared
  safeguards and the access boundaries for Youth, SK, LYDO, PESO, and TESDA.
- [Context diagram](../CONTEXT_DIAGRAM.md) — system boundary, roles, and
  external information flows.
- [Database schema dump](../database_dump.sql) — initial database schema and
  sample data; runtime schema updates may add or modify structures.
- [Matching implementation](../Classes/Matching.php) — score factors,
  calculation, and match operations.
- [Gemini match explanation endpoint](../api/ai_analyze_match.php) — on-demand
  explanation request and cached result flow.
- [Application initializer](../init.php) — configuration, database
  initialization, schema update, and core service setup.
- [Dockerfile](../Dockerfile), [Docker Compose configuration](../docker-compose.yml),
  [Composer dependencies](../composer.json), and [Node dependencies](../package.json)
  — environment and dependency examples.

