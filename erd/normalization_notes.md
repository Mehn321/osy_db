# Normalization Analysis: Panaon Youth Portal
## From 1NF to 5NF

> **Aiven live-schema status (2026-11-23):** The live Aiven MySQL `defaultdb` database was
> reduced from 32 inspected tables to 28 active or runtime-managed tables. The logical ERDs use whole-youth names such as
> `youth_profiles` and `youth_matches`; this is diagram terminology only. Existing live-table
> implementation names have not been renamed and application code has not been migrated.

---

## Observed Modeling Risks in the Current Schema

The following are risks to review in the implemented schema. A field is not automatically a
normal-form violation merely because it is text or is not a foreign key; the issue depends on
whether it stores multiple facts or creates a dependency/update anomaly.

### Findings and Design Options

| Table / attribute | Finding | Normalization interpretation |
|------------------|---------|--------------------------------|
| Youth profile `skills`, `interests`; opportunity `benefits`; multi-valued certificates or needs | These are text fields and may contain several values. | 1NF concern only when multiple independently meaningful values are stored in one field; use child/junction rows when values need individual search, constraints, or links. |
| Youth profile `barangay`, `education_level`, government-ID type; opportunity requirements | Repeated controlled labels are stored as text. | Not inherently a 2NF violation. Reference tables can improve consistency and prevent update anomalies when values are shared or centrally managed. |
| Youth profile `primary_skill` and `skills` | The primary skill may also appear in the skills list. | Potential overlapping facts; define one source of truth or a primary flag on a profile-skill junction. |
| Youth profile `age` and `date_of_birth` | Age can be derived when date of birth is known. | Potential redundant/derived data; keep age only when it is independently supplied or DOB is unavailable, with a clear consistency rule. |
| Youth profile government-ID attributes | A person may have multiple IDs. | Use one child row per ID when the application must record multiple IDs; this is a repeating-group/1NF concern only if they are packed into a single field. |
| `opportunities` type-specific attributes | Job and training records use different subsets of columns. | A subtype-table design may reduce irrelevant nullable columns; this alone does not prove a 3NF violation. |
| `notifications.recipient_type` and `recipient_id` | The ID's target is conditional on recipient type. | Referential-integrity limitation of a polymorphic reference; a recipient junction and separate audience model can provide enforceable FKs. |
| `attachments.entity_type` and `entity_id` | Current entity type is only `notification`. | A direct notification FK is simpler and enforceable; the generic pair is unnecessary while there is only one supported target. |
| `audit_logs.target_type` and `target_id` | Audit targets span entity types. | An intentional polymorphic audit pointer may be retained and documented; it is not an ordinary FK. |
| `system_references` | Categories and values share a generic reference table. | Usable for simple lookup values; add a category table/key if category consistency or category metadata is needed. |
| `notification_templates` | Template variables are embedded in text. | Acceptable template-engine content, not a normalization violation by itself. |

---

## Normalization Design Recommendations

### Controlled Scalar Attributes

The `gender` attribute is a single atomic value on each youth profile, so it does not violate
1NF and does not need a separate table solely for normalization. The current application
validates it against `Location::genders()` (`Male`, `Female`, `Other`), and the SQL dump uses
the same values in an `ENUM`. For this small, controlled domain, the recommended logical design
is an `ENUM` backed by application validation. If values later need labels, translations, or
independent administration, replace the enum with a gender-options lookup table and a foreign
key. This recommendation does not confirm the live database type: the runtime fallback schema
currently declares `gender` as `VARCHAR(20)`.

### Applying the Guidance Across the Split ERDs

Normalization is about dependencies and repeating facts, not choosing `VARCHAR` versus `ENUM`
for every column. Use the following guidance for the attributes shown in all five split ERDs.
These are recommendations for a normalized logical design; they do not imply that the current
database has been migrated.

