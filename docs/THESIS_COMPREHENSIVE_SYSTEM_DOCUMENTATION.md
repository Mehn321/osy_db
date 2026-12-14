# Integrated Web-Based Information System for Youth Profiling and Skills Matching
## Comprehensive System, Process, and Page-by-Page Architectural Reference for Academic Research & Thesis Papers

> **Official Deployment Context**: Local Youth Development Office (LYDO), Municipality of Panaon, Province of Misamis Occidental, Philippines  
> **Target Population**: Youth aged 15–30 (Katipunan ng Kabataan demographic), covering all 16 Barangays, with dedicated mechanisms for Out-of-School Youth (OSY) and In-School/Regular Youth  
> **Key Institutional Stakeholders**: Local Youth Development Office (LYDO Admin), Sangguniang Kabataan (SK Chairmen), Public Employment Service Office (PESO / Official Employer), Technical Education and Skills Development Authority (TESDA / Official Training Provider), Registered Youth  
> **Primary Purpose of this Document**: To serve as an authoritative, exhaustive system specification for AI assistants and academic researchers drafting thesis manuscripts (Chapters 1 to 5: Background, System Architecture, Functional Requirements, Software Engineering Methodology, Database Design, System Implementation, and Testing).

---

## TABLE OF CONTENTS
1. [Executive Summary & Institutional Context](#1-executive-summary--institutional-context)
2. [High-Level Architecture & Technical Stack](#2-high-level-architecture--technical-stack)
3. [Core Domain Concepts & State Lifecycles](#3-core-domain-concepts--state-lifecycles)
4. [Dual-Engine Skills Matching Architecture](#4-dual-engine-skills-matching-architecture)
5. [Multi-Channel Communication Subsystem](#5-multi-channel-communication-subsystem)
6. [Exhaustive Page-by-Page Process & Feature Breakdown](#6-exhaustive-page-by-page-process--feature-breakdown)
   - [6.1 Public & Unauthenticated Pages](#61-public--unauthenticated-pages)
   - [6.2 Authentication, Verification & Identity Management](#62-authentication-verification--identity-management)
   - [6.3 Youth Self-Service Portal](#63-youth-self-service-portal)
   - [6.4 Official Provider Portals (PESO & TESDA)](#64-official-provider-portals-peso--tesda)
   - [6.5 Sangguniang Kabataan (SK) Barangay Portal](#65-sangguniang-kabataan-sk-barangay-portal)
   - [6.6 LYDO Municipal Administrative Portal](#66-lydo-municipal-administrative-portal)
   - [6.7 Document & Secure Asset Handlers](#67-document--secure-asset-handlers)
   - [6.8 Data Exporters & Template Handlers](#68-data-exporters--template-handlers)
7. [Backend API Endpoints Reference Matrix](#7-backend-api-endpoints-reference-matrix)
8. [Database Schema & Data Model](#8-database-schema--data-model)
9. [Academic & Thesis Writing Guidelines for AI Assistants](#9-academic--thesis-writing-guidelines-for-ai-assistants)

---

## 1. EXECUTIVE SUMMARY & INSTITUTIONAL CONTEXT

The **Integrated Web-Based Information System for Youth Profiling and Skills Matching** (also officially known as the **Panaon Youth Portal** / **Municipal Katipunan ng Kabataan (KK) Profiling System**) is an enterprise municipal e-governance platform developed for the Municipality of Panaon, Misamis Occidental, Philippines.

### 1.1 The Problem Statement
Local Youth Development Offices (LYDO) and Sangguniang Kabataan (SK) councils in Philippine local government units (LGUs) historically rely on manual paper surveys, unstandardized Google Forms, or disconnected physical registries to profile youth residents. This fragmented data model causes:
1. Delayed Katipunan ng Kabataan (KK) demographic profiling as mandated by Republic Act No. 10742 (Sangguniang Kabataan Reform Act of 2015).
2. Poor tracking of Out-of-School Youth (OSY) who require targeted intervention programs.
3. Inefficient, manual dissemination of livelihood, vocational training, and employment opportunities from government bodies such as the Public Employment Service Office (PESO) and Technical Education and Skills Development Authority (TESDA).
4. Subjective, non-standardized candidate selection that fails to align youth skills, educational attainment, and geographic proximity with opportunity prerequisites.

### 1.2 System Scope & Solution
The system provides a centralized, multi-role web platform that:
- **Digitizes KK Profiling**: Standardizes demographic, educational, socio-economic, skills, and civil status profiling across Panaon's 16 official barangays (*Baga, Bangko, Camanucan, Dela Paz, Lutao, Magsaysay, Map-an, Mohon, Poblacion, Punta, Salimpuno, San Andres, San Juan, San Roque, Sumasap, and Villalin*).
- **Enforces Decentralized Governance**: Implements a two-tiered verification workflow where barangay SK Chairmen validate resident youth profiles and government IDs within their geographic jurisdiction before municipal consolidation by LYDO.
- **Automates Skills & Opportunity Matching**: Deploys a hybrid matching engine combining a 100-point deterministic mathematical algorithm with Google Gemini AI semantic understanding to connect youth to jobs, vocational courses, and municipal scholarships.
- **Manages Institutional Providers**: Integrates official accounts for PESO (handling job vacancies) and TESDA (handling vocational training programs) with application status tracking and cohort progress monitoring.
- **Enables Omnichannel Communication**: Connects youth to opportunities via in-app notifications, Brevo transactional email, Semaphore SMS broadcasting, and browser Web Push alerts.

---

## 2. HIGH-LEVEL ARCHITECTURE & TECHNICAL STACK

The system follows a classical Object-Oriented MVC/Service-Layer Pattern in PHP, backed by a relational MySQL database and modern front-end technologies:

```
┌────────────────────────────────────────────────────────────────────────┐
│                        CLIENT / PRESENTATION LAYER                     │
│  - Tailwind CSS 3.x (Responsive, Utility-First UI)                     │
│  - Material Symbols (Icons) & Custom Modal/Debounce JavaScript         │
│  - Service Worker (sw.js) for Web Push Notifications                   │
└───────────────────────────────────┬────────────────────────────────────┘
                                    │ HTTP / HTTPS (AJAX, JSON, Multi-part Form)
┌───────────────────────────────────▼────────────────────────────────────┐
│                       APPLICATION & ROUTING LAYER                      │
│  - Modular Page Controllers: pages/*.php                               │
│  - RESTful AJAX Endpoints: api/*.php                                   │
│  - Middleware: includes/access_control.php, rate_limit.php             │
│  - Token / Nonce Validation: CSRF Protection & Form Nonce Guard        │
└───────────────────────────────────┬────────────────────────────────────┘
                                    │
┌───────────────────────────────────▼────────────────────────────────────┐
│                       DOMAIN SERVICES & BUSINESS LOGIC                 │
│  - User.php (Auth, Sessions, OTP, Role Profiles)                       │
│  - OSYProfile.php (KK Profiles, Identity Validation, Transfers)        │
│  - Opportunity.php (Jobs, Vocational Training, Scholarships)           │
│  - Matching.php (100-pt Deterministic Scoring + Factor Matrix)         │
│  - MatchingSyncQueue.php (Durable DB queue + Async background worker)  │
│  - GeminiService.php (Interactions API / Semantic Equivalence)         │
│  - Notification.php & ProviderNotificationService.php                  │
│  - EmailService.php (Brevo SMTP/API) & SmsService.php (Semaphore)     │
│  - PushNotificationService.php (Web Push / VAPID protocol)             │
│  - AuditLog.php (Immutable governance trail)                           │
│  - PanaonYouthProfilingExport.php (Excel / CSV Spreadsheet generator)  │
└───────────────────────────────────┬────────────────────────────────────┘
                                    │
┌───────────────────────────────────▼────────────────────────────────────┐
│                           PERSISTENCE LAYER                            │
│  - MySQL 5.7+ / MariaDB 10.4+ (InnoDB Engine, utf8mb4)                 │
│  - Relational Schema: users, osy_profiles, opportunities, osy_matches,  │
│    opportunity_required_skills, notifications, audit_logs, etc.        │
└────────────────────────────────────────────────────────────────────────┘
```

### Technical Specifications
- **Programming Language**: PHP 8.1+ / 7.4+ Object-Oriented Architecture (strict typing, prepared statements).
- **Database**: MySQL / MariaDB using PHP PDO / MySQLi prepared statements preventing SQL Injection.
- **Styling**: Tailwind CSS with custom Design System variables (`assets/css/design-system.css`) and responsive layout.
- **Authentication**: Session-based authentication with role-separated entry points, bcrypt password hashing, and contact verification (OTP).
- **External APIs**:
  - *Google Gemini API*: Semantic skills matching and contextual qualitative analysis.
  - *Brevo API / SMTP*: Email notifications, account recovery, and login OTPs.
  - *Semaphore API*: SMS alerts and verification tokens.
  - *Web Push Protocol*: VAPID-based browser push alerts via service worker (`sw.js`).

---

## 3. CORE DOMAIN CONCEPTS & STATE LIFECYCLES

Understanding the separation of concepts is essential for academic research:

### 3.1 Profile Category vs. User Account
- **User Account (`users`)**: Represents a login credential in the system (Youth, LYDO Admin, SK Chairman, Employer/PESO, Training Provider/TESDA).
- **Youth Profile (`osy_profiles`)**: Represents a physical citizen's Katipunan ng Kabataan record.
  - *Profile Types*: `OSY` (Out-of-School Youth) and `Regular` (In-School / Working Youth). Note: The database table retains the legacy name `osy_profiles`, but the system profiles all youth categories.
  - *Age Guardrail*: By law, KK youth are aged 15–30. When a profile's date of birth indicates age 31, the system automatically marks the record with `Youth Eligibility Ended`, freezing new applications and excluding the profile from active opportunity matching while retaining historical records.

### 3.2 Distinct State Models
1. **Account Status (`users.status`)**:
   `Active`, `Pending`, `Declined`, `Suspended`, `Action Required`.
2. **Profile Lifecycle Status (`osy_profiles.status`)**:
   `Active`, `In Training`, `Employed`, `Inactive`, `Youth Eligibility Ended`.
3. **Registration Status (`osy_profiles.registration_status`)**:
   `Drafting` $\rightarrow$ `Submitted` $\rightarrow$ `Approved`.
4. **Verification Status (`osy_profiles.verification_status`)**:
   `Drafting` $\rightarrow$ `Pending` $\rightarrow$ `Verified` $\rightarrow$ `Action Required`.
5. **Opportunity Status (`opportunities.status`)**:
   `Open` $\rightarrow$ `Closed` (automatic expiration via `autoCloseExpired()`), `Pending`.
6. **Match vs. Application Lifecycle (`osy_matches.status` & `is_application`)**:
   - `is_application = 0`: A passive system match recommendation.
   - `is_application = 1`: An active formal application submitted by the youth.
   - *Status Values*: `Pending`, `Accepted`, `Rejected`, `Cancelled`, `In Progress`, `Completed`, `Hired`, `Fired`, `Training Started`, `Training Completed`. (Training statuses are strictly restricted to vocational programs, and employment statuses to job openings).

---

## 4. DUAL-ENGINE SKILLS MATCHING ARCHITECTURE

The matching engine establishes alignment between a youth's qualifications and an opportunity's criteria.

### 4.1 Objective 7-Factor Mathematical Scoring Engine
Implemented in `Classes/Matching.php`, the system computes a transparent score evaluated equally across 7 standardized qualification areas (100% / 7, approximately 14.3% each = 100% total):

$$\text{Total Score} = \sum_{i=1}^{7} \frac{100\%}{7} \times \text{FactorScore}_i$$

The 7 standardized evaluation factors are:
1. **Required Skills (approximately 14.3%)**: Compares youth competencies against mandatory skills set by the employer, supported by Gemini AI semantic equivalence and a smart learned vocational dictionary.
2. **Profile Relevance (approximately 14.3%)**: Measures semantic alignment between the youth's skills/interests and the job description text without penalizing candidates with diverse multi-skill profiles.
3. **Education Level (approximately 14.3%)**: Ordinal evaluation against educational thresholds (Elementary $\rightarrow$ High School $\rightarrow$ Senior High $\rightarrow$ Vocational $\rightarrow$ College Undergraduate $\rightarrow$ College Graduate $\rightarrow$ Bachelor $\rightarrow$ Master $\rightarrow$ Doctorate).
4. **Course / Field of Study (approximately 14.3%)**: Alignment between applicant's course/degree and opportunity field.
5. **Certifications & Licensures (approximately 14.3%)**: Verifies presence of authentic TESDA National Certificates (NC-II), driver's licenses, or professional credentials (`certificate_document_path`), avoiding false-positive matches from general identity documents.
6. **Years of Experience (approximately 14.3%)**: Evaluates accumulated work/vocational experience proportionally against opportunity prerequisites (entry-level listings default to full score).
7. **Age Range Compatibility (approximately 14.3%)**: Dynamically calculated from birthdate against statutory Katipunan ng Kabataan boundaries (15–30), with automatic warning banners and score penalties applied for underage applicants.

Employment type remains part of opportunity listing information but is not scored as a youth-profile match factor.

### 4.2 Google Gemini AI & Continuous Semantic Learning Architecture
The AI integration (`Classes/GeminiService.php`) operates without replacing deterministic human authority:
1. **Semantic Equivalence Analysis**: Evaluates conceptual equivalence (e.g., "Culinary Arts" $\leftrightarrow$ "Cooking", "Welder" $\leftrightarrow$ "Fabrication") and returns index matches to the scoring pipeline.
2. **Persistent Learned Synonym Knowledge Base (`ai_semantic_synonyms`)**: Every time Gemini confirms a semantic match between candidate qualifications and employer requirements, the pair is automatically written to a database-backed synonym dictionary.
3. **Smart Fallback Engine**: If Gemini is temporarily offline, rate-limited, or unconfigured, the system does not fail or rely solely on raw substrings; it queries the learned vocational dictionary.
4. **Automatic AI Upgrade & Recovery Queue**: Match records computed via fallback (`semantic_status = 'fallback'`) are monitored by `Classes/MatchingSyncQueue.php`. Once AI connectivity is confirmed available, the queue automatically re-scores and upgrades fallback records to `'ai_scored'`.
5. **Qualitative Match Narrative / Explanation**: Generates on-demand briefings explaining candidate strengths and prerequisite gaps, cached in `osy_matches.ai_insight`.

### 4.3 Asynchronous Queue & Durable Sync Engine
Recalculation does not block user transactions. `Classes/MatchingSyncQueue.php` maintains a transactional queue table (`matching_score_sync_queue`). When a youth edits their profile or an opportunity updates its required skills, a recalculation event is enqueued. Background workers execute via CLI/cron (`api/background_global_sync.php`), utilizing database-level locks (`GET_LOCK`) to prevent race conditions.

---

## 5. MULTI-CHANNEL COMMUNICATION SUBSYSTEM

The portal features an integrated communications pipeline (`Classes/Notification.php`, `ProviderNotificationService.php`):
1. **In-App Notifications**: Stored in `notifications`, tracked per user in `notification_reads` with unread badges and single-click read markers.
2. **Transactional Email**: Powered by Brevo SMTP / API (`Classes/EmailService.php`) for account activation, OTP login codes, password resets, and formal opportunity acceptance letters.
3. **Transactional SMS**: Powered by Semaphore API (`Classes/SmsService.php`) for urgent notifications, verification codes, and reach-out to youth in low-bandwidth barangays without reliable internet. SMS attachment links require the intended youth to sign in; the portal returns them to the file after login and any required OTP verification, then checks the attachment's recipient authorization.
4. **Browser Web Push**: Modern VAPID Web Push protocol (`Classes/PushNotificationService.php`, `assets/js/push-notifications.js`, and `sw.js`) sending alerts directly to mobile and desktop browsers even when the tab is closed.
5. **Audience Segmentation**: Enables broadcasting to specific roles, specific barangays (e.g., all youth in Brgy. Punta), pre-defined custom groups (`notification_groups`), or matched applicant cohorts.

---

## 6. EXHAUSTIVE PAGE-BY-PAGE PROCESS & FEATURE BREAKDOWN

This section details every page in the system, its access control rules, UI features, underlying backend processes, and academic relevance.

```
Total Pages Documented: 49 pages in pages/ + 3 root handlers = 52 pages
```

---

### 6.1 Public & Unauthenticated Pages

#### 1. `index.php` (Official Youth Landing Page & Opportunity Showcase)
- **File**: `c:\xampp\htdocs\osy_db\index.php`
- **Access Control**: Public / Unrestricted. If a youth is logged in, personalized contextual options are displayed.
- **Purpose**: Acts as the official public front door of the Municipality of Panaon Youth Portal.
- **UI Features**:
  - Hero banner with municipal youth branding and registration call-to-actions.
  - Live opportunity search and interactive filter bar (filter by opportunity type, keyword, and barangay/location).
  - Dedicated PESO Job Openings grid showing role titles, provider names, salary/compensation, vacancies, and required skills tags.
  - Dedicated TESDA Vocational Training & Scholarship grid showcasing training duration, national certification (NC) level, and benefits.
  - Quick navigation modals/links to dedicated login gateways for Youth, SK Chairmen, Providers, and LYDO.
  - Statistics overview (active opportunities, youth served, accredited programs).
- **Technical Processes & Workflows**:
  - Initializes `Opportunity` model and triggers `autoCloseExpired()` to transition past-deadline opportunities to `Closed`.
  - Queries active, non-expired opportunities from MySQL, joining `users` for verified provider metadata.
  - Queries `opportunity_required_skills` in batch and constructs an in-memory skills map.
  - Segregates data into `$pesoJobs` (Job Openings) and `$tesdaPrograms` (Vocational Training & Scholarships).
- **Thesis Context**: Essential for Chapter 4 (Implementation) and Chapter 3 (System Architecture: Public Discovery Layer). Demonstrates transparency in municipal governance and public access to government programs.

#### 2. `index-public.php` (Alternative Public Gateway)
- **File**: `c:\xampp\htdocs\osy_db\index-public.php`
- **Access Control**: Public.
- **Purpose**: Clean public directory and institutional landing page highlighting municipal youth development initiatives, official announcements, and contact information.
- **UI Features**: Municipal mission statement, Katipunan ng Kabataan overview, partner badges (PESO, TESDA, DILG, NYC), and informational FAQ accordions.
- **Technical Processes**: Lightweight presentation template rendering static and database-backed informational summaries without executing heavy transaction scripts.

#### 3. `pages/about.php` (About the Portal & Legal Mandate)
- **File**: `c:\xampp\htdocs\osy_db\pages\about.php`
- **Access Control**: Public.
- **Purpose**: Provides academic and statutory context for the platform.
- **UI Features**: Explains Republic Act 10742 (SK Reform Act of 2015), the role of the Local Youth Development Council (LYDC), and the objectives of the Panaon Youth Profiling Initiative.
- **Technical Processes**: Renders structured informational content with responsive Tailwind typography and municipal heraldry.
- **Thesis Context**: Useful for Chapter 1 (Introduction / Legal Framework) and Chapter 2 (Literature Review).

#### 4. `pages/contact-support.php` (Citizen & Youth Support Center)
- **File**: `c:\xampp\htdocs\osy_db\pages\contact-support.php`
- **Access Control**: Public.
- **Purpose**: Offers contact channels for youth and providers needing assistance with accounts, verification, or document uploads.
- **UI Features**: Municipal office directory, physical LYDO office address (Panaon Municipal Hall), official hotline numbers, email addresses, and SK Federation contact points.
- **Technical Processes**: Collects inquiries and surfaces verified municipal contact information.

#### 5. `pages/help.php` (Knowledge Base & User Manual)
- **File**: `c:\xampp\htdocs\osy_db\pages\help.php`
- **Access Control**: Public / Authenticated.
- **Purpose**: Interactive self-help manual and troubleshooting guide for all user roles.
- **UI Features**: Searchable accordion FAQs categorized into: *Registration & Account Verification*, *SK Profile Approval Process*, *Applying for Jobs & Training*, *Skills Matching Explanation*, and *Data Privacy Rights*.
- **Technical Processes**: Client-side JavaScript filtering and categorized content delivery.

#### 6. `pages/privacy-policy.php` (Data Privacy & Republic Act 10173 Compliance)
- **File**: `c:\xampp\htdocs\osy_db\pages\privacy-policy.php`
- **Access Control**: Public.
- **Purpose**: Defines data handling, storage, and retention policies in accordance with the Philippine Data Privacy Act of 2012 (RA 10173).
- **UI Features**: Explicit disclosure of collected data types (demographics, government IDs, educational records, contact info), processing purposes, data subject rights, consent revocation mechanisms, and Data Protection Officer (DPO) contact.
- **Technical Processes**: Establishes informed consent protocols required during youth signup and profiling.
- **Thesis Context**: Crucial for Chapter 3/4 sections discussing Ethics, Data Protection, and Legal Compliance.

#### 7. `pages/terms-of-service.php` (User Agreement & Acceptable Use Policy)
- **File**: `c:\xampp\htdocs\osy_db\pages\terms-of-service.php`
- **Access Control**: Public.
- **Purpose**: Legal terms governing portal access, truthfulness of uploaded credentials, identity fraud penalties, and municipal service disclaimers.
- **UI Features**: Formatted legal agreement clauses with responsive layout.

---

### 6.2 Authentication, Verification & Identity Management

#### 8. `pages/login.php` (Central Authentication Gateway & Role Router)
- **File**: `c:\xampp\htdocs\osy_db\pages\login.php`
- **Access Control**: Public. If already authenticated, redirects to `dashboard.php`.
- **Purpose**: Acts as a backward-compatible redirector routing users to their dedicated role-specific login portals.
- **Technical Processes**: Issues HTTP 301 redirection to `youth-login.php` to prevent role ambiguity and enforce clean authentication boundaries.

#### 9. `pages/youth-login.php` (Youth Portal Sign-In)
- **File**: `c:\xampp\htdocs\osy_db\pages\youth-login.php`
- **Access Control**: Unauthenticated youth.
- **Purpose**: Dedicated sign-in portal for registered youth and Out-of-School Youth.
- **UI Features**: Clean mobile-first login form with username/email input, password field with visibility toggle, link to `youth-signup.php`, and `forgot-password.php`.
- **Technical Processes**:
  - Submits credentials to `User::authenticate()`.
  - Verifies bcrypt password hash against `users` table.
  - Checks role (`youth`) and account status. If `Pending`, displays notice that SK verification is in progress. If `Suspended` or `Declined`, halts access with explanatory message.
  - If 2FA or email OTP is required, initializes temporary session `$_SESSION['pending_auth']` and redirects to `verify-otp.php`.
  - Upon successful auth, regenerates session ID to prevent Session Fixation attacks, writes an entry to `audit_logs`, and redirects to `my-profile.php` or `opportunities.php`.

#### 10. `pages/sk-login.php` (Sangguniang Kabataan Chairman Sign-In)
- **File**: `c:\xampp\htdocs\osy_db\pages\sk-login.php`
- **Access Control**: Unauthenticated SK officials.
- **Purpose**: Dedicated administrative login for Barangay SK Chairmen.
- **UI Features**: Branded with SK and Bagong Pilipinas / Panaon insignia, barangay notice badge.
- **Technical Processes**: Validates user role `sk_chairman`, loads assigned barangay into `$_SESSION['barangay']`, records IP and user agent in `audit_logs`, and redirects to `sk-barangay-youth.php` or `dashboard.php`.

#### 11. PESO and TESDA Sign-In
- **Files**: `pages/peso-login.php`, `pages/tesda-login.php`, and the `pages/provider-login.php` chooser.
- **Access Control**: Unauthenticated PESO / TESDA officers.
- **Purpose**: Dedicated sign-in pages for PESO (jobs) and TESDA (vocational training).
- **UI Features**: Separate institutional login cards for each account type.
- **Technical Processes**: The PESO page accepts only the `employer` role and the TESDA page only `training_provider`; both require an active official account. The previous role-named login URLs redirect to the corresponding dedicated page.

#### 12. `pages/lydo-login.php` (LYDO Municipal Administrator Sign-In)
- **File**: `c:\xampp\htdocs\osy_db\pages\lydo-login.php`
- **Access Control**: Unauthenticated LYDO Administrators.
- **Purpose**: High-security authentication portal for municipal administrators.
- **UI Features**: High-contrast administrative layout, municipal seal, rate-limit warnings.
- **Technical Processes**:
  - Enforces strict rate-limiting via `includes/rate_limit.php` to prevent brute-force attacks.
  - Verifies credentials for role `lydo`.
  - Supports two-factor authentication / login OTP validation when enabled.
  - Writes full audit record to `audit_logs` and redirects to `dashboard.php`.

#### 13. `pages/youth-signup.php` (Public Youth Registration & KK Profiling Intake)
- **File**: `c:\xampp\htdocs\osy_db\pages\youth-signup.php`
- **Access Control**: Public / Unregistered youth.
- **Purpose**: Primary citizen intake form where youth register and complete their initial Katipunan ng Kabataan profiling questionnaire.
- **UI Features**:
  - Multi-section wizard:
    * *Account Credentials*: Username, password, confirmed password, required email, optional mobile phone.
    * *Personal & Demographics*: First name, middle name, last name, suffix, date of birth (with real-time age calculation), gender, civil status.
    * *Geographic Location*: Barangay selector (restricted to Panaon's 16 official barangays), purok/street address.
    * *Education & Status*: Educational attainment level, student/working status, OSY designation, reason for leaving school (if OSY).
    * *Skills & Interests*: Primary skill, secondary skills checklist, vocational interests.
    * *Document & ID Upload*: Government/student ID type selection, front ID image upload, 2x2 profile picture upload.
    * *Data Privacy Consent*: Explicit checkbox acknowledging processing under RA 10173.
- **Technical Processes**:
  - Server-side validation of age (15–30), required email format, optional phone format when supplied, and file upload MIME types/sizes (JPEG, PNG, WebP $\le$ 5MB).
  - Database transaction:
    1. Inserts into `users` table (`role = 'youth'`, `status = 'Pending'`).
    2. Uploads and securely renames identity files to `uploads/documents/` and `uploads/profiles/`.
    3. Inserts into `osy_profiles` (`verification_status = 'Pending'`, `registration_status = 'Submitted'`).
    4. Generates an OTP verification token for email and, when provided, mobile.
    5. Dispatches verification code via Brevo and, when provided, Semaphore.
    6. Stores verification state in session and redirects to `verify-signup.php`.
- **Thesis Context**: Foundational for Chapter 3 (Methodology: Data Gathering Instrument) and Chapter 4 (Implementation: Intake Subsystem).

#### 14. `pages/verify-signup.php` (Registration Contact Verification)
- **File**: `c:\xampp\htdocs\osy_db\pages\verify-signup.php`
- **Access Control**: Users with active `pending_signup_verification` session.
- **Purpose**: Validates ownership of the required email address and, when provided, the phone number before completing signup verification.
- **UI Features**: OTP input cards (6-digit numeric fields), countdown timer for resend request, and separate controls for Email and optional SMS verification.
- **Technical Processes**:
  - Validates submitted OTP against hash and timestamp in session/database.
  - Limits verification attempts (max 5 tries) to mitigate automated guessing.
  - Email verification is always required; mobile verification is required only when a mobile number was supplied. Upon completion, marks the applicable contact channels verified in `users`; the profile remains `Submitted` awaiting SK review.

#### 15. `pages/verify-otp.php` (Login Two-Factor / Email OTP Verification)
- **File**: `c:\xampp\htdocs\osy_db\pages\verify-otp.php`
- **Access Control**: Users in `pending_auth` login state.
- **Purpose**: Authenticates two-factor login challenges for staff, administrators, or protected youth accounts.
- **UI Features**: 6-digit code entry, resend code AJAX button, account email masking.
- **Technical Processes**: Validates one-time code against user's active login token, checks expiration (typically 10 minutes), finalizes session, and clears `pending_auth`.

#### 16. `pages/forgot-password.php` (Password Recovery Request)
- **File**: `c:\xampp\htdocs\osy_db\pages\forgot-password.php`
- **Access Control**: Public.
- **Purpose**: Self-service account recovery initiation.
- **UI Features**: Email input field, CSRF protection, instructional banner.
- **Technical Processes**:
  - Checks if email exists in `users`. To prevent user enumeration, returns generic confirmation message regardless of existence.
  - If user exists, generates cryptographically secure 32-byte reset token and expiration timestamp in `users`.
  - Dispatches password recovery link via `EmailService` (Brevo).

#### 17. `pages/password-reset.php` (Password Reset Execution)
- **File**: `c:\xampp\htdocs\osy_db\pages\password-reset.php`
- **Access Control**: Accessible via valid reset token or when logged in with a mandatory temporary password.
- **Purpose**: Completes password update and clears temporary or forgotten credentials.
- **UI Features**: New password and confirm password inputs, real-time password strength meter (minimum 8 characters, letters, numbers, symbols).
- **Technical Processes**:
  - Validates token authenticity and expiration.
  - Updates password using `password_hash($newPassword, PASSWORD_BCRYPT)`.
  - Clears reset token and temporary password flag (`temp_password_required = 0`).
  - Logs password change event in `audit_logs`.

#### 18. `pages/logout.php` (Secure Session Cleanup)
- **File**: `c:\xampp\htdocs\osy_db\pages\logout.php`
- **Access Control**: Authenticated users.
- **Purpose**: Destroys active session and invalidates authentication cookies.
- **Technical Processes**: Unsets all `$_SESSION` variables, destroys session storage on server, deletes session cookie, logs logout timestamp, and redirects to `index.php`.

---

### 6.3 Youth Self-Service Portal

#### 19. `pages/my-profile.php` (Youth Profile Dashboard & Status Hub)
- **File**: `c:\xampp\htdocs\osy_db\pages\my-profile.php`
- **Access Control**: Authenticated youth (`requireRole('youth')`).
- **Purpose**: Central hub where a youth views their official Katipunan ng Kabataan profiling dossier, verification status, and personal details.
- **UI Features**:
  - Profile header with photo, verified badge, youth category (`OSY` vs `Regular`), and age/barangay summary.
  - Verification Status Card: Explains whether the profile is *Pending SK Review*, *Verified*, or requires correction (*Action Required* with SK Chairman remarks).
  - Eligibility status indicator (notifying if youth is active or if eligibility ended at age 31).
  - Profile Completeness progress meter.
  - Read-only and editable fields: Education, Work Experience, Skills, Emergency Contacts.
  - Tab for uploaded documents (Government ID, Certificates) with viewing links.
- **Technical Processes**:
  - Retrieves profile record from `osy_profiles` joined with `users`.
  - Checks if SK Chairman has flagged corrections; if so, displays highlighted review remarks.
  - Provides button to request Barangay Transfer if youth moved to another barangay in Panaon.

#### 20. `pages/edit-profile.php` (Self-Service Profile Modification)
- **File**: `c:\xampp\htdocs\osy_db\pages\edit-profile.php`
- **Access Control**: Authenticated youth or authorized staff updating their own/assigned records.
- **Purpose**: Allows youth to update changing demographic, educational, contact, and vocational skills data.
- **UI Features**: Tabbed editing form (Personal, Educational Background, Skills & Preferences, Identity Documents).
- **Technical Processes**:
  - Validates CSRF token and form nonce.
  - Processes uploaded profile photos and updated certificate documents.
  - Updates `osy_profiles` table.
  - If skills or educational level are modified, immediately queues a recalculation in `matching_score_sync_queue` so opportunity match scores update automatically.
  - Logs profile update event in `audit_logs`.

#### 21. `pages/my-notifications.php` (Youth Notification Inbox)
- **File**: `c:\xampp\htdocs\osy_db\pages\my-notifications.php`
- **Access Control**: Authenticated users (`youth`, `employer`, `training_provider`).
- **Purpose**: Unified personal message center for application updates, match alerts, and municipal announcements.
- **UI Features**:
  - Paginated list of notifications with unread indicators (blue dot).
  - Notification category badges: *Match Alert*, *Application Accepted*, *Verification Update*, *System Broadcast*.
  - Mark-as-read single action and "Mark all as read" button.
  - Filter by unread status.
- **Technical Processes**:
  - Fetches notifications targeted to user's ID, role, or barangay from `notifications`.
  - Cross-references `notification_reads` to dynamically compute unread count.
  - Invokes `api/mark_notification_read.php` asynchronously upon click.

#### 22. `pages/opportunities.php` (Unified Opportunity Discovery & Application Hub)
- **File**: `c:\xampp\htdocs\osy_db\pages\opportunities.php`
- **Access Control**: Authenticated users (`youth`, `employer`, `training_provider`).
- **Purpose**: Primary discovery marketplace where youth browse, search, evaluate compatibility, and apply for employment, vocational training, and scholarships.
- **UI Features**:
  - Search input with live debounced filtering.
  - Filter pills: All, Job Openings (PESO), Vocational Training (TESDA), Scholarships (LYDO).
  - Opportunity cards displaying: Provider name, title, compensation/allowance, deadline countdown, slots available, and required skills badges.
  - Real-time Match Compatibility Score (e.g., "88% Match") with visual color coding (green $\ge 75\%$, yellow $\ge 50\%$, gray $< 50\%$).
  - Interactive "View Match Factors" modal showing why the user matched (skills overlap, education fit, location proximity).
  - One-click "Apply Now" button with confirmation modal.
  - Real-time application status badges if already applied ("Applied - Pending", "Accepted", "Training Started").
- **Technical Processes**:
  - Executes `Opportunity::getAllOpen()` with joined provider metadata.
  - For youth, queries `osy_matches` to retrieve pre-calculated match scores and application statuses.
  - Submitting an application invokes `api/apply_to_opportunity.php`:
    1. Checks if user is verified and under age 31.
    2. Inserts or updates row in `osy_matches` with `is_application = 1` and `status = 'Pending'`.
    3. Dispatches alert notification to the opportunity provider.
    4. Writes audit entry to `audit_logs`.
- **Thesis Context**: Core functionality for Chapter 4 demonstrating the integration between profiling data and opportunity matching.

---

### 6.4 Official Provider Portals (PESO & TESDA)

> **Architectural Governance Note**: Public self-registration for employers and training providers is closed. The portal operates via two designated official provider accounts: **PESO** (`employer` role, managing employment and job openings) and **TESDA** (`training_provider` role, managing vocational training and skills certification).

#### 23. `pages/job-openings.php` (PESO Job Openings Management Portal)
- **File**: `c:\xampp\htdocs\osy_db\pages\job-openings.php`
- **Access Control**: `requireRole(['lydo', 'employer'])`.
- **Purpose**: Workspace for PESO and LYDO officers to publish, edit, monitor, and close municipal job vacancies.
- **UI Features**:
  - Data table of active and past job openings with applicant counts, vacancies, and status badges.
  - "Post New Job Opening" modal form:
    * Job Title, Industry, Company/Department name.
    * Employment Type (Full-time, Part-time, Contractual, Seasonal).
    * Work Schedule (Day shift, Night shift, Flexible).
    * Compensation / Salary Range and Work Location.
    * Experience Requirements (years) and Minimum Educational Attainment.
    * Required Skills input with dynamic comma-separated tagger.
    * Total Open Slots and Application Deadline.
  - Action buttons: View Applicants, Edit Listing, Close Listing, Re-open.
- **Technical Processes**:
  - On submission, calls `Opportunity::create()`, inserting into `opportunities` (`type = 'Job Opening'`).
  - Iterates required skills and inserts records into `opportunity_required_skills`.
  - Enqueues global match recalculation in `MatchingSyncQueue` so all eligible youth receive updated match scores for this new job.
  - Logs creation event in `audit_logs`.

#### 24. `pages/my-job-openings.php` (PESO Opportunity Redirector & Shortcut)
- **File**: `c:\xampp\htdocs\osy_db\pages\my-job-openings.php`
- **Access Control**: Authenticated users.
- **Purpose**: Role-aware redirector routing PESO employers directly to `job-openings.php`.

#### 25. `pages/training-programs.php` (TESDA Vocational Programs Management Portal)
- **File**: `c:\xampp\htdocs\osy_db\pages\training-programs.php`
- **Access Control**: `requireRole(['lydo', 'training_provider'])`.
- **Purpose**: Management interface for TESDA vocational training programs, livelihood courses, and scholarship slots.
- **UI Features**:
  - Program directory with active cohort counts, enrollment numbers, and completion metrics.
  - "Create Training Program" modal:
    * Course Title (e.g., Shielded Metal Arc Welding NCII, Bread & Pastry Production).
    * Training Modality (Face-to-face, Blended, Modular).
    * Program Duration (hours/weeks) and Training Venue.
    * Certification Earned (e.g., TESDA National Certificate II).
    * Trainee Benefits (Daily allowance, free starter toolkit, assessment fee waiver).
    * Skills Taught and Prerequisite Education.
    * Slots Available and Registration Deadline.
  - Cohort broadcast tool: Send targeted alerts to matched youth meeting program criteria.
- **Technical Processes**:
  - Inserts opportunity record (`type = 'Vocational Training'` or `'Scholarship'`).
  - Enqueues score recalculation across all youth profiles.
  - Supports broadcasting training announcements to filtered youth cohorts via `Notification::broadcastToMatches()`.

#### 26. `pages/my-training-programs.php` (TESDA Program Shortcut)
- **File**: `c:\xampp\htdocs\osy_db\pages\my-training-programs.php`
- **Access Control**: Authenticated users.
- **Purpose**: Role-aware redirector routing TESDA training providers to `training-programs.php`.

#### 27. `pages/opportunity-applications.php` (Applicant Review & Hiring/Enrollment Workflow)
- **File**: `c:\xampp\htdocs\osy_db\pages\opportunity-applications.php`
- **Access Control**: `requireRole(['training_provider', 'employer', 'lydo'])`.
- **Purpose**: Comprehensive applicant tracking system (ATS) where PESO and TESDA review candidate dossiers, update application statuses, and track employment/training lifecycles.
- **UI Features**:
  - Program / Job opening selector dropdown.
  - Applicant summary cards with match score badge, education, age, barangay, and application timestamp.
  - Quick action buttons to view complete youth dossier (`profile-detail.php`).
  - Status Lifecycle Action Controls:
    * *For PESO Jobs*: `Accept`, `Reject`, mark as `Hired`, or mark as `Fired` / Ended.
    * *For TESDA Training*: `Accept`, `Reject`, mark as `Training Started`, mark as `Training Completed`.
  - Batch export button downloading applicant roster to CSV.
  - Provider communication modal to dispatch email/SMS updates directly to candidates.
- **Technical Processes**:
  - Validates that provider owns the listing or user is LYDO.
  - Queries `osy_matches` joined with `osy_profiles` where `is_application = 1`.
  - When status updates (e.g., to `Accepted` or `Hired`):
    1. Updates `osy_matches.status`.
    2. Dispatches in-app notification and email/SMS alert to applicant.
    3. If training is completed, updates `osy_profiles.status` to reflect active upskilling.
    4. Writes entry to `audit_logs`.
- **Thesis Context**: Essential for demonstrating operational impact, accountability, and the complete cycle from registration to employment/certification.

#### 28. `pages/provider-reports.php` (Provider Analytics & Outcome Tracking)
- **File**: `c:\xampp\htdocs\osy_db\pages\provider-reports.php`
- **Access Control**: `requireRole(['employer', 'training_provider'])`.
- **Purpose**: Analytics and reporting dashboard for PESO and TESDA tracking performance metrics.
- **UI Features**:
  - Summary KPI cards: Total Listings Posted, Total Applications Received, Placed / Hired Count, Training Graduates Count, Placement Rate (%).
  - Date range filters (All time vs Custom date range).
  - Breakdown tables by course/job position.
  - Export buttons to download official CSV reports (`export-provider-report.php`).
- **Technical Processes**: Aggregates match and application data filtered by `provider_id`, ensuring strict tenant isolation.

---

### 6.5 Sangguniang Kabataan (SK) Barangay Portal

#### 29. `pages/sk-barangay-youth.php` (Barangay Youth Registry & Local Monitoring)
- **File**: `c:\xampp\htdocs\osy_db\pages\sk-barangay-youth.php`
- **Access Control**: `requireRole('sk_chairman')`. Access strictly scoped to `$_SESSION['barangay']`.
- **Purpose**: Primary operational screen for SK Chairmen to inspect, search, filter, and monitor all youth residents in their specific barangay.
- **UI Features**:
  - Barangay badge and demographic summary cards (Total Youth, Total OSY, In-School Youth, Verified, Pending Approval).
  - Search bar (name, skills, purok) with multi-criteria filters (Profile Type, Gender, Educational Attainment, Verification Status).
  - Youth roster table with thumbnail photos, full names, ages, status badges, and action dropdowns.
  - Inline Verification Buttons (`Verify`, `Request Changes`) for fast processing.
  - Link to add a walk-in youth resident (`create-profile.php`).
- **Technical Processes**:
  - Enforces spatial security: Automatically appends `WHERE barangay = ?` using the authenticated SK Chairman's assigned barangay. SK Chairmen are strictly forbidden from viewing youth from other barangays.
  - Fetches profiles from `osy_profiles`.
  - Handles inline verification submissions, transitioning status to `Verified` or `Action Required` and logging actions to `audit_logs`.

#### 30. `pages/verify-youth.php` (SK Youth Verification & Document Validation Queue)
- **File**: `c:\xampp\htdocs\osy_db\pages\verify-youth.php`
- **Access Control**: `requireRole('sk_chairman')`.
- **Purpose**: Detailed verification workflow where SK Chairmen review uploaded government IDs, student IDs, and demographic claims of newly registered youth residents.
- **UI Features**:
  - Pending approval queue list.
  - Split-screen review modal:
    * Left panel: Profile data (Name, Date of Birth, Purok, Civil Status, Education).
    * Right panel: Interactive image viewer (`approval-image-viewer.js`) displaying uploaded Government ID / Proof of Residency with zoom, rotate, and pan controls.
  - Action buttons:
    * `Approve & Verify`: Marks profile as legally verified.
    * `Request Changes`: Opens text dialog to enter specific correction notes (e.g., "Blurry ID image, please upload clear copy of Barangay Certificate").
    * `Reject`: Declines fraudulent registrations.
  - Barangay Transfer Review section: Displays pending transfer requests into or out of the barangay with Approve/Deny options.
- **Technical Processes**:
  - Updates `osy_profiles.verification_status` and records `reviewed_by` and `reviewed_at`.
  - Dispatches targeted notification and SMS/email alert to youth regarding the review outcome.
  - Writes audit trail entry to `audit_logs`.
- **Thesis Context**: Key evidence of decentralized governance and data integrity enforcement required by RA 10742.

---

### 6.6 LYDO Municipal Administrative Portal

#### 31. `pages/dashboard.php` (Municipal Operations & Analytics Dashboard)
- **File**: `c:\xampp\htdocs\osy_db\pages\dashboard.php`
- **Access Control**: Authenticated users (`lydo`, `sk_chairman`, `employer`, `training_provider`, `youth`).
- **Purpose**: Dynamic role-based command center displaying macro-level metrics, demographic distributions, and urgent workflow queues.
- **UI Features (LYDO View)**:
  - Top KPI metrics: Total Registered Youth, Total Out-of-School Youth (OSY), Total Active Opportunities, Total Successful Matches/Placements.
  - Demographic Charts: Youth distribution across Panaon's 16 Barangays, Gender breakdown, Educational Attainment distribution.
  - Skills Inventory Chart: Most prevalent skills in the municipality (driving, cooking, ICT, agriculture, welding).
  - Urgent Action Banners: Pending Provider Approvals, Unresolved Barangay Transfers, Expiring Opportunities.
  - Quick action toolbar: Add Profile, Broadcast Notification, Post Opportunity, Run Skills Matching.
- **Technical Processes**:
  - Calls `Dashboard::getMetrics()` which runs optimized indexed queries over `osy_profiles`, `opportunities`, and `osy_matches`.
  - Formats data for visual rendering using responsive Tailwind cards and SVG charts.

#### 32. `pages/profiles.php` (Municipal Katipunan ng Kabataan Master Registry)
- **File**: `c:\xampp\htdocs\osy_db\pages\profiles.php`
- **Access Control**: `requireRole('lydo')`.
- **Purpose**: Complete, central municipal database of all youth profiles across all 16 barangays.
- **UI Features**:
  - Comprehensive filter drawer: Barangay, Profile Type (`OSY` vs `Regular`), Age Range, Gender, Civil Status, Verification Status, Employment Status.
  - Search with debounced auto-complete across names, emails, and phone numbers.
  - Master data table with pagination controls (10, 25, 50, 100 rows per page).
  - Bulk actions: Export to CSV, Export to Official Panaon Profiling Template, Batch Verification.
  - Actions per record: View Dossier (`profile-detail.php`), Edit Record (`edit-profile.php`), Delete Profile (soft/hard delete with confirmation).
- **Technical Processes**:
  - Queries `osy_profiles` joined with `users`.
  - Processes server-side form submissions protected by form nonces.
  - Logs administrative actions in `audit_logs`.

#### 33. `pages/create-profile.php` (Staff-Assisted Youth Registration)
- **File**: `c:\xampp\htdocs\osy_db\pages\create-profile.php`
- **Access Control**: `requireRole(['lydo', 'sk_chairman'])`.
- **Purpose**: Enables LYDO officers and SK Chairmen to manually encode walk-in youth residents who lack internet access or smartphones.
- **UI Features**: Full Katipunan ng Kabataan questionnaire form matching official local profiling forms.
- **Technical Processes**:
  - Validates inputs, creates user record (`users`), and creates profile record (`osy_profiles`).
  - Sets `verification_status = 'Verified'` immediately if registered directly by authorized staff.
  - Immediately enqueues skills match recalculation in `MatchingSyncQueue`.

#### 36. `pages/profile-detail.php` (Comprehensive Youth Dossier & Audit View)
- **File**: `c:\xampp\htdocs\osy_db\pages\profile-detail.php`
- **Access Control**: `requireRole(['lydo', 'sk_chairman'])`. SK Chairman access restricted to own barangay.
- **Purpose**: Full individual citizen profile dossier displaying complete biographical, educational, skills, verification, and application history.
- **UI Features**:
  - Citizen summary card with photograph, verified status badge, and contact links.
  - Complete Katipunan ng Kabataan Survey responses: Household information, civil status, OSY reason, educational history, skills tags, vocational interests.
  - Identity Document inspection card with secure link to `youth-document.php`.
  - Opportunity Matching History tab: List of all matched opportunities, match scores, factor breakdown, and current application statuses.
  - Audit Trail tab: Timestamped history of profile creations, updates, verifications, and status changes.
- **Technical Processes**: Queries `osy_profiles`, `users`, `osy_matches`, and `audit_logs` using prepared statements.

#### 37. `pages/matching.php` (Skills Matching & AI Alignment Console)
- **File**: `c:\xampp\htdocs\osy_db\pages\matching.php`
- **Access Control**: `requireRole(['lydo', 'employer', 'training_provider'])`.
- **Purpose**: Operational command center for the skills matching engine where officers explore recommendations, analyze compatibility scores, and trigger manual or AI-assisted evaluations.
- **UI Features**:
  - Opportunity selector dropdown (switch between active jobs, training courses, and scholarships).
  - Ranked Candidate Roster: Candidates ordered by descending match score (e.g., 96%, 88%, 74%).
  - Match Factors Breakdown Drawer: Visual bars showing individual scores for Skills, Education, Experience, Location, and Certifications.
  - "Generate AI Match Analysis" button: Connects to Google Gemini API to produce an on-demand qualitative fit explanation.
  - Action buttons: Recommend Candidate, Invite to Apply, Broadcast Notification to Top Matches.
  - "Run Global Match Recalculation" button: Queues a full background recalculation.
- **Technical Processes**:
  - Executes `Matching::getMatchesForOpportunity()` with SQL sorting by `match_score DESC`.
  - Clicking AI analysis calls `api/ai_analyze_match.php`, invoking `GeminiService` to analyze requirements and profile text, saving output to `osy_matches.ai_insight`.
  - Invokes `MatchingSyncQueue` for queue operations.
- **Thesis Context**: Foundational for Chapter 4 (Core Algorithm & AI Integration) and Chapter 5 (Evaluation/Testing).

#### 38. `pages/provider-approvals.php` (Official Provider Governance Queue)
- **File**: `c:\xampp\htdocs\osy_db\pages\provider-approvals.php`
- **Access Control**: `requireRole('lydo')`.
- **Purpose**: Administrative panel overseeing institutional provider credentials.
- **UI Features**: Displays status of official PESO and TESDA provider accounts and informs administrators that public provider self-registration remains closed.
- **Technical Processes**: Protects against rogue provider creation and enforces official municipal institutional governance.

#### 39. `pages/manage-sk-chairmen.php` (SK Chairman Account Administration)
- **File**: `c:\xampp\htdocs\osy_db\pages\manage-sk-chairmen.php`
- **Access Control**: `requireRole('lydo')`.
- **Purpose**: Allows LYDO to provision, maintain, and decommission SK Chairman accounts for Panaon's 16 barangays.
- **UI Features**:
  - Barangay assignment table: Maps each of the 16 barangays to its designated SK Chairman account.
  - "Create SK Chairman Account" modal: Form to input chairman name, email, phone, and assign specific barangay.
  - Auto-generated temporary password generator.
  - Reset password and reassign barangay controls.
- **Technical Processes**:
  - Inserts into `users` (`role = 'sk_chairman'`).
  - Ensures each barangay has an assigned representative and enforces uniqueness where required.
  - Generates secure temporary password, marks `temp_password_required = 1`, and logs event in `audit_logs`.

#### 40. `pages/notifications.php` (Municipal Notification Broadcast Center)
- **File**: `c:\xampp\htdocs\osy_db\pages\notifications.php`
- **Access Control**: `requireRole('lydo')`.
- **Purpose**: Central broadcasting console to compose, schedule, and dispatch municipal announcements across multiple channels.
- **UI Features**:
  - Audience targeting selectors:
    * Broadcast to All Registered Youth.
    * Broadcast by Specific Barangay (e.g., Brgy. Poblacion only).
    * Broadcast by Role (e.g., All SK Chairmen).
    * Broadcast to Saved Notification Groups.
    * Broadcast to Matched Candidates of an Opportunity.
  - Channel selector checkboxes: In-App Notification, SMS (via Semaphore), Email (via Brevo), Web Push.
  - Template loader dropdown (inserts pre-written templates from `notification-templates.php`).
  - Message composer with character count and dynamic placeholder preview (`{name}`, `{barangay}`, `{opportunity}`).
  - Saved Groups Manager tab: Create, edit, and delete custom broadcast groups.
- **Technical Processes**:
  - Submits payload to `api/send_notification.php`.
  - Loops target audience and creates entries in `notifications` and `notification_role_recipients`.
  - Triggers asynchronous dispatches via `EmailService`, `SmsService`, and `PushNotificationService`.
  - Logs broadcast details in `audit_logs`.

#### 41. `pages/notification-templates.php` (Notification Template Manager)
- **File**: `c:\xampp\htdocs\osy_db\pages\notification-templates.php`
- **Access Control**: `requireRole('lydo')`.
- **Purpose**: Creates and manages reusable message templates for rapid, standardized municipal communication.
- **UI Features**:
  - List of existing templates with preview cards.
  - "Create New Template" modal (Template Name, Subject Line, Message Body with placeholder tags).
  - Edit and Delete template actions.
- **Technical Processes**: Manages CRUD operations on `notification_templates` table.

#### 42. `pages/reports.php` (Municipal Analytics & Report Generator)
- **File**: `c:\xampp\htdocs\osy_db\pages\reports.php`
- **Access Control**: `requireRole(['lydo', 'sk_chairman'])`.
- **Purpose**: Robust reporting engine generating filtered statistical tables and official downloadable CSV/Excel files.
- **UI Features**:
  - Multi-dimensional filter panel:
    * Date mode: All-time vs Custom Date Range (Start Date, End Date with strict validation).
    * Barangay selector (All Barangays or specific barangay).
    * Gender, Profile Type (`OSY` vs `Regular`), Educational Attainment, Employment Status, Verification Status.
  - Tabbed Statistical Views:
    * *Demographic Distribution*: Counts and percentages.
    * *Employment & Training Status*: Employed, In Training, Unemployed, Looking for Work.
    * *Opportunity & Placement Metrics*: Total jobs, vocational slots, applications, accepted matches.
  - Export Toolbar:
    * Download Formatted CSV.
    * Download Official Panaon Katipunan ng Kabataan Profiling Workbook Template (`PanaonYouthProfilingExport.php`).
- **Technical Processes**:
  - Executes dynamic aggregation queries (`COUNT`, `GROUP BY`) with parameterized filters in `Classes/Report.php`.
  - Generates real-time data exports with proper HTTP headers (`Content-Type: text/csv`, `Content-Disposition: attachment`).
- **Thesis Context**: Essential for Chapter 4 (Reporting Engine) and Chapter 5 (Data Analysis, Presentation of Demographics).

#### 43. `pages/settings.php` (System Configuration & Operational Parameters)
- **File**: `c:\xampp\htdocs\osy_db\pages\settings.php`
- **Access Control**: `requireRole('lydo')`.
- **Purpose**: Comprehensive configuration console for municipal system settings.
- **UI Features**:
  - Tabbed interface:
    * *Profile*: Administrator credentials and municipal contact info.
    * *Security*: Password policies, session timeouts, login attempt limits.
    * *Notifications*: Brevo API keys / SMTP credentials, Semaphore SMS API token, Web Push VAPID keys.
    * *AI Integration*: Google Gemini API key configuration, model selection (`gemini-1.5-flash` / `gemini-pro`), semantic matching toggle, explanation toggle.
    * *Skills Matching Engine*: Automatic background sync toggle (`automatic_matching_sync`), queue status monitor, "Trigger Full Global Recalculation" button.
    * *About & Version*: Build metadata, environment diagnostics, database status.
- **Technical Processes**:
  - Reads and writes key-value pairs in `system_settings` table.
  - Validates API key formatting and tests live connectivity.

#### 44. `pages/logs.php` (Immutable System Audit Trail Viewer)
- **File**: `c:\xampp\htdocs\osy_db\pages\logs.php`
- **Access Control**: `requireRole('lydo')`.
- **Purpose**: Administrative audit log viewer ensuring municipal transparency, security accountability, and traceability.
- **UI Features**:
  - Log entries table displaying: Timestamp, Actor ID, Actor Full Name, Actor Role, Action Taken, Target Entity Type, Target Entity ID, and IP address.
  - Filter controls by Actor Role (`lydo`, `sk_chairman`, `employer`, `training_provider`, `youth`) and Action Keyword.
  - Pagination controls.
- **Technical Processes**: Queries `audit_logs` table with sorting by `created_at DESC`.

---

### 6.7 Document & Secure Asset Handlers

#### 45. `pages/youth-document.php` (Secure Youth Document & ID Streamer)
- **File**: `c:\xampp\htdocs\osy_db\pages\youth-document.php`
- **Access Control**: `requireLogin()`. Strict RBAC: LYDO can view any profile's documents; SK Chairman can only view documents belonging to youth in their assigned barangay; Youth can only view their own documents.
- **Purpose**: Prevents direct unauthorized public access to sensitive uploaded identity documents (Government IDs, birth certificates, diplomas).
- **Technical Processes**:
  - Validates `profile_id` and document type (`govt_id`, `certification`, `certificate`, `profile`).
  - Performs authorization check against current session.
  - Validates physical file existence on disk within `uploads/`.
  - Determines MIME type and streams file bytes with safe HTTP headers (`Content-Type`, `Content-Disposition: inline`, `X-Content-Type-Options: nosniff`).
- **Thesis Context**: Highlights implementation of strict access control and compliance with the Data Privacy Act.

#### 46. `pages/provider-document.php` (Secure Provider Verification Document Streamer)
- **File**: `c:\xampp\htdocs\osy_db\pages\provider-document.php`
- **Access Control**: `requireRole('lydo')`.
- **Purpose**: Streams official accreditation documents and business permits submitted by providers to authorized administrators only.

---

### 6.8 Data Exporters & Template Handlers

#### 47. `pages/export-applications.php` (Application Roster Exporter)
- **File**: `c:\xampp\htdocs\osy_db\pages\export-applications.php`
- **Access Control**: `requireRole(['training_provider', 'employer', 'lydo'])`.
- **Purpose**: Streams a CSV roster of applicants for a specific job or training program.
- **Technical Processes**: Validates opportunity ownership, queries applicant records, formats columns (Name, Contact, Barangay, Match Score, Status, Applied Date), and outputs CSV.

#### 48. `pages/export-provider-report.php` (Provider Performance Exporter)
- **File**: `c:\xampp\htdocs\osy_db\pages\export-provider-report.php`
- **Access Control**: `requireRole(['employer', 'training_provider', 'lydo', 'admin'])`.
- **Purpose**: Generates downloadable CSV reports of provider listings, applicant counts, and hiring/completion outcomes.

#### 49. `pages/account.php` (User Profile & Credentials Manager)
- **File**: `c:\xampp\htdocs\osy_db\pages\account.php`
- **Access Control**: `requireLogin()`. Supported roles: `admin`, `lydo`, `sk_chairman`, `employer`, `training_provider`.
- **Purpose**: Self-service account profile and organization details manager for staff and institutional users.
- **UI Features**: Updates contact information, job title, department, office contact, organization bio, and profile photo.
- **Technical Processes**: Updates `users` and `user_role_profiles` tables.

---

## 7. BACKEND API ENDPOINTS REFERENCE MATRIX

The system features 35 dedicated JSON/AJAX API endpoints residing in `api/`:

| Endpoint Filename | HTTP Method | Access Level | Description & Core Action |
|---|---|---|---|
| `api/ai_analyze_match.php` | `POST` | LYDO, Providers | Invokes Google Gemini API to generate contextual qualitative fit analysis for a candidate match. |
| `api/apply_to_opportunity.php` | `POST` | Youth | Submits an application to a job, vocational course, or scholarship (`is_application = 1`). |
| `api/background_global_sync.php` | CLI / GET | Cron / System | CLI background worker executing queued match recalculations. |
| `api/background_recalculate_scores.php` | `POST` | LYDO, System | Recalculates match scores asynchronously in the background. |
| `api/create_notification.php` | `POST` | LYDO, Providers | Creates an individual or targeted notification alert. |
| `api/delete_notification_group.php` | `POST` | LYDO | Deletes a custom notification broadcast group. |
| `api/get_create_profile_data.php` | `GET` | Staff | Returns JSON reference lists (barangays, skills, education) for profile encoding. |
| `api/get_dashboard_data.php` | `GET` | Authenticated | Aggregates live statistical data and chart metrics for dashboards. |
| `api/get_form_nonce.php` | `GET` | Authenticated | Issues single-use cryptographic form nonces preventing replay attacks. |
| `api/get_matching_data.php` | `GET` | LYDO, Providers | Returns ranked candidate matches and factor breakdowns for an opportunity. |
| `api/get_my_profile.php` / `get_my_profile_data.php` | `GET` | Youth | Returns profile data for the authenticated youth user. |
| `api/get_notifications_data.php` | `GET` | Authenticated | Returns paginated notifications and unread badge count for current user. |
| `api/get_notification_group_members.php` | `GET` | LYDO | Fetches user list belonging to a specific notification group. |
| `api/get_opportunities_data.php` | `GET` | Authenticated | Returns opportunity listings with active filters and required skills. |
| `api/get_opportunity_matches.php` | `GET` | LYDO, Providers | Returns candidate list matched against a specific opportunity. |
| `api/get_profiles_data.php` | `GET` | LYDO | Powers the KK Profiles master registry table with search, filter, and pagination. |
| `api/get_profile_detail.php` | `GET` | LYDO, SK | Returns full youth profile data for modal and dossier rendering. |
| `api/get_provider_reports_data.php` | `GET` | Providers | Returns cohort, placement, and applicant progress statistics. |
| `api/get_reports_data.php` | `GET` | LYDO, SK | Computes aggregated demographic, education, and employment reports. |
| `api/get_settings_data.php` | `GET` | LYDO | Returns system configuration key-value pairs. |
| `api/get_system_data.php` | `GET` | Public / Auth | Returns system reference lookup values (puroks, barangays, ID types). |
| `api/mark_notification_read.php` | `POST` | Authenticated | Marks a notification as read in `notification_reads`. |
| `api/process_matching_sync_queue.php` | `POST` / CLI | System | Processes pending jobs in `matching_score_sync_queue`. |
| `api/push_config.php` | `GET` | Public / Auth | Exposes VAPID public key for Web Push browser subscription. |
| `api/push_unread_notifications.php` | `POST` | System / Auth | Triggers Web Push delivery for unread notifications. |
| `api/remove_push_subscription.php` | `POST` | Authenticated | Unregisters a client's Web Push endpoint from `push_subscriptions`. |
| `api/report_stats.php` | `GET` | LYDO, SK | Returns summary counts for fast report preview cards. |
| `api/save_notification_group.php` | `POST` | LYDO | Saves a new custom notification broadcast group. |
| `api/save_push_subscription.php` | `POST` | Authenticated | Stores browser Web Push endpoint and crypto keys in database. |
| `api/send_notification.php` | `POST` | LYDO | Dispatches multi-channel broadcasts to roles, barangays, or groups. |
| `api/send_provider_notification.php` | `POST` | Providers | Dispatches applicant-targeted notices for an owned opportunity. |
| `api/test_email.php` | `POST` | LYDO | Sends a diagnostic test email via Brevo SMTP / API. |
| `api/test_push_notification.php` | `POST` | Authenticated | Dispatches a test Web Push alert to the current browser. |
| `api/trigger_global_sync.php` | `POST` | LYDO | Enqueues a full municipal recalculation across all youth and opportunities. |
| `api/update_matching_sync_setting.php` | `POST` | LYDO | Toggles the automatic background matching sync flag in `system_settings`. |
| `api/update_match_status.php` | `POST` | Providers, LYDO | Updates candidate match/application status (`Accepted`, `Hired`, etc.). |
| `api/update_notification_group.php` | `POST` | LYDO | Updates members and metadata of an existing broadcast group. |
| `api/update_theme.php` | `POST` | Authenticated | Saves dark/light UI mode preference for the user. |
| `api/youth_signup_verification.php` | `POST` | Public | Validates OTP verification codes during public youth registration. |

---

## 8. DATABASE SCHEMA & DATA MODEL

The system utilizes an InnoDB relational MySQL schema. The primary tables include:

```mermaid
erDiagram
    users ||--o{ osy_profiles : "owns/profiles"
    users ||--o{ opportunities : "creates"
    users ||--o{ notifications : "receives"
    users ||--o{ audit_logs : "triggers"
    users ||--o{ user_role_profiles : "has"
    osy_profiles ||--o{ osy_matches : "matched_with"
    opportunities ||--o{ osy_matches : "evaluated_against"
    opportunities ||--o{ opportunity_required_skills : "requires"
    notifications ||--o{ notification_reads : "tracked_by"
    notification_groups ||--o{ notification_group_members : "contains"

    users {
        int id PK
        string username
        string email
        string password
        string fullname
        string role "lydo, sk_chairman, employer, training_provider, youth"
        string barangay
        string status "Active, Pending, Suspended, Declined"
        int is_active
        datetime created_at
    }

    osy_profiles {
        int id PK
        int user_id FK
        string profile_type "OSY, Regular"
        string first_name
        string last_name
        string middle_name
        string suffix
        date date_of_birth
        int age
        string gender
        string civil_status
        string barangay
        string education_level
        string primary_skill
        text other_skills
        text interests
        string verification_status "Pending, Verified, Action Required"
        string status "Active, In Training, Employed, Inactive, Youth Eligibility Ended"
        string govt_id_image
        string image_path
        datetime created_at
    }

    opportunities {
        int id PK
        int provider_id FK
        string title
        string type "Job Opening, Vocational Training, Scholarship"
        text description
        string location
        string employment_type
        int slots
        date deadline
        string status "Open, Closed, Pending"
        datetime created_at
    }

    opportunity_required_skills {
        int id PK
        int opportunity_id FK
        string skill
        int importance_level
    }

    osy_matches {
        int id PK
        int osy_id FK
        int opportunity_id FK
        decimal match_score
        string status "Pending, Accepted, Rejected, Hired, Training Started"
        int is_application "0=Recommendation, 1=Formal Application"
        text ai_insight "Gemini qualitative fit explanation"
        datetime created_at
    }

    audit_logs {
        int id PK
        int user_id FK
        string actor_role
        string action
        string target_type
        int target_id
        datetime created_at
    }
```

---

## 9. ACADEMIC & THESIS WRITING GUIDELINES FOR AI ASSISTANTS

When an AI assistant uses this documentation to help draft, review, or refine a master's or undergraduate thesis, the following boundaries and academic conventions **must strictly be observed**:

### 9.1 Rules on Empirical Claims & Findings
1. **Never Invent Survey Findings or Statistics**: Do not fabricate empirical figures (e.g., do not claim "94.2% of Panaon youth reported higher employment" unless the user provides verified survey results from Chapter 4/5).
2. **Distinguish Capability from Deployment**: Clearly separate what the software engineering artifact is capable of doing (e.g., "The system supports SMS dispatch via Semaphore API") from real-world empirical implementation (e.g., "SMS dispatch was tested in a local staging environment").
3. **Legacy Schema Names vs. System Scope**: The underlying database tables retain legacy names such as `osy_profiles` and `osy_matches`. However, as documented in Section 3, the system profiles **both Out-of-School Youth (OSY) and Regular/In-School Youth**. An AI must never claim that the portal only serves OSY.

### 9.2 Rules on Artificial Intelligence & Ethics
1. **Accurate Description of Gemini Integration**: Do not claim that "Artificial Intelligence decides who gets hired" or that "AI calculates the match score". The matching score is computed by a **deterministic, weighted mathematical algorithm in PHP**. Google Gemini is utilized exclusively for **semantic skill equivalence mapping** and **generating qualitative narrative explanations** for human decision-makers.
2. **Human-in-the-Loop Governance**: Final decisions (approving youth profiles, accepting job applicants, admitting vocational trainees) are exclusively performed by authorized human personnel (SK Chairmen, PESO, TESDA, and LYDO officers).

### 9.3 Recommended Thesis Chapter Mapping
- **Chapter 1 (Introduction & Background)**: Reference Section 1 (Institutional Context, RA 10742, KK profiling challenges in Panaon).
- **Chapter 2 (Review of Related Literature & Systems)**: Reference Section 1.1 and 5 (E-governance in LGUs, skills matching algorithms, multi-channel citizen communication).
- **Chapter 3 (Methodology & System Architecture)**: Reference Section 2 (Technical Stack), Section 4 (Dual-Engine Matching Algorithm), Section 8 (Database Schema), and the software development lifecycle (SDLC - Agile/Iterative prototyping).
- **Chapter 4 (System Implementation & Page Features)**: Reference Section 6 (Exhaustive Page-by-Page breakdown) and Section 7 (API Matrix) to provide evidence of functional requirements satisfaction.
- **Chapter 5 (Summary, Conclusions & Recommendations)**: Reference future enhancements such as offline PWA synchronization, biometric integration, and province-wide scaling across Misamis Occidental.
