# Municipal KK / OSY Profiling System — ERD Documentation

This folder contains the Entity-Relationship Diagram (ERD) specifications for the **Municipal KK / OSY Profiling & Opportunity Matching System**, normalized from **1NF through 5NF**.

---

## 3-Piece Mermaid ERD (Optimized for Mermaid AI & Visual Tools)

Because the database contains 20+ entities with rich relationships, the ERD is split into **3 modular, connected parts**:

| File | Subsystem | Entities Included | Connectors |
|------|-----------|-------------------|------------|
| `youth_users.mmd` | **Part 1: Profiling & Users** | `users`, `barangays`, `education_levels`, `youth_profiles`, `skills`, `interests`, `govt_id_types`, `profile_skills`, `profile_interests`, `profile_govt_ids` | Connectors [A] to Part 2, [B] to Part 3 |
| `opportunities_matching.mmd` | **Part 2: Opportunities & Matching** | `opportunities`, `opportunity_job_details`, `opportunity_training_details`, `opportunity_scholarship_details`, `opportunity_benefits`, `opportunity_skills`, `osy_matches` | Connectors [A] from Part 1, [C] to Part 3 |
| `communication_system.mmd` | **Part 3: Communication & System** | `messages`, `notifications`, `notification_recipients`, `notification_templates`, `user_2fa_codes`, `audit_logs`, `system_settings`, `ai_usage_log` | Connectors [B] from Part 1, [C] from Part 2 |

### Complete / Unified Diagram
- `youth_schema_connectors.mmd` — The entire database schema in one file showing all cross-subsystem connectors [A1-A3], [B1-B7], and [C1-C2].

---

## Reference & Normalization Documentation

| File | Description |
|------|-------------|
| `normalization_notes.md` | Comprehensive normalization breakdown (1NF → 5NF) |
| `database_normalized.sql` | Executable DDL schema for the normalized database |
| `complete_system_schema.sql` | Production system database schema |
| `erd_normalized.html` | Interactive browser-based canvas ERD viewer |
