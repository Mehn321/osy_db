-- Normalized Schema Proposal (1NF through 5NF) for the Panaon Youth Portal.
-- Design artifact only. Not applied to Aiven or to the application.
--
-- Practical 1NF -> 5NF normalization without unnecessary 1:1 or micro-catalog bloat:
--   * 1NF: Multi-valued fields split into child/junction tables
--     (youth_profile_skills, youth_profile_interests, youth_profile_specific_needs,
--      youth_profile_certificates, youth_govt_ids, opportunity_benefits,
--      opportunity_required_skills, provider_focus_terms).
--   * 2NF / 3NF: Shared lookups extracted to barangays, education_levels, courses,
--     skill_catalog, and govt_id_types; derived/redundant columns removed
--     (youth_profiles.age, youth_age_group, address, primary_skill, flat geo text;
--      opportunities.experience_req; users.is_active, provider_type, official_provider_key,
--      barangay; ai_usage_log.total_tokens; audit_logs.actor_role; user_role_profiles.role).
--   * 4NF / 5NF: Independent multi-valued facts and notification/attachment recipients
--     live in separate relations; composite keys verified for project-join integrity.

CREATE DATABASE IF NOT EXISTS `panaon_youth_portal_normalized`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `panaon_youth_portal_normalized`;

SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================================
-- 1. Core Lookup & Configuration Tables
-- ============================================================================

