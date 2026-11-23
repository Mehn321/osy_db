# Panaon Youth Portal — ERD Documentation

This folder contains diagram specifications for the current Panaon Youth Portal schema and workflows.

## Source of truth

The current diagrams are based on an inspection of the live Aiven MySQL database `defaultdb`
(28 tables). Direct messaging has been removed; the live schema has no `messages` table, and
attachments are notification-only. Logical diagram names use whole-youth terminology:

- `youth_profiles`
- `youth_matches`
- `youth_profile_id` in junction relationships

The live Aiven database still uses its existing implementation names. The current diagrams use
logical youth labels and omit direct messaging. `database_dump.sql`, `init.php`, and runtime
migrations describe the application's install/update behavior; older schema exports in this
folder are historical design artifacts and are not the live database source of truth.

---

## 3-Piece Mermaid ERD (Optimized for Mermaid AI & Visual Tools)

Because the database contains 20+ entities with rich relationships, the ERD is split into **3 modular, connected parts**:

| File | Subsystem | Entities Included | Connectors |
|------|-----------|-------------------|------------|
| `youth_users.mmd` | **Part 1: Accounts & Youth Profiles** | `users`, `user_role_profiles`, `youth_profiles`, `youth_barangay_transfers`, security tables | Connectors to Parts 2 and 3 |
| `opportunities_matching.mmd` | **Part 2: Opportunities & Matching** | `opportunities`, `opportunity_required_skills`, `youth_matches`, `matching_score_sync_queue` | Connectors to Parts 1 and 3 |
| `communication_system.mmd` | **Part 3: Notifications & System** | `notifications`, `notification_reads`, `notification_role_recipients`, `notification_templates`, `notification_groups`, `group_members`, `notification_group_users`, `attachments`, `push_notification_deliveries`, `push_subscriptions`, `audit_logs`, `ai_usage_log`, `system_settings`, `application_migrations` | Connectors to Parts 1 and 2 |

### Complete / Unified Diagram
- `youth_schema_connectors.mmd` — The entire database schema in one file showing all cross-subsystem connectors [A1-A3], [B1-B7], and [C1-C2].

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
