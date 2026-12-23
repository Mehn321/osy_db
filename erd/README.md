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

## 5-Piece Mermaid ERD (Optimized for Mermaid AI & Visual Tools)

Because the database contains 20+ entities with rich relationships, the ERD is split into **5 modular, connected parts**:

| File | Subsystem | Entities Included | Connectors |
|------|-----------|-------------------|------------|
| `accounts_security.mmd` | **Part 1: Accounts & Security** | `users`, `user_role_profiles`, trusted devices, 2FA codes, password history | Connector proxies to Parts 2, 3, 4, and 5 |
| `youth_profiles.mmd` | **Part 2: Youth Profiles** | `osy_profiles`, `youth_barangay_transfers` | Connector proxies to Parts 1, 3, and 4 |
| `opportunities_matching.mmd` | **Part 3: Opportunities & Matching** | `opportunities`, `opportunity_required_skills`, `youth_matches`, `matching_score_sync_queue` | Connectors to Parts 1 and 2 |
| `notifications_communication.mmd` | **Part 4: Notifications & Communication** | `notifications`, notification reads/templates/groups, attachments, push subscriptions and deliveries | Connectors to Parts 1 and 2 |
| `system_operations.mmd` | **Part 5: Audit, AI & System Operations** | `audit_logs`, `ai_usage_log`, `system_settings` | Connector to Part 1 |

### Cross-Part Connector Map

| Connector | Relationship |
|-----------|--------------|
| `A` | Accounts ↔ Youth Profiles (`users` ↔ `osy_profiles`) |
| `B` | Accounts ↔ Opportunities (`users` ↔ `opportunities`) |
| `C` | Accounts ↔ Notifications (`users` ↔ `notifications`) |
| `D` | Accounts ↔ System Operations (`users` ↔ `audit_logs`) |
| `E` | Youth Profiles ↔ Opportunities (`osy_profiles` ↔ `osy_matches`) |
| `F` | Youth Profiles ↔ Notifications (`osy_profiles` ↔ `group_members`) |

### Complete / Unified Diagram
- `youth_schema_connectors.mmd` — The entire database schema in one file showing all cross-subsystem relationships. The split files use matched letter-only connector entities `A`–`F`; Mermaid renders each bare entity name as a box without an empty attribute block.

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
