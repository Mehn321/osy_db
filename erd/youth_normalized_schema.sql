-- Municipal KK Youth Profiling System - normalized schema
-- Generated from erd/youth_normalized_schema.dbml
-- Review and test in a staging database before applying to production.

CREATE DATABASE IF NOT EXISTS `municipal_kk_profiling` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `municipal_kk_profiling`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `roles`;
DROP TABLE IF EXISTS `user_statuses`;
DROP TABLE IF EXISTS `provider_types`;
DROP TABLE IF EXISTS `barangays`;
DROP TABLE IF EXISTS `profile_types`;
DROP TABLE IF EXISTS `genders`;
DROP TABLE IF EXISTS `civil_statuses`;
DROP TABLE IF EXISTS `education_levels`;
DROP TABLE IF EXISTS `profile_statuses`;
DROP TABLE IF EXISTS `registration_statuses`;
DROP TABLE IF EXISTS `verification_statuses`;
DROP TABLE IF EXISTS `skills`;
DROP TABLE IF EXISTS `interests`;
DROP TABLE IF EXISTS `government_id_types`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `youth_profiles`;
DROP TABLE IF EXISTS `youth_contacts`;
DROP TABLE IF EXISTS `youth_profile_images`;
DROP TABLE IF EXISTS `youth_skills`;
DROP TABLE IF EXISTS `youth_interests`;
DROP TABLE IF EXISTS `youth_government_ids`;
DROP TABLE IF EXISTS `youth_documents`;
DROP TABLE IF EXISTS `youth_barangay_transfers`;
DROP TABLE IF EXISTS `opportunity_types`;
DROP TABLE IF EXISTS `opportunity_statuses`;
DROP TABLE IF EXISTS `opportunities`;
DROP TABLE IF EXISTS `job_opportunity_details`;
DROP TABLE IF EXISTS `training_opportunity_details`;
DROP TABLE IF EXISTS `scholarship_opportunity_details`;
DROP TABLE IF EXISTS `opportunity_benefits`;
DROP TABLE IF EXISTS `opportunity_skills`;
DROP TABLE IF EXISTS `skill_importance_levels`;
DROP TABLE IF EXISTS `match_statuses`;
DROP TABLE IF EXISTS `youth_matches`;
DROP TABLE IF EXISTS `messages`;
DROP TABLE IF EXISTS `message_participants`;
DROP TABLE IF EXISTS `notification_types`;
DROP TABLE IF EXISTS `notification_statuses`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `notification_users`;
DROP TABLE IF EXISTS `notification_youth`;
DROP TABLE IF EXISTS `notification_templates`;
DROP TABLE IF EXISTS `notification_groups`;
DROP TABLE IF EXISTS `notification_group_members`;
DROP TABLE IF EXISTS `user_security_settings`;
DROP TABLE IF EXISTS `user_password_history`;
DROP TABLE IF EXISTS `user_2fa_codes`;
DROP TABLE IF EXISTS `user_login_events`;
DROP TABLE IF EXISTS `push_subscriptions`;
DROP TABLE IF EXISTS `system_settings`;
DROP TABLE IF EXISTS `ai_usage_log`;
DROP TABLE IF EXISTS `audit_logs`;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE `roles` (
  `id` int AUTO_INCREMENT,
  `name` varchar(50) NOT NULL UNIQUE,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_statuses` (
  `id` int AUTO_INCREMENT,
  `name` varchar(50) NOT NULL UNIQUE,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `provider_types` (
  `id` int AUTO_INCREMENT,
  `name` varchar(50) NOT NULL UNIQUE,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `barangays` (
  `id` int AUTO_INCREMENT,
  `name` varchar(100) NOT NULL UNIQUE,
  `is_active` boolean NOT NULL DEFAULT true,
  `created_at` datetime,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `profile_types` (
  `id` int AUTO_INCREMENT,
  `name` varchar(50) NOT NULL UNIQUE,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `genders` (
  `id` int AUTO_INCREMENT,
  `name` varchar(30) NOT NULL UNIQUE,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `civil_statuses` (
  `id` int AUTO_INCREMENT,
  `name` varchar(50) NOT NULL UNIQUE,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `education_levels` (
  `id` int AUTO_INCREMENT,
  `name` varchar(100) NOT NULL UNIQUE,
  `sort_order` int NOT NULL DEFAULT 0,
  `is_active` boolean NOT NULL DEFAULT true,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `profile_statuses` (
  `id` int AUTO_INCREMENT,
  `name` varchar(50) NOT NULL UNIQUE,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `registration_statuses` (
  `id` int AUTO_INCREMENT,
  `name` varchar(50) NOT NULL UNIQUE,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `verification_statuses` (
  `id` int AUTO_INCREMENT,
  `name` varchar(50) NOT NULL UNIQUE,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `skills` (
  `id` int AUTO_INCREMENT,
  `name` varchar(100) NOT NULL UNIQUE,
  `category` varchar(100),
  `is_active` boolean NOT NULL DEFAULT true,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `interests` (
  `id` int AUTO_INCREMENT,
  `name` varchar(100) NOT NULL UNIQUE,
  `is_active` boolean NOT NULL DEFAULT true,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `government_id_types` (
  `id` int AUTO_INCREMENT,
  `name` varchar(100) NOT NULL UNIQUE,
  `is_active` boolean NOT NULL DEFAULT true,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
  `id` int AUTO_INCREMENT,
  `username` varchar(50) NOT NULL UNIQUE,
  `email` varchar(100) NOT NULL UNIQUE,
  `password` varchar(255) NOT NULL,
  `fullname` varchar(100) NOT NULL,
  `role_id` int NOT NULL,
  `status_id` int NOT NULL,
  `provider_type_id` int,
  `barangay_id` int,
  `provider_document_path` varchar(255),
  `temp_password_required` boolean NOT NULL DEFAULT false,
  `approval_remark` text,
  `phone` varchar(20),
  `image_path` varchar(255),
  `created_by` int,
  `last_login` datetime,
  `created_at` datetime,
  `updated_at` datetime,
  KEY `idx_users_role_id` (`role_id`),
  KEY `idx_users_status_id` (`status_id`),
  KEY `idx_users_provider_type_id` (`provider_type_id`),
  KEY `idx_users_barangay_id` (`barangay_id`),
  KEY `idx_users_created_by` (`created_by`),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `youth_profiles` (
  `id` int AUTO_INCREMENT,
  `profile_type_id` int NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `middle_name` varchar(50),
  `last_name` varchar(50) NOT NULL,
  `gender_id` int,
  `civil_status_id` int,
  `date_of_birth` date,
  `barangay_id` int,
  `education_level_id` int,
  `reason_for_not_in_school` text,
  `engagement_status` varchar(100),
  `profile_status_id` int NOT NULL,
  `registration_status_id` int NOT NULL,
  `verification_status_id` int NOT NULL,
  `verification_remark` text,
  `consent_accepted` boolean NOT NULL DEFAULT false,
  `approved_by` int,
  `approved_at` datetime,
  `created_by` int,
  `created_at` datetime,
  `updated_at` datetime,
  KEY `idx_youth_profiles_profile_type_id` (`profile_type_id`),
  KEY `idx_youth_profiles_gender_id` (`gender_id`),
  KEY `idx_youth_profiles_civil_status_id` (`civil_status_id`),
  KEY `idx_youth_profiles_barangay_id` (`barangay_id`),
  KEY `idx_youth_profiles_education_level_id` (`education_level_id`),
  KEY `idx_youth_profiles_profile_status_id` (`profile_status_id`),
  KEY `idx_youth_profiles_registration_status_id` (`registration_status_id`),
  KEY `idx_youth_profiles_verification_status_id` (`verification_status_id`),
  KEY `idx_youth_profiles_approved_by` (`approved_by`),
  KEY `idx_youth_profiles_created_by` (`created_by`),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `youth_contacts` (
  `youth_id` int,
  `email` varchar(100),
  `phone` varchar(20),
  PRIMARY KEY (`youth_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `youth_profile_images` (
  `id` int AUTO_INCREMENT,
  `youth_id` int NOT NULL,
  `image_path` varchar(255) NOT NULL,
  `is_primary` boolean NOT NULL DEFAULT true,
  `created_at` datetime,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `youth_skills` (
  `youth_id` int NOT NULL,
  `skill_id` int NOT NULL,
  `is_primary` boolean NOT NULL DEFAULT false,
  `created_at` datetime,
  PRIMARY KEY (`youth_id`, `skill_id`),
  KEY `idx_youth_skills_skill_id` (`skill_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `youth_interests` (
  `youth_id` int NOT NULL,
  `interest_id` int NOT NULL,
  `created_at` datetime,
  PRIMARY KEY (`youth_id`, `interest_id`),
  KEY `idx_youth_interests_interest_id` (`interest_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `youth_government_ids` (
  `id` int AUTO_INCREMENT,
  `youth_id` int NOT NULL,
  `government_id_type_id` int NOT NULL,
  `id_number` varchar(100) NOT NULL,
  `image_path` varchar(255),
  `verified_at` datetime,
  `created_at` datetime,
  UNIQUE KEY `uk_youth_government_ids_youth_id_government_id_type_id` (`youth_id`, `government_id_type_id`),
  KEY `idx_youth_government_ids_government_id_type_id` (`government_id_type_id`),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `youth_documents` (
  `id` int AUTO_INCREMENT,
  `youth_id` int NOT NULL,
  `document_type` varchar(50) NOT NULL,
  `document_path` varchar(255) NOT NULL,
  `created_at` datetime,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `youth_barangay_transfers` (
  `id` int AUTO_INCREMENT,
  `youth_id` int NOT NULL,
  `from_barangay_id` int,
  `to_barangay_id` int NOT NULL,
  `status` varchar(30) NOT NULL,
  `requested_by` int,
  `approved_by` int,
  `created_at` datetime,
  `approved_at` datetime,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `opportunity_types` (
  `id` int AUTO_INCREMENT,
  `name` varchar(100) NOT NULL UNIQUE,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `opportunity_statuses` (
  `id` int AUTO_INCREMENT,
  `name` varchar(50) NOT NULL UNIQUE,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `opportunities` (
  `id` int AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `opportunity_type_id` int NOT NULL,
  `location` varchar(255),
  `description` text,
  `total_slots` int NOT NULL DEFAULT 10,
  `deadline` date,
  `opportunity_status_id` int NOT NULL,
  `provider_id` int,
  `created_by` int,
  `created_at` datetime,
  `updated_at` datetime,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `job_opportunity_details` (
  `opportunity_id` int,
  `compensation` varchar(100),
  `employment_type` varchar(50),
  `work_schedule` varchar(50),
  `experience_requirement` varchar(100),
  `experience_years` int,
  PRIMARY KEY (`opportunity_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `training_opportunity_details` (
  `opportunity_id` int,
  `training_provider` varchar(255),
  `duration` varchar(100),
  `modality` varchar(100),
  `certification` varchar(255),
  `course` varchar(255),
  PRIMARY KEY (`opportunity_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `scholarship_opportunity_details` (
  `opportunity_id` int,
  `coverage` varchar(255),
  `eligibility_criteria` text,
  `sponsoring_organization` varchar(255),
  PRIMARY KEY (`opportunity_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `opportunity_benefits` (
  `opportunity_id` int NOT NULL,
  `benefit` varchar(255) NOT NULL,
  PRIMARY KEY (`opportunity_id`, `benefit`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `opportunity_skills` (
  `opportunity_id` int NOT NULL,
  `skill_id` int NOT NULL,
  `importance_level_id` int NOT NULL,
  PRIMARY KEY (`opportunity_id`, `skill_id`),
  KEY `idx_opportunity_skills_skill_id` (`skill_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `skill_importance_levels` (
  `id` int AUTO_INCREMENT,
  `name` varchar(50) NOT NULL UNIQUE,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `match_statuses` (
  `id` int AUTO_INCREMENT,
  `name` varchar(50) NOT NULL UNIQUE,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `youth_matches` (
  `id` int AUTO_INCREMENT,
  `youth_id` int NOT NULL,
  `opportunity_id` int NOT NULL,
  `match_score` decimal(5,2) NOT NULL DEFAULT 0,
  `is_application` boolean NOT NULL DEFAULT false,
  `match_status_id` int NOT NULL,
  `notes` text,
  `ai_insight` text,
  `created_at` datetime,
  `updated_at` datetime,
  UNIQUE KEY `uk_youth_matches_youth_id_opportunity_id` (`youth_id`, `opportunity_id`),
  KEY `idx_youth_matches_youth_id` (`youth_id`),
  KEY `idx_youth_matches_opportunity_id` (`opportunity_id`),
  KEY `idx_youth_matches_match_status_id` (`match_status_id`),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `messages` (
  `id` int AUTO_INCREMENT,
  `message_body` text NOT NULL,
  `is_read` boolean NOT NULL DEFAULT false,
  `created_at` datetime,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `message_participants` (
  `id` int AUTO_INCREMENT,
  `message_id` int NOT NULL,
  `participant_type` varchar(30) NOT NULL,
  `user_id` int,
  `youth_id` int,
  `is_sender` boolean NOT NULL DEFAULT false,
  UNIQUE KEY `uk_message_participants_message_id_participant_type_user_id_youth_id` (`message_id`, `participant_type`, `user_id`, `youth_id`),
  KEY `idx_message_participants_user_id` (`user_id`),
  KEY `idx_message_participants_youth_id` (`youth_id`),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notification_types` (
  `id` int AUTO_INCREMENT,
  `name` varchar(50) NOT NULL UNIQUE,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notification_statuses` (
  `id` int AUTO_INCREMENT,
  `name` varchar(50) NOT NULL UNIQUE,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notifications` (
  `id` int AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `notification_type_id` int NOT NULL,
  `notification_status_id` int NOT NULL,
  `created_by` int,
  `created_at` datetime,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notification_users` (
  `notification_id` int NOT NULL,
  `user_id` int NOT NULL,
  `is_read` boolean NOT NULL DEFAULT false,
  `read_at` datetime,
  PRIMARY KEY (`notification_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notification_youth` (
  `notification_id` int NOT NULL,
  `youth_id` int NOT NULL,
  `is_read` boolean NOT NULL DEFAULT false,
  `read_at` datetime,
  PRIMARY KEY (`notification_id`, `youth_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notification_templates` (
  `id` int AUTO_INCREMENT,
  `name` varchar(255) NOT NULL UNIQUE,
  `subject` varchar(255),
  `body` text NOT NULL,
  `delivery_type` varchar(30) NOT NULL,
  `is_active` boolean NOT NULL DEFAULT true,
  `created_by` int,
  `created_at` datetime,
  `updated_at` datetime,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notification_groups` (
  `id` int AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `created_by` int NOT NULL,
  `created_at` datetime,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notification_group_members` (
  `group_id` int NOT NULL,
  `youth_id` int NOT NULL,
  PRIMARY KEY (`group_id`, `youth_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_security_settings` (
  `user_id` int,
  `two_factor_enabled` boolean NOT NULL DEFAULT false,
  `alert_email_enabled` boolean NOT NULL DEFAULT true,
  `updated_at` datetime,
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_password_history` (
  `id` int AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `created_at` datetime,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_2fa_codes` (
  `id` int AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `channel` varchar(20) NOT NULL,
  `purpose` varchar(20) NOT NULL,
  `otp_hash` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `attempts` int NOT NULL DEFAULT 0,
  `consumed_at` datetime,
  `created_at` datetime,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_login_events` (
  `id` int AUTO_INCREMENT,
  `user_id` int,
  `email` varchar(100),
  `login_result` varchar(30) NOT NULL,
  `ip_address` varchar(45),
  `user_agent` text,
  `created_at` datetime,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `push_subscriptions` (
  `id` int AUTO_INCREMENT,
  `user_id` int,
  `youth_id` int,
  `endpoint` text NOT NULL,
  `public_key` text,
  `auth_token` text,
  `created_at` datetime,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `system_settings` (
  `id` int AUTO_INCREMENT,
  `setting_key` varchar(100) NOT NULL UNIQUE,
  `setting_value` text,
  `updated_at` datetime,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `ai_usage_log` (
  `id` int AUTO_INCREMENT,
  `endpoint` varchar(100) NOT NULL,
  `model` varchar(100),
  `prompt_tokens` int,
  `response_tokens` int,
  `total_tokens` int,
  `http_status` int,
  `success` boolean,
  `created_at` datetime,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_logs` (
  `id` int AUTO_INCREMENT,
  `actor_id` int,
  `actor_role` varchar(50),
  `action` varchar(255) NOT NULL,
  `target_type` varchar(100),
  `target_id` int,
  `metadata` text,
  `created_at` datetime,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Foreign-key constraints

ALTER TABLE `users` ADD CONSTRAINT `fk_users_role_id_1` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `users` ADD CONSTRAINT `fk_users_status_id_2` FOREIGN KEY (`status_id`) REFERENCES `user_statuses` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `youth_profiles` ADD CONSTRAINT `fk_youth_profiles_profile_type_id_3` FOREIGN KEY (`profile_type_id`) REFERENCES `profile_types` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `youth_profiles` ADD CONSTRAINT `fk_youth_profiles_profile_status_id_4` FOREIGN KEY (`profile_status_id`) REFERENCES `profile_statuses` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `youth_profiles` ADD CONSTRAINT `fk_youth_profiles_registration_status_id_5` FOREIGN KEY (`registration_status_id`) REFERENCES `registration_statuses` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `youth_profiles` ADD CONSTRAINT `fk_youth_profiles_verification_status_id_6` FOREIGN KEY (`verification_status_id`) REFERENCES `verification_statuses` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `youth_contacts` ADD CONSTRAINT `fk_youth_contacts_youth_id_7` FOREIGN KEY (`youth_id`) REFERENCES `youth_profiles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `youth_profile_images` ADD CONSTRAINT `fk_youth_profile_images_youth_id_8` FOREIGN KEY (`youth_id`) REFERENCES `youth_profiles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `youth_skills` ADD CONSTRAINT `fk_youth_skills_youth_id_9` FOREIGN KEY (`youth_id`) REFERENCES `youth_profiles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `youth_skills` ADD CONSTRAINT `fk_youth_skills_skill_id_10` FOREIGN KEY (`skill_id`) REFERENCES `skills` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `youth_interests` ADD CONSTRAINT `fk_youth_interests_youth_id_11` FOREIGN KEY (`youth_id`) REFERENCES `youth_profiles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `youth_interests` ADD CONSTRAINT `fk_youth_interests_interest_id_12` FOREIGN KEY (`interest_id`) REFERENCES `interests` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `youth_government_ids` ADD CONSTRAINT `fk_youth_government_ids_youth_id_13` FOREIGN KEY (`youth_id`) REFERENCES `youth_profiles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `youth_government_ids` ADD CONSTRAINT `fk_youth_government_ids_government_id_type_id_14` FOREIGN KEY (`government_id_type_id`) REFERENCES `government_id_types` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `youth_documents` ADD CONSTRAINT `fk_youth_documents_youth_id_15` FOREIGN KEY (`youth_id`) REFERENCES `youth_profiles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `youth_barangay_transfers` ADD CONSTRAINT `fk_youth_barangay_transfers_youth_id_16` FOREIGN KEY (`youth_id`) REFERENCES `youth_profiles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `youth_barangay_transfers` ADD CONSTRAINT `fk_youth_barangay_transfers_to_barangay_id_17` FOREIGN KEY (`to_barangay_id`) REFERENCES `barangays` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `opportunities` ADD CONSTRAINT `fk_opportunities_opportunity_type_id_18` FOREIGN KEY (`opportunity_type_id`) REFERENCES `opportunity_types` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `opportunities` ADD CONSTRAINT `fk_opportunities_opportunity_status_id_19` FOREIGN KEY (`opportunity_status_id`) REFERENCES `opportunity_statuses` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `job_opportunity_details` ADD CONSTRAINT `fk_job_opportunity_details_opportunity_id_20` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `training_opportunity_details` ADD CONSTRAINT `fk_training_opportunity_details_opportunity_id_21` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `scholarship_opportunity_details` ADD CONSTRAINT `fk_scholarship_opportunity_details_opportunity_id_22` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `opportunity_benefits` ADD CONSTRAINT `fk_opportunity_benefits_opportunity_id_23` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `opportunity_skills` ADD CONSTRAINT `fk_opportunity_skills_opportunity_id_24` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `opportunity_skills` ADD CONSTRAINT `fk_opportunity_skills_skill_id_25` FOREIGN KEY (`skill_id`) REFERENCES `skills` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `opportunity_skills` ADD CONSTRAINT `fk_opportunity_skills_importance_level_id_26` FOREIGN KEY (`importance_level_id`) REFERENCES `skill_importance_levels` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `youth_matches` ADD CONSTRAINT `fk_youth_matches_youth_id_27` FOREIGN KEY (`youth_id`) REFERENCES `youth_profiles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `youth_matches` ADD CONSTRAINT `fk_youth_matches_opportunity_id_28` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `youth_matches` ADD CONSTRAINT `fk_youth_matches_match_status_id_29` FOREIGN KEY (`match_status_id`) REFERENCES `match_statuses` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `message_participants` ADD CONSTRAINT `fk_message_participants_message_id_30` FOREIGN KEY (`message_id`) REFERENCES `messages` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `notifications` ADD CONSTRAINT `fk_notifications_notification_type_id_31` FOREIGN KEY (`notification_type_id`) REFERENCES `notification_types` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `notifications` ADD CONSTRAINT `fk_notifications_notification_status_id_32` FOREIGN KEY (`notification_status_id`) REFERENCES `notification_statuses` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `notification_users` ADD CONSTRAINT `fk_notification_users_notification_id_33` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `notification_users` ADD CONSTRAINT `fk_notification_users_user_id_34` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `notification_youth` ADD CONSTRAINT `fk_notification_youth_notification_id_35` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `notification_youth` ADD CONSTRAINT `fk_notification_youth_youth_id_36` FOREIGN KEY (`youth_id`) REFERENCES `youth_profiles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `notification_group_members` ADD CONSTRAINT `fk_notification_group_members_group_id_37` FOREIGN KEY (`group_id`) REFERENCES `notification_groups` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `notification_group_members` ADD CONSTRAINT `fk_notification_group_members_youth_id_38` FOREIGN KEY (`youth_id`) REFERENCES `youth_profiles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `user_security_settings` ADD CONSTRAINT `fk_user_security_settings_user_id_39` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `user_password_history` ADD CONSTRAINT `fk_user_password_history_user_id_40` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `user_2fa_codes` ADD CONSTRAINT `fk_user_2fa_codes_user_id_41` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `users` ADD CONSTRAINT `fk_users_provider_type_id_42` FOREIGN KEY (`provider_type_id`) REFERENCES `provider_types` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE `users` ADD CONSTRAINT `fk_users_barangay_id_43` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE `youth_profiles` ADD CONSTRAINT `fk_youth_profiles_gender_id_44` FOREIGN KEY (`gender_id`) REFERENCES `genders` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE `youth_profiles` ADD CONSTRAINT `fk_youth_profiles_civil_status_id_45` FOREIGN KEY (`civil_status_id`) REFERENCES `civil_statuses` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE `youth_profiles` ADD CONSTRAINT `fk_youth_profiles_barangay_id_46` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE `youth_profiles` ADD CONSTRAINT `fk_youth_profiles_education_level_id_47` FOREIGN KEY (`education_level_id`) REFERENCES `education_levels` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE `youth_barangay_transfers` ADD CONSTRAINT `fk_youth_barangay_transfers_from_barangay_id_48` FOREIGN KEY (`from_barangay_id`) REFERENCES `barangays` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE `opportunities` ADD CONSTRAINT `fk_opportunities_provider_id_49` FOREIGN KEY (`provider_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE `opportunities` ADD CONSTRAINT `fk_opportunities_created_by_50` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE `message_participants` ADD CONSTRAINT `fk_message_participants_user_id_51` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE `message_participants` ADD CONSTRAINT `fk_message_participants_youth_id_52` FOREIGN KEY (`youth_id`) REFERENCES `youth_profiles` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE `notifications` ADD CONSTRAINT `fk_notifications_created_by_53` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE `notification_templates` ADD CONSTRAINT `fk_notification_templates_created_by_54` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE `user_login_events` ADD CONSTRAINT `fk_user_login_events_user_id_55` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE `push_subscriptions` ADD CONSTRAINT `fk_push_subscriptions_user_id_56` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE `push_subscriptions` ADD CONSTRAINT `fk_push_subscriptions_youth_id_57` FOREIGN KEY (`youth_id`) REFERENCES `youth_profiles` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE `audit_logs` ADD CONSTRAINT `fk_audit_logs_actor_id_58` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

-- Note: message_participants.user_id and youth_id are nullable alternatives.
-- The application should enforce that a participant identifies one supported principal.
