# Panaon Youth Portal — ERD Documentation

This folder contains diagram specifications for the current Panaon Youth Portal schema and workflows.

## Source of truth

The diagrams were originally based on an inspection of the live Aiven MySQL database
`defaultdb` (reported as 28 tables). This connector audit could not reconnect to Aiven; its
verification is limited to the local dump, runtime migrations, and application queries. The
split diagrams use youth-oriented logical names. Direct messaging is omitted, and attachments
are notification-only. The logical names do not rename the deployed database; physical table
and column mappings are listed below. `database_dump.sql`, `init.php`, and runtime migrations
describe the application's install/update behavior; older schema exports in this folder are
historical design artifacts.

---

## 5-Piece Mermaid ERD (A4 Landscape Layout)

Because the database contains 20+ entities with rich relationships, the ERD is split into **5 modular, connected parts**:

The five split diagrams use left-to-right flow. Entity order and relationship direction are arranged to balance attribute-heavy tables around each relationship hub and reduce crossings. Mermaid controls exact placement and routing; when exporting, choose A4 landscape and fit the diagram to the page.

| File | Subsystem | Entities Included | Connectors |
|------|-----------|-------------------|------------|
| `accounts_security.mmd` | **Part 1: Accounts & Security** | `users`, `user_role_profiles`, `user_remember_tokens`, `user_trusted_devices`, `user_2fa_codes`, `user_password_history`, `login_attempts` | Connector proxies to Parts 2, 3, 4, and 5 |
| `youth_profiles.mmd` | **Part 2: Youth Profiles** | `youth_profiles`, `youth_barangay_transfers` | Connector proxies to Parts 1, 3, and 4 |
| `opportunities_matching.mmd` | **Part 3: Opportunities & Matching** | `opportunities`, `opportunity_required_skills`, `youth_matches`, `matching_score_sync_queue`, `ai_semantic_synonyms` | Connectors to Parts 1 and 2 |
| `notifications_communication.mmd` | **Part 4: Notifications & Communication** | `notifications`, `notification_reads`, `notification_templates`, `notification_groups`, `group_members`, `notification_group_users`, `attachments`, `push_subscriptions`, `push_notification_deliveries` | Connectors to Parts 1 and 2 |
| `system_operations.mmd` | **Part 5: Audit, AI & System Operations** | `audit_logs`, `ai_usage_log`, `system_settings`, `system_references` | Connector to Part 1 |

### Cross-Part Connector Map

| Connector | Relationship |
|-----------|--------------|
| `A` | `users` ↔ `youth_profiles.created_by` |
| `B` | `users` ↔ `youth_profiles.approved_by` |
| `C` | `users` ↔ `youth_barangay_transfers.requested_by` |
| `D` | `users` ↔ `youth_barangay_transfers.reviewed_by` |
| `E` | `users` ↔ `opportunities.created_by` |
| `F` | `users` ↔ `opportunities.provider_id` |
| `G` | `users` ↔ `notifications.created_by` |
| `H` | `users` ↔ specific `notifications.recipient_id` |
| `I` | `users` ↔ `notification_reads.user_id` |
| `J` | `users` ↔ `notification_templates.created_by` |
| `K` | `users` ↔ `notification_groups.created_by` |
| `L` | `users` ↔ `notification_group_users.user_id` |
| `M` | `users` ↔ `push_subscriptions.user_id` |
| `N` | `users` ↔ `push_notification_deliveries.user_id` |
| `O` | `users` ↔ `attachments.uploaded_by` |
| `P` | `users` ↔ `attachments.recipient_user_id` |
| `Q` | `users` ↔ optional `audit_logs.actor_id` |
| `R` | `youth_profiles` ↔ `youth_matches.youth_profile_id` |
| `S` | `youth_profiles` ↔ `group_members.youth_profile_id` |

#### Logical-to-physical youth names

| Logical ERD name | Physical schema name |
|------------------|---------------------|
| `youth_profiles` | `osy_profiles` |
| `youth_matches` | `osy_matches` |
| `youth_profiles.education_participation_reason` | `osy_profiles.reason_for_not_in_school` |
| `youth_matches.youth_profile_id` | `osy_matches.osy_id` |
| `youth_barangay_transfers.youth_profile_id` | `youth_barangay_transfers.profile_id` |
| `group_members.youth_profile_id` | `group_members.osy_id` |