CREATE TABLE `barangays` (
  `barangay_id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`barangay_id`),
  UNIQUE KEY `uq_barangays_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `education_levels` (
  `education_level_id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` smallint unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`education_level_id`),
  UNIQUE KEY `uq_education_levels_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `courses` (
  `course_id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`course_id`),
  UNIQUE KEY `uq_courses_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Open vocabulary, not a fixed whitelist. When a submitted skill is not found,
-- add it here and link the profile/opportunity to its skill_id. The
-- case-insensitive unique name prevents case-only duplicate entries.
CREATE TABLE `skill_catalog` (
  `skill_id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Open-ended canonical skill name; new user-entered skills may be added',
  PRIMARY KEY (`skill_id`),
  UNIQUE KEY `uq_skill_catalog_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `govt_id_types` (
  `govt_id_type_id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`govt_id_type_id`),
  UNIQUE KEY `uq_govt_id_types_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `system_settings` (
  `setting_key` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `setting_value` text COLLATE utf8mb4_unicode_ci,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `application_migrations` (
  `migration_key` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `applied_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`migration_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 2. Users, Office/Provider Profiles & Security
-- ============================================================================

CREATE TABLE `users` (
  `user_id` int NOT NULL AUTO_INCREMENT,
  `username` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email_verified_at` datetime DEFAULT NULL,
  `phone_verified_at` datetime DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `fullname` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `role` enum('admin','lydo','sk_chairman','youth','employer','training_provider') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'lydo',
  -- Enforces at most one official PESO ('employer') and one official TESDA ('training_provider') account.
  `singleton_provider_role` varchar(32) COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (
    CASE WHEN `role` IN ('employer','training_provider') THEN CAST(`role` AS CHAR(32)) ELSE NULL END
  ) STORED,
  `status` enum('Active','Pending','Declined','Suspended','Action Required') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Active',
  `image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `temp_password_required` tinyint(1) NOT NULL DEFAULT '0',
  `approval_remark` text COLLATE utf8mb4_unicode_ci,
  `created_by` int DEFAULT NULL,
  `last_login` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`),
  UNIQUE KEY `uq_users_single_official_provider` (`singleton_provider_role`),
  KEY `idx_users_role` (`role`),
  KEY `idx_users_created_by` (`created_by`),
  CONSTRAINT `fk_users_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_role_profiles` (
  `user_role_profile_id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `barangay_id` int unsigned DEFAULT NULL,
  `job_title` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `department` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `office_location` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bio` text COLLATE utf8mb4_unicode_ci,
  `official_position` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `term_start` date DEFAULT NULL,
  `term_end` date DEFAULT NULL,
  `office_contact` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `organization_name` varchar(180) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `industry` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `organization_address` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `website` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `accreditation` varchar(180) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `provider_document_path` text COLLATE utf8mb4_unicode_ci,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_role_profile_id`),
  UNIQUE KEY `uq_user_role_profiles_user` (`user_id`),
  KEY `idx_user_role_profiles_barangay` (`barangay_id`),
  CONSTRAINT `fk_user_role_profiles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_user_role_profiles_barangay` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`barangay_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `provider_focus_terms` (
  `provider_focus_term_id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `term` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`provider_focus_term_id`),
  UNIQUE KEY `uq_provider_focus_terms_user_term` (`user_id`,`term`),
  CONSTRAINT `fk_provider_focus_terms_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_security_settings` (
  `user_security_setting_id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `two_factor_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `alert_email_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `last_password_changed_at` datetime DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_security_setting_id`),
  UNIQUE KEY `uq_user_security_settings_user` (`user_id`),
  CONSTRAINT `fk_user_security_settings_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_2fa_codes` (
  `user_2fa_code_id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `channel` enum('email','phone') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'email',
  `purpose` enum('login','signup') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'login',
  `otp_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` datetime NOT NULL,
  `attempts` int NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `consumed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`user_2fa_code_id`),
  KEY `idx_user_2fa_active` (`user_id`,`consumed_at`,`expires_at`),
  CONSTRAINT `fk_user_2fa_codes_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_login_events` (
  `login_event_id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` varchar(1000) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `login_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `login_result` enum('success','failed') COLLATE utf8mb4_unicode_ci NOT NULL,
  `failure_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`login_event_id`),
  KEY `idx_user_login_events_user` (`user_id`),
  KEY `idx_user_login_events_result` (`login_result`),
  CONSTRAINT `fk_user_login_events_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_password_history` (
  `password_history_id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`password_history_id`),
  KEY `idx_password_history_user` (`user_id`),
  CONSTRAINT `fk_user_password_history_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_remember_tokens` (
  `remember_token_id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `selector` char(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `validator_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_used_at` datetime DEFAULT NULL,
  PRIMARY KEY (`remember_token_id`),
  UNIQUE KEY `uniq_user_remember_selector` (`selector`),
  KEY `idx_user_remember_user` (`user_id`),
  KEY `idx_user_remember_expiry` (`expires_at`),
  CONSTRAINT `fk_user_remember_tokens_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_trusted_devices` (
  `trusted_device_id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `token_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'bcrypt hash of the 64-char random token stored in cookie',
  `device_label` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT 'Parsed browser/OS label for display in profile',
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_used_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `expires_at` datetime NOT NULL,
  PRIMARY KEY (`trusted_device_id`),
  KEY `idx_user_trusted_devices_user` (`user_id`),
  KEY `idx_user_trusted_devices_expires` (`expires_at`),
  CONSTRAINT `fk_user_trusted_devices_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 3. Youth Profiles & Multi-Valued Child Relations (1NF -> 5NF)
-- ============================================================================

CREATE TABLE `youth_profiles` (
  `youth_profile_id` int NOT NULL AUTO_INCREMENT,
  `user_id` int DEFAULT NULL,
  `profile_type` enum('OSY','Regular') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Regular',
  `first_name` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `middle_name` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_name` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `suffix` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `gender` enum('Male','Female','Other') COLLATE utf8mb4_unicode_ci NOT NULL,
  `civil_status` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Single',
  `education_level_id` int unsigned DEFAULT NULL,
  `course_id` int unsigned DEFAULT NULL,
  `experience_years` int DEFAULT NULL,
  `preferred_employment_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `barangay_id` int unsigned DEFAULT NULL,
  `purok` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reason_for_not_in_school` text COLLATE utf8mb4_unicode_ci,
  `engagement_status` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `eligibility_status` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Eligible',
  `occupation` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Active',
  `deactivation_reason` text COLLATE utf8mb4_unicode_ci,
  `image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `registration_status` enum('Drafting','Submitted','Approved') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Drafting',
  `verification_status` enum('Drafting','Pending','Verified','Rejected','Action Required','Declined') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Drafting',
  `verification_remark` text COLLATE utf8mb4_unicode_ci,
  `consent_accepted` tinyint(1) NOT NULL DEFAULT '0',
  `youth_classification` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `work_status` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_sk_voter` tinyint(1) DEFAULT NULL,
  `is_national_voter` tinyint(1) DEFAULT NULL,
  `attended_kk_assembly` tinyint(1) DEFAULT NULL,
  `kk_assembly_attendance_count` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `kk_assembly_absence_reason` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `voted_last_sk_election` tinyint(1) DEFAULT NULL,
  `approved_by` int DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`youth_profile_id`),
  UNIQUE KEY `uq_youth_profiles_user` (`user_id`),
  KEY `idx_youth_status` (`status`),
  KEY `idx_youth_barangay` (`barangay_id`),
  KEY `idx_youth_education` (`education_level_id`),
  KEY `idx_youth_course` (`course_id`),
  KEY `idx_youth_approver` (`approved_by`),
  CONSTRAINT `fk_youth_profiles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_youth_profiles_education` FOREIGN KEY (`education_level_id`) REFERENCES `education_levels` (`education_level_id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_youth_profiles_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`course_id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_youth_profiles_barangay` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`barangay_id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_youth_profiles_approver` FOREIGN KEY (`approved_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `youth_profile_skills` (
  `youth_profile_skill_id` int NOT NULL AUTO_INCREMENT,
  `youth_profile_id` int NOT NULL,
  `skill_id` int unsigned NOT NULL,
  `skill_type` enum('primary','additional') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'additional',
  `primary_profile_id` int GENERATED ALWAYS AS (
    CASE WHEN `skill_type` = 'primary' THEN `youth_profile_id` ELSE NULL END
  ) STORED,
  PRIMARY KEY (`youth_profile_skill_id`),
  UNIQUE KEY `uq_youth_profile_skills_pair` (`youth_profile_id`,`skill_id`),
  UNIQUE KEY `uq_youth_profile_single_primary_skill` (`primary_profile_id`),
  KEY `idx_youth_profile_skills_skill` (`skill_id`),
  CONSTRAINT `fk_youth_profile_skills_profile` FOREIGN KEY (`youth_profile_id`) REFERENCES `youth_profiles` (`youth_profile_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_youth_profile_skills_skill` FOREIGN KEY (`skill_id`) REFERENCES `skill_catalog` (`skill_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `youth_profile_interests` (
  `youth_profile_interest_id` int NOT NULL AUTO_INCREMENT,
  `youth_profile_id` int NOT NULL,
  `interest` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`youth_profile_interest_id`),
  UNIQUE KEY `uq_youth_profile_interests_pair` (`youth_profile_id`,`interest`),
  CONSTRAINT `fk_youth_profile_interests_profile` FOREIGN KEY (`youth_profile_id`) REFERENCES `youth_profiles` (`youth_profile_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `youth_profile_specific_needs` (
  `youth_profile_specific_need_id` int NOT NULL AUTO_INCREMENT,
  `youth_profile_id` int NOT NULL,
  `specific_need` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`youth_profile_specific_need_id`),
  UNIQUE KEY `uq_youth_profile_specific_needs_pair` (`youth_profile_id`,`specific_need`),
  CONSTRAINT `fk_youth_profile_needs_profile` FOREIGN KEY (`youth_profile_id`) REFERENCES `youth_profiles` (`youth_profile_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `youth_profile_certificates` (
  `youth_certificate_id` int NOT NULL AUTO_INCREMENT,
  `youth_profile_id` int NOT NULL,
  `certificate_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `document_path` text COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`youth_certificate_id`),
  UNIQUE KEY `uq_youth_profile_certificate` (`youth_profile_id`,`certificate_name`),
  CONSTRAINT `fk_youth_profile_certificates_profile` FOREIGN KEY (`youth_profile_id`) REFERENCES `youth_profiles` (`youth_profile_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `youth_govt_ids` (
  `youth_govt_id` int NOT NULL AUTO_INCREMENT,
  `youth_profile_id` int NOT NULL,
  `govt_id_type_id` int unsigned NOT NULL,
  `id_number` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`youth_govt_id`),
  UNIQUE KEY `uq_youth_govt_id_profile_type` (`youth_profile_id`,`govt_id_type_id`),
  UNIQUE KEY `uq_youth_govt_id_type_number` (`govt_id_type_id`,`id_number`),
  CONSTRAINT `fk_youth_govt_ids_profile` FOREIGN KEY (`youth_profile_id`) REFERENCES `youth_profiles` (`youth_profile_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_youth_govt_ids_type` FOREIGN KEY (`govt_id_type_id`) REFERENCES `govt_id_types` (`govt_id_type_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `youth_barangay_transfers` (
  `transfer_id` int NOT NULL AUTO_INCREMENT,
  `youth_profile_id` int NOT NULL,
  `from_barangay_id` int unsigned NOT NULL,
  `to_barangay_id` int unsigned NOT NULL,
  `status` enum('Pending','Approved','Rejected','Cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending',
  `request_remark` text COLLATE utf8mb4_unicode_ci,
  `review_remark` text COLLATE utf8mb4_unicode_ci,
  `requested_by` int NOT NULL,
  `reviewed_by` int DEFAULT NULL,
  `requested_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `reviewed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`transfer_id`),
  KEY `idx_transfer_from_barangay` (`from_barangay_id`),
  KEY `idx_transfer_destination` (`to_barangay_id`,`status`),
  KEY `idx_transfer_profile` (`youth_profile_id`,`status`),
  KEY `idx_transfer_requester` (`requested_by`),
  KEY `idx_transfer_reviewer` (`reviewed_by`),
  CONSTRAINT `chk_youth_transfers_distinct_barangay` CHECK (`from_barangay_id` <> `to_barangay_id`),
  CONSTRAINT `fk_youth_transfers_profile` FOREIGN KEY (`youth_profile_id`) REFERENCES `youth_profiles` (`youth_profile_id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_youth_transfers_from_barangay` FOREIGN KEY (`from_barangay_id`) REFERENCES `barangays` (`barangay_id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_youth_transfers_to_barangay` FOREIGN KEY (`to_barangay_id`) REFERENCES `barangays` (`barangay_id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_youth_transfers_requester` FOREIGN KEY (`requested_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_youth_transfers_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 4. Opportunities, Matching & AI
-- ============================================================================

CREATE TABLE `opportunities` (
  `opportunity_id` int NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `opportunity_type` enum('Job Opening','Vocational Training','Scholarship') COLLATE utf8mb4_unicode_ci NOT NULL,
  `employment_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `work_schedule` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `training_provider` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `duration` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `modality` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `certification` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `education_level_id` int unsigned DEFAULT NULL,
  `course_id` int unsigned DEFAULT NULL,
  `experience_years` int DEFAULT NULL,
  `age_min` int DEFAULT NULL,
  `age_max` int DEFAULT NULL,
  `location` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `compensation` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `total_slots` int NOT NULL DEFAULT '10',
  `deadline` date DEFAULT NULL,
  `status` enum('Open','Closed','Pending','Training Started','Training Completed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Open',
  `created_by` int DEFAULT NULL,
  `provider_id` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`opportunity_id`),
  KEY `idx_opportunity_type` (`opportunity_type`),
  KEY `idx_opportunity_status` (`status`),
  KEY `idx_opportunity_education` (`education_level_id`),
  KEY `idx_opportunity_course` (`course_id`),
  KEY `idx_opportunity_creator` (`created_by`),
  KEY `idx_opportunity_provider` (`provider_id`),
  CONSTRAINT `fk_opportunities_education` FOREIGN KEY (`education_level_id`) REFERENCES `education_levels` (`education_level_id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_opportunities_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`course_id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_opportunities_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_opportunities_provider` FOREIGN KEY (`provider_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `opportunity_benefits` (
  `opportunity_benefit_id` int NOT NULL AUTO_INCREMENT,
  `opportunity_id` int NOT NULL,
  `benefit` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`opportunity_benefit_id`),
  UNIQUE KEY `uq_opportunity_benefits_pair` (`opportunity_id`,`benefit`),
  CONSTRAINT `fk_opportunity_benefits_opp` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`opportunity_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `opportunity_required_skills` (
  `opportunity_required_skill_id` int NOT NULL AUTO_INCREMENT,
  `opportunity_id` int NOT NULL,
  `skill_id` int unsigned NOT NULL,
  `importance_level` enum('Required','Preferred','Nice to have') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Required',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`opportunity_required_skill_id`),
  UNIQUE KEY `uq_opportunity_required_skills_pair` (`opportunity_id`,`skill_id`),
  KEY `idx_opportunity_required_skills_skill` (`skill_id`),
  CONSTRAINT `fk_opportunity_required_skills_opp` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`opportunity_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_opportunity_required_skills_skill` FOREIGN KEY (`skill_id`) REFERENCES `skill_catalog` (`skill_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `youth_matches` (
  `match_id` int NOT NULL AUTO_INCREMENT,
  `youth_profile_id` int NOT NULL,
  `opportunity_id` int NOT NULL,
  `match_score` int NOT NULL DEFAULT '0',
  `semantic_status` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'fallback',
  `is_application` tinyint(1) NOT NULL DEFAULT '0',
  `status` enum('Pending','Accepted','Rejected','Cancelled','Training Started','Training Completed','In Progress','Completed','Hired','Fired') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `ai_insight` text COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`match_id`),
  UNIQUE KEY `uq_youth_matches_profile_opp` (`youth_profile_id`,`opportunity_id`),
  KEY `idx_matches_opportunity` (`opportunity_id`),
  KEY `idx_matches_score` (`match_score`),
  KEY `idx_matches_status` (`status`),
  KEY `idx_matches_semantic_status` (`semantic_status`),
  CONSTRAINT `fk_youth_matches_profile` FOREIGN KEY (`youth_profile_id`) REFERENCES `youth_profiles` (`youth_profile_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_youth_matches_opportunity` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`opportunity_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `youth_match_score_factors` (
  `match_score_factor_id` int NOT NULL AUTO_INCREMENT,
  `match_id` int NOT NULL,
  `factor_order` smallint unsigned NOT NULL,
  `label` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `score` decimal(5,2) NOT NULL,
  `status` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL,
  `detail` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `semantic_used` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`match_score_factor_id`),
  UNIQUE KEY `uq_youth_match_score_factors_order` (`match_id`,`factor_order`),
  CONSTRAINT `fk_youth_match_score_factors_match` FOREIGN KEY (`match_id`) REFERENCES `youth_matches` (`match_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `matching_score_sync_queue` (
  `work_key` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `generation` bigint unsigned NOT NULL DEFAULT '1',
  `requested_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`work_key`),
  KEY `idx_matching_sync_requested` (`requested_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `ai_semantic_synonyms` (
  `synonym_id` int NOT NULL AUTO_INCREMENT,
  `term_a` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `term_b` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'general',
  `source` enum('system_seed','gemini_learned') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'gemini_learned',
  `confidence` float NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`synonym_id`),
  UNIQUE KEY `uniq_synonym_pair` (`term_a`,`term_b`),
  KEY `idx_term_b` (`term_b`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `ai_usage_log` (
  `usage_log_id` int NOT NULL AUTO_INCREMENT,
  `endpoint` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'generateContent',
  `model` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `prompt_tokens` int NOT NULL DEFAULT '0',
  `response_tokens` int NOT NULL DEFAULT '0',
  `http_status` int NOT NULL DEFAULT '200',
  `success` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`usage_log_id`),
  KEY `idx_ai_usage_date` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 5. Notifications, Groups, Attachments, Push & Audit Logs
-- ============================================================================

CREATE TABLE `notifications` (
  `notification_id` int NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('Opportunity','Match','System','Reminder','AI_Credit') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'System',
  `recipient_type` enum('All','OSY','Specific','Role') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'All',
  `status` enum('Sent','Read','Failed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Sent',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`notification_id`),
  KEY `idx_notifications_creator` (`created_by`),
  KEY `idx_notification_type` (`type`),
  CONSTRAINT `fk_notifications_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notification_user_recipients` (
  `notification_user_recipient_id` int NOT NULL AUTO_INCREMENT,
  `notification_id` int NOT NULL,
  `user_id` int NOT NULL,
  PRIMARY KEY (`notification_user_recipient_id`),
  UNIQUE KEY `uq_notification_user_recipients_pair` (`notification_id`,`user_id`),
  KEY `idx_notification_user_recipients_user` (`user_id`),
  CONSTRAINT `fk_notification_user_recipients_notification` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`notification_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_notification_user_recipients_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notification_role_recipients` (
  `notification_role_recipient_id` int NOT NULL AUTO_INCREMENT,
  `notification_id` int NOT NULL,
  `role` enum('admin','lydo','sk_chairman','youth','employer','training_provider') COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`notification_role_recipient_id`),
  UNIQUE KEY `uq_notification_role_recipients_pair` (`notification_id`,`role`),
  KEY `idx_notification_role` (`role`),
  CONSTRAINT `fk_notification_role_notification` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`notification_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notification_groups` (
  `group_id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_by` int NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`group_id`),
  KEY `idx_notification_groups_creator` (`created_by`),
  CONSTRAINT `fk_notification_groups_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notification_group_users` (
  `notification_group_user_id` int NOT NULL AUTO_INCREMENT,
  `group_id` int NOT NULL,
  `user_id` int NOT NULL,
  PRIMARY KEY (`notification_group_user_id`),
  UNIQUE KEY `uq_notification_group_users_pair` (`group_id`,`user_id`),
  KEY `idx_notification_group_user` (`user_id`),
  CONSTRAINT `fk_notification_group_user_group` FOREIGN KEY (`group_id`) REFERENCES `notification_groups` (`group_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_notification_group_user_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notification_reads` (
  `notification_read_id` int NOT NULL AUTO_INCREMENT,
  `notification_id` int NOT NULL,
  `user_id` int NOT NULL,
  `read_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`notification_read_id`),
  UNIQUE KEY `uq_notification_reads_pair` (`notification_id`,`user_id`),
  KEY `idx_notification_reads_user` (`user_id`),
  CONSTRAINT `fk_notification_reads_notification` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`notification_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_notification_reads_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notification_templates` (
  `template_id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `subject` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `body` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('SMS','Email','SMS/Email') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'SMS',
  `created_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`template_id`),
  KEY `idx_notification_templates_creator` (`created_by`),
  CONSTRAINT `fk_notification_templates_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `attachments` (
  `attachment_id` int NOT NULL AUTO_INCREMENT,
  `notification_id` int NOT NULL,
  `original_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `stored_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mime_type` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_size` int NOT NULL,
  `uploaded_by` int NOT NULL,
  `recipient_user_id` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`attachment_id`),
  KEY `idx_attachment_notification` (`notification_id`),
  KEY `idx_attachment_uploaded_by` (`uploaded_by`),
  KEY `idx_attachment_recipient` (`recipient_user_id`),
  CONSTRAINT `fk_attachments_notification` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`notification_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_attachments_uploaded_by` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_attachments_recipient` FOREIGN KEY (`recipient_user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `push_notification_deliveries` (
  `push_delivery_id` int NOT NULL AUTO_INCREMENT,
  `notification_id` int NOT NULL,
  `user_id` int NOT NULL,
  `status` enum('processing','sent') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'processing',
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`push_delivery_id`),
  UNIQUE KEY `uq_push_notification_deliveries_pair` (`notification_id`,`user_id`),
  KEY `idx_push_delivery_user` (`user_id`,`status`),
  CONSTRAINT `fk_push_delivery_notification` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`notification_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_push_delivery_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `push_subscriptions` (
  `push_subscription_id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `endpoint` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `endpoint_hash` binary(32) GENERATED ALWAYS AS (UNHEX(SHA2(`endpoint`, 256))) STORED,
  `p256dh` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `auth` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`push_subscription_id`),
  UNIQUE KEY `uq_push_subscriptions_user_endpoint` (`user_id`,`endpoint_hash`),
  CONSTRAINT `fk_push_subscriptions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_logs` (
  `audit_log_id` int NOT NULL AUTO_INCREMENT,
  `actor_id` int DEFAULT NULL,
  `action` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `target_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `target_id` int DEFAULT NULL,
  `metadata` text COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`audit_log_id`),
  KEY `idx_audit_actor` (`actor_id`),
  KEY `idx_audit_target` (`target_type`,`target_id`),
  CONSTRAINT `fk_audit_logs_actor` FOREIGN KEY (`actor_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