| Attribute pattern in the ERDs | Recommended treatment | Normalization reason / qualification |
|---|---|---|
| `id`, `user_id`, `opportunity_id`, and other identifiers | Use integer identifiers; keep FK types and signedness identical to the referenced PK. Add `FK` only when the database enforces it. | Keys and constraints define relationships; the name `*_id` alone does not create referential integrity. |
| Names, email, phone, title, labels, URLs, and bounded codes | Use appropriately sized `VARCHAR`; use `TEXT` for long prose such as descriptions, messages, remarks, and notes. | These are already single-value facts. Normalize only if a field actually stores a repeating set or a separately managed entity. |
| Counts, scores, years, sizes, and amounts | Use numeric types (`INT` for counts and whole numbers; `DECIMAL` for exact monetary amounts). Keep flags as `BOOLEAN`/`TINYINT`. | Avoid storing numeric facts as text; keep units and precision appropriate to the value. |
| Dates and timestamps | Use `DATE` for calendar dates and `DATETIME`/`TIMESTAMP` for events. | A timestamp is an atomic value; separate date/time columns are not required unless they have independent meaning. |
| Small, stable controlled domains such as the current `gender` options, notification type, importance level, and delivery status | `ENUM` is reasonable when the list is fixed and only its value is needed. Use a lookup table when options need their own metadata, translation, administration, or frequent changes. | Neither choice is required by 1NF–3NF; the choice is about domain governance and update flexibility. |
| Workflow states and classifications (`status`, `verification_status`, `registration_status`, `profile_type`, `work_status`, `youth_classification`, roles, and recipient categories) | Keep a single scalar value, validate it centrally, and use a lookup table when the domain is expected to evolve or needs metadata. Avoid an enum whose values cannot represent the system's broader youth scope. | These are atomic values, but changing workflow vocabularies can make schema-level enums difficult to evolve. The dump and runtime fallback currently disagree for some of these columns. |
| Reused reference labels such as education level, barangay, government-ID type, and occupation | Prefer a reference table with a key when values must be consistent and are reused or independently maintained. | This avoids repeated spellings and update anomalies. The current `system_references` table stores category/value text and is not connected to these profile columns by FKs. |
| Location facts (`barangay`, `municipality`, `province`, `region`, transfer origin/destination, and `barangay_id`) | For a normalized redesign, use a location hierarchy and reference its lowest applicable key; avoid keeping both an unconstrained name and an unrelated numeric ID as competing sources of truth. | Current schemas contain text location fields and `barangay_id`, but no declared barangay table/FK; do not mark it as an enforced FK in the current ERD. |
| Repeating profile/opportunity values (`skills`, `interests`, multi-valued `certificates`, `specific_needs`, opportunity `benefits`, and any truly multi-valued training specializations) | Store one value per row in child/junction tables, with FKs to the owning profile/opportunity and to a catalog where appropriate. Keep a plain text field only when it is narrative rather than a list. | Comma-separated or multi-item text is a 1NF issue and cannot be reliably searched, constrained, or joined by individual value. `opportunity_required_skills` already models required skills as rows. |
| `age` alongside `date_of_birth` | Prefer `date_of_birth` as the source of truth and calculate age when needed; retain a separately supplied age only when DOB is legitimately unavailable and document how it is maintained. | Storing a changing derived value can create inconsistent data. |
| `users.fullname` alongside first/last name; `user_role_profiles.role` alongside `users.role`; `ai_usage_log.total_tokens` alongside prompt/response counts | Derive the value from its source fields or explicitly treat it as a synchronized snapshot/cache. | Duplicate facts can become inconsistent; keeping them requires a clear reason and consistency rule. |
| `notifications.recipient_type`/`recipient_id` | For a normalized redesign, represent specific recipients in a user-recipient junction table and broad audiences separately. | A type-dependent recipient ID is a polymorphic reference and cannot be enforced as one ordinary FK. |
| `attachments.entity_type`/`entity_id` | Since the current entity type is limited to `notification`, prefer a direct `notification_id` FK in a schema redesign. | A constant discriminator plus generic ID is unnecessary polymorphism and prevents a normal FK. |
| `audit_logs.target_type`/`target_id` | Keep as a documented polymorphic audit target unless audit targets are redesigned into separate typed references. | Audit history commonly spans multiple entity types; it is not an ordinary FK to one table. |

For relationships, distinguish the logical ERD edge from the database constraint. The split
diagrams mark intended FK references, including ones not enforced in the inspected DDL; the
README identifies the enforced subset. Candidate constraints such as `approved_by`, transfer
profile/requester/reviewer IDs, `provider_id`, attachment user IDs, and `audit_logs.actor_id`
require verified column compatibility, existing-data checks, and an agreed `ON DELETE` policy
before adding them to a migration.

### 1NF — First Normal Form
> *All columns must contain atomic (indivisible) values; no repeating groups.*

**Recommendations:**
- Model independently searchable profile skills and interests with `profile_skills` and `profile_interests` junctions.
- Use `profile_govt_ids` if a profile can have multiple government IDs.
- Use `opportunity_benefits` if benefits need to be searched or managed as individual values.
- Add `skills` and `interests` catalogs if standardized names are needed across profiles and opportunities.