The split diagrams show separate edges when distinct columns represent different roles. Here,
`FK` marks an intended logical foreign-key reference, even if the current database does not
enforce it. This is diagram notation only; it does not add a constraint. A relationship line or
`FK` marker is not proof that the database enforces referential integrity.

The local dump/runtime DDL declares these constraints: `user_remember_tokens.user_id`,
`user_trusted_devices.user_id`, `notifications.created_by`, both `notification_reads` references,
`notification_templates.created_by`, `opportunities.created_by`,
`opportunity_required_skills.opportunity_id`, both `youth_matches` references,
`youth_profiles.created_by`, `group_members.group_id`, both `notification_group_users`
references, and both `push_notification_deliveries` references. All other `FK` markers in the
split diagrams indicate logical references not declared in the inspected DDL, or references whose
table DDL is unavailable (`user_2fa_codes.user_id` and `user_password_history.user_id`).

`youth_profiles.barangay_id` has no referenced table in the local DDL. `attachments.entity_id`
is notification-only in the current schema and is shown as a logical reference; it has no
declared FK. The `users.created_by` self-reference is marked on the attribute but its connector
line is intentionally omitted to avoid drawing a `users` self-relationship. No database
constraints were added as part of this ERD update.

The ERD uses `varchar civil_status` because the runtime migration changes the dump's enum to
`VARCHAR(50)`. `profile_type` remains generic `string` because the dump and runtime fallback
disagree about its type. For `gender`, the ERD recommends `enum` with the current controlled
values (`Male`, `Female`, `Other`): these are the options exposed by `Location::genders()` and
the values declared by the dump. This is a design recommendation, not confirmation of the live
column type; the runtime fallback declares `VARCHAR(20)`.

Normalization does not require a separate gender table. `gender` is one atomic, single-valued
profile attribute, so it satisfies 1NF; it has no partial or transitive dependency that would
require decomposition for 2NF or 3NF. An `ENUM` is suitable while the set is small and controlled.
If options need metadata, localization, or independent administration, use a lookup table and a
foreign key instead. Keep application validation aligned with whichever domain is adopted.

The broader normalization recommendations for scalar types, controlled domains, repeating
values, derived attributes, and candidate keys across all five diagrams are in
[normalization_notes.md](./normalization_notes.md). They describe a recommended logical design,
not schema changes already deployed.

In Mermaid entity attributes, `FK` documents the logical reference. See the list above to
distinguish which of those references are enforced by the local DDL and migrations.

For this connector audit, the available evidence was [database_dump.sql](../database_dump.sql),
[schema_updates.php](../includes/schema_updates.php), the files in [migrations/](../migrations/),
and application queries. A live Aiven connection was unavailable, so production-only schema
details could not be verified. The local schema/runtime includes `system_references` and
`ai_semantic_synonyms`; both are shown as standalone tables because they have no declared
foreign-key relationships to the displayed entities. The code references `user_2fa_codes` and
`user_password_history`, but no creation DDL for those tables was found in the local dump or
migrations; their `user_id` relationships and full deployment attributes remain unverified.

### Complete / Unified Diagram
- `youth_schema_connectors.mmd` — The entire database schema in one file showing all cross-subsystem relationships. The split files use matched letter-only connector entities `A`–`S`; Mermaid renders each bare entity name as a box without an empty attribute block.

### Use Case Diagram
- `use_case_diagram.mmd` — Updated behavioral use-case diagram for the current Youth, PESO, TESDA, SK Chairman, and LYDO workflows.

---

## Reference & Normalization Documentation

| File | Description |
|------|-------------|
| `normalization_notes.md` | Comprehensive normalization breakdown (1NF → 5NF) |
| `database_normalized.sql` | Executable DDL schema for the normalized database |
| `complete_system_schema.sql` | Historical schema export; not the current Aiven schema |
| `erd_normalized.html` | Interactive browser-based canvas ERD viewer |

Other legacy exports (`municipal_kk_profiling (1).sql`, `youth_normalized_schema.sql`, and
`youth_normalized_schema.dbml`) describe older designs and may include removed features.
