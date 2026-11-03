# Project Context for AI

## System overview

This repository contains the Panaon Youth Portal, a PHP/MySQL web application for profiling and supporting the broader youth population, including but not limited to out-of-school youth (OSY). It includes opportunity management, skills matching, applications, notifications, messaging, reporting, and administrative workflows. OSY is a profile category, not the system's sole target group. The documented user groups are Youth, Employer, Training Provider, LYDO, and SK Chairman; verify role access in the current code before making claims about permissions.

The application is organized around PHP pages, JSON/API endpoints, reusable classes in `Classes/`, and a MySQL database. `init.php` loads the application classes and initializes the database schema from `database_dump.sql`. Matching behavior is implemented in `Classes/Matching.php`; AI-generated match explanations are handled separately by `api/ai_analyze_match.php` and `Classes/GeminiService.php`. Do not describe the scoring algorithm as AI-driven unless the relevant implementation supports that claim.

For the detailed system purpose, roles, workflows, capabilities, data model, integrations, limitations, and thesis-alignment guidance, read [docs/SYSTEM_GUIDE.md](../docs/SYSTEM_GUIDE.md) before answering broad system questions.

## Source-of-truth and discrepancy handling

- For current behavior, inspect the relevant page/API and class implementation.
- For the schema initialized by the application, consult `database_dump.sql` and verify whether relevant migration or runtime changes apply.
- Treat ERDs and older overview documents as design/reference material, not proof that a feature or schema is current.
- Resolve conflicts by checking the implementation and schema together. Report unresolved differences instead of silently choosing a version.
- Known example: matching code uses `osy_matches` and `osy_profiles`, while some ERD files describe `youth_matches` and `youth_profiles`. Check the live code/schema before changing or documenting these names.

## Thesis and academic-writing assistance

When helping revise a thesis or other system documentation:

- Compare each factual claim with current code, schema, tests, and supplied research materials.
- Separate implemented features from planned, documented-only, or unverified features.
- Call out mismatches and provide the evidence and file location; do not invent functionality, test results, statistics, study findings, or citations.
- Preserve the student's meaning and academic voice. Make proposed changes traceable to evidence and flag claims that require adviser or researcher confirmation.
- When given a thesis section, return a concise alignment table with the claim, system evidence, status (aligned / partially aligned / not implemented / needs confirmation), and a suggested correction.
- Use only references supplied or specifically requested by the user; never fabricate bibliographic details.

## Useful starting points

- [Application startup and schema initialization](../init.php)
- [Database schema loaded by the application](../database_dump.sql)
- [System actors and data flows](../CONTEXT_DIAGRAM.md)
- [ERD index and diagram scope](../erd/README.md)
- [Matching implementation](../Classes/Matching.php)
- [AI match insight endpoint](../api/ai_analyze_match.php)
- [Project overview](../README.md)
