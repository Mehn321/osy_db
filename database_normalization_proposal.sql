-- Compatibility-first normalization proposal for the Aiven schema snapshot.
-- This is a DDL proposal, not a production migration or a complete replacement
-- for aiven-database-create-only-2026-12-02.sql.
--
-- Confirmed from current application code:
--   * OSY profile primary_skill and skills are combined and split as terms.
--   * OSY profile interests are split as terms.
--   * Opportunity required skills are stored as one text value per row.
--
-- Populate these relations and update application reads/writes before
-- deprecating the legacy text columns/table. Do not drop legacy data first.

CREATE TABLE skill_catalog (
    skill_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    skill_name VARCHAR(100) NOT NULL,
    PRIMARY KEY (skill_id),
    UNIQUE KEY uq_skill_catalog_name (skill_name)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

CREATE TABLE osy_profile_skills (
    profile_id INT NOT NULL,
    skill_id INT UNSIGNED NOT NULL,
    skill_type ENUM('primary', 'additional') NOT NULL DEFAULT 'additional',
    primary_profile_id INT
        GENERATED ALWAYS AS (
            CASE WHEN skill_type = 'primary' THEN profile_id ELSE NULL END
        ) STORED,
    PRIMARY KEY (profile_id, skill_id),
    UNIQUE KEY uq_osy_profile_single_primary_skill (primary_profile_id),
    KEY idx_osy_profile_skills_skill (skill_id),
    CONSTRAINT fk_osy_profile_skills_profile
        FOREIGN KEY (profile_id) REFERENCES osy_profiles (id)
        ON DELETE CASCADE,
    CONSTRAINT fk_osy_profile_skills_skill
        FOREIGN KEY (skill_id) REFERENCES skill_catalog (skill_id)
        ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

CREATE TABLE interest_catalog (
    interest_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    interest_name VARCHAR(150) NOT NULL,
    PRIMARY KEY (interest_id),
    UNIQUE KEY uq_interest_catalog_name (interest_name)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

CREATE TABLE osy_profile_interests (
    profile_id INT NOT NULL,
    interest_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (profile_id, interest_id),
    KEY idx_osy_profile_interests_interest (interest_id),
    CONSTRAINT fk_osy_profile_interests_profile
        FOREIGN KEY (profile_id) REFERENCES osy_profiles (id)
        ON DELETE CASCADE,
    CONSTRAINT fk_osy_profile_interests_interest
        FOREIGN KEY (interest_id) REFERENCES interest_catalog (interest_id)
        ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

CREATE TABLE opportunity_skill_requirements (
    opportunity_id INT NOT NULL,
    skill_id INT UNSIGNED NOT NULL,
    importance_level ENUM('Required', 'Preferred', 'Nice to have')
        NOT NULL DEFAULT 'Required',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (opportunity_id, skill_id),
    KEY idx_opportunity_skill_requirements_skill (skill_id),
    CONSTRAINT fk_opportunity_skill_requirements_opportunity
        FOREIGN KEY (opportunity_id) REFERENCES opportunities (id)
        ON DELETE CASCADE,
    CONSTRAINT fk_opportunity_skill_requirements_skill
        FOREIGN KEY (skill_id) REFERENCES skill_catalog (skill_id)
        ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- Further candidates require business-rule and data review before migration:
--   * osy_profiles.age is derivable from date_of_birth, but existing age-only
--     records and application/report dependencies must be checked first.
--   * opportunities.training_provider may duplicate provider_id, but only
--     after every legacy provider string is mapped to a users.id.
--   * ai_usage_log.total_tokens may be derivable from prompt_tokens and
--     response_tokens; confirm provider semantics and application writes first.
--   * certificates, benefits, hiring_focus, and training_specializations are
--     free-text fields in the current UI; do not split them without agreed
--     value semantics and migration rules.
--
-- 5NF cannot be certified from DDL alone. It requires verified join
-- dependencies; no additional decomposition is asserted here without them.