### 2NF — Second Normal Form
> *Must be in 1NF + every non-key column must depend on the entire primary key.*

**Recommendations:**
- Use referenced location and education keys when values require consistent, centrally managed catalogs; raw text by itself is not a 2NF violation.
- Give junctions such as `profile_skills` and `profile_interests` composite keys that prevent duplicate pairs, and verify that each non-key attribute depends on the full key.

### 3NF — Third Normal Form
> *Must be in 2NF + no transitive dependencies (non-key → non-key).*

**Recommendations:**
- Calculate age from date of birth when DOB is available and authoritative; do not remove an independently supplied age without checking application requirements.
- Represent primary skill as a property of the profile-skill relationship rather than storing the same fact independently in both `primary_skill` and a list.
- Consider job/training subtype tables for genuinely type-specific opportunity attributes; this is a design option, not proof the current table violates 3NF.

### BCNF — Boyce-Codd Normal Form
> *Must be in 3NF + every determinant must be a candidate key.*

**Recommendations:**
- Verify functional dependencies against actual business rules and candidate keys before claiming BCNF.
- Unique constraints on `users.username`, `users.email`, and `system_settings.setting_key` identify candidate keys only when the columns are also non-null.
- These constraints do not certify every proposed table as BCNF.

### 4NF — Fourth Normal Form
> *Must be in BCNF + no multi-valued dependencies.*

**Recommendations:**
- Use separate child/junction tables for independent multi-valued facts such as government IDs, skills, and interests when each value must be independently managed.
- Represent specific notification recipients with a user-recipient junction and model broadcast audiences separately in a normalized redesign.

### 5NF — Fifth Normal Form (Project-Join Normal Form)
> *Must be in 4NF + no join dependencies that are not implied by candidate keys.*

**Recommendations:**
- Keep each match fact and its match-specific attributes together unless proven join dependencies justify decomposition.
- Check that any decompositions (including profile-skill relations with a primary marker) are lossless and do not introduce spurious rows.
- Treat 5NF as unverified until the join dependencies and candidate keys are formally checked.

---

## Proposed Normalized Table Summary (22 Tables)

This is a target logical design, not an inventory of tables currently deployed.

| # | Table | Purpose | Keys |
|---|-------|---------|------|
| 1 | `users` | Admin/Staff accounts | PK: id, UK: username, UK: email |
| 2 | `barangays` | Barangay lookup | PK: id, UK: name |
| 3 | `education_levels` | Education level lookup | PK: id, UK: name |
| 4 | `skills` | Skills catalog | PK: id, UK: name |
| 5 | `interests` | Interests catalog | PK: id, UK: name |
| 6 | `govt_id_types` | Government ID type catalog | PK: id, UK: name |
| 7 | `youth_profiles` | Core youth profile data | PK: id, FK: barangay_id, education_level_id, created_by |
| 8 | `profile_skills` | Profile ↔ Skill junction | PK: (profile_id, skill_id), FK: both |
| 9 | `profile_interests` | Profile ↔ Interest junction | PK: (profile_id, interest_id), FK: both |
| 10 | `profile_govt_ids` | Profile's government IDs | PK: id, FK: profile_id, govt_id_type_id |
| 11 | `opportunities` | Core opportunity data | PK: id, FK: created_by |
| 12 | `opportunity_benefits` | Opportunity ↔ Benefit | PK: id, FK: opportunity_id |
| 13 | `opportunity_job_details` | Job-specific attributes | PK: opportunity_id (1:1), FK |
| 14 | `opportunity_training_details` | Training-specific attributes | PK: opportunity_id (1:1), FK |
| 15 | `opportunity_scholarship_details` | Scholarship-specific attributes | PK: opportunity_id (1:1), FK |
| 16 | `opportunity_required_skills` | Skills required by opportunity | PK: (opportunity_id, skill_id), FK: both |
| 17 | `osy_matches` | Profile ↔ Opportunity matching | PK: id, UK: (profile_id, opportunity_id), FK: both |
| 18 | `notifications` | System notifications | PK: id, FK: created_by |
| 19 | `notification_recipients` | Specific notification targets | PK: (notification_id, profile_id), FK: both |
| 20 | `notification_templates` | Message templates | PK: id, FK: created_by |
| 21 | `system_settings` | Key-value configuration | PK: id, UK: setting_key |
| 22 | `audit_log` | Change tracking | PK: id, FK: user_id |
